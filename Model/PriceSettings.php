<?php
declare(strict_types=1);

namespace Magenmagic\BradSearchPrice\Model;

use BradSearch\SearchGraphQl\Api\StoreWideSettingsProviderInterface;
use Magento\Customer\Api\GroupManagementInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Model\Calculation;

/**
 * The settings Verkter's price helper applies to every product of a store view.
 *
 * A change to one of them moves prices without touching a product, so the extension's nightly catalog
 * check compares them and sends the whole store view when they change. Sources: Magenmagic\ProductPrices
 * Helper\Config, Model\Config\GeneralConfig and AttributeSetProvider, and Magenmagic\FreeShipping\Helper\Rate.
 * Each value is read at the scope they read it at.
 */
class PriceSettings implements StoreWideSettingsProviderInterface
{
    private const CONFIG_PATHS = [
        'mmprices/general/currency_coefficient',
        'mmprices/general/webstore_coefficient',
        'mmprices/general/use_default_store_price',
        'mmfreeshipping/price/threshold',
    ];

    /**
     * The shipping rate helper reads these without a store view.
     */
    private const DEFAULT_SCOPE_CONFIG_PATHS = [
        'mmfreeshipping/attr_code/weight',
        'mmfreeshipping/attr_code/length',
    ];

    private const CONFIG_MIN_ROUND_PRICE = 'mmprices/general/min_round_price';
    private const CONFIG_COUNTRY = 'general/country/default';

    /**
     * The price helper deducts tax with the store view's value and, for regular prices, with the default one.
     */
    private const CONFIG_TAX_DEDUCT = 'mmprices/general/tax_deduct';

    private const RATE_COLUMNS = [
        'id', 'country_id', 'length_gt', 'length_lteq', 'weight_gt', 'weight_lteq', 'price',
    ];

    private ScopeConfigInterface $scopeConfig;
    private ResourceConnection $resource;
    private StoreManagerInterface $storeManager;
    private Calculation $taxCalculation;
    private GroupManagementInterface $customerGroups;

    public function __construct(
        ScopeConfigInterface $scopeConfig,
        ResourceConnection $resource,
        StoreManagerInterface $storeManager,
        Calculation $taxCalculation,
        GroupManagementInterface $customerGroups
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->resource = $resource;
        $this->storeManager = $storeManager;
        $this->taxCalculation = $taxCalculation;
        $this->customerGroups = $customerGroups;
    }

    /**
     * @return array<string, mixed>
     */
    public function getSettings(int $storeId): array
    {
        $settings = [
            'tax_deduct' => $this->scopeConfig->getValue(self::CONFIG_TAX_DEDUCT, ScopeInterface::SCOPE_STORE, $storeId),
            'tax_deduct_default' => $this->scopeConfig->getValue(self::CONFIG_TAX_DEDUCT, ScopeInterface::SCOPE_STORE, 0),
        ];
        foreach (self::CONFIG_PATHS as $path) {
            $settings[$path] = $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId);
        }
        foreach (self::DEFAULT_SCOPE_CONFIG_PATHS as $path) {
            $settings[$path] = $this->scopeConfig->getValue($path);
        }
        $settings[self::CONFIG_MIN_ROUND_PRICE] = $this->scopeConfig->getValue(
            self::CONFIG_MIN_ROUND_PRICE,
            ScopeInterface::SCOPE_WEBSITES,
            $this->storeManager->getStore($storeId)->getWebsiteId()
        );
        $settings['tax_rates'] = $this->taxRates($storeId);

        $connection = $this->resource->getConnection();
        $settings['attribute_set_price'] = $connection->fetchAll(
            $connection->select()
                ->from($this->resource->getTableName('eav_attribute_set'), ['attribute_set_id', 'attribute_set_price'])
                ->order('attribute_set_id')
        );
        // By id: the helper takes the first rate that matches.
        $settings['shipping_rates'] = $connection->fetchAll(
            $connection->select()
                ->from($this->resource->getTableName('mm_freeshipping_rate'), self::RATE_COLUMNS)
                ->where('store_id = ?', $storeId)
                ->order('id')
        );

        return $settings;
    }

    /**
     * The same request as Magenmagic\ProductPrices\Model\Provider\QuotePercentProvider makes: the shipping origin
     * with the store view's default country instead of its own.
     *
     * @return array<string, float> product tax class => percent
     */
    private function taxRates(int $storeId): array
    {
        // The class is set here: the calculation keeps the first store view's for all of them.
        /** @psalm-suppress InvalidArgument Magento's own callers pass false too */
        $request = $this->taxCalculation->getRateRequest(false, false, false, $storeId)
            ->setCustomerClassId($this->customerGroups->getDefaultGroup($storeId)->getTaxClassId())
            ->setCountryId($this->scopeConfig->getValue(self::CONFIG_COUNTRY, ScopeInterface::SCOPE_STORE, $storeId));

        $connection = $this->resource->getConnection();
        $classIds = $connection->fetchCol(
            $connection->select()
                ->from($this->resource->getTableName('tax_class'), ['class_id'])
                ->where('class_type = ?', 'PRODUCT')
                ->order('class_id')
        );
        $rates = [];
        foreach ($classIds as $classId) {
            $rates['class ' . $classId] = (float)$this->taxCalculation->getRate($request->setProductClassId($classId));
        }

        return $rates;
    }
}
