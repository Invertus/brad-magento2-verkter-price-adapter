<?php
declare(strict_types=1);

namespace Magenmagic\BradSearchPrice\Model;

use BradSearch\SearchGraphQl\Api\StoreWideSettingsProviderInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\ScopeInterface;

/**
 * The settings Verkter's price helper applies to every product of a store view.
 *
 * A change to one of them moves prices without touching a product, so the extension's nightly catalog
 * check compares them and sends the whole store view when they change. Sources: Magenmagic\ProductPrices
 * Helper\Config, Model\Config\GeneralConfig and AttributeSetProvider, and Magenmagic\FreeShipping\Helper\Rate.
 * Tax rates and the default country are covered by the extension itself.
 */
class PriceSettings implements StoreWideSettingsProviderInterface
{
    private const CONFIG_PATHS = [
        'mmprices/general/currency_coefficient',
        'mmprices/general/webstore_coefficient',
        'mmprices/general/min_round_price',
        'mmprices/general/use_default_store_price',
        'mmfreeshipping/price/threshold',
        'mmfreeshipping/attr_code/weight',
        'mmfreeshipping/attr_code/length',
    ];

    /**
     * The price helper deducts tax with the store view's value and, for regular prices, with the default one.
     */
    private const CONFIG_TAX_DEDUCT = 'mmprices/general/tax_deduct';

    private const RATE_COLUMNS = [
        'id', 'country_id', 'length_gt', 'length_lteq', 'weight_gt', 'weight_lteq', 'price',
    ];

    private ScopeConfigInterface $scopeConfig;
    private ResourceConnection $resource;

    public function __construct(ScopeConfigInterface $scopeConfig, ResourceConnection $resource)
    {
        $this->scopeConfig = $scopeConfig;
        $this->resource = $resource;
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
}
