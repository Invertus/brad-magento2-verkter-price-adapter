<?php
declare(strict_types=1);

namespace Magenmagic\BradSearchPrice\Model;

use BradSearch\SearchGraphQl\Api\ProductHashAttributeProviderInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * The attributes Verkter's price helper reads from the default-scope product or the default store view.
 *
 * Magenmagic\ProductPrices\Helper\Price takes the regular price and the tax class from a copy of
 * the product loaded at store 0, and adds a free-shipping markup computed from its weight and
 * length (Magenmagic\FreeShipping\Helper\Rate). Real-time sync hashes these at default scope, so
 * a change there is sent even when a store view has its own value. The weight and length config
 * paths are the ones Rate::getProductWeight() and Rate::getProductLength() read.
 */
class PriceInputAttributeProvider implements ProductHashAttributeProviderInterface
{
    private const CONFIG_WEIGHT_ATTRIBUTE = 'mmfreeshipping/attr_code/weight';
    private const CONFIG_LENGTH_ATTRIBUTE = 'mmfreeshipping/attr_code/length';

    private const CONFIG_DEFAULT_STORE_PRICE = 'mmprices/general/use_default_store_price';

    private ScopeConfigInterface $scopeConfig;

    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * @return string[]
     */
    public function getAttributeCodes(int $storeId): array
    {
        $weight = (string)$this->scopeConfig->getValue(self::CONFIG_WEIGHT_ATTRIBUTE);
        $length = (string)$this->scopeConfig->getValue(self::CONFIG_LENGTH_ATTRIBUTE);

        $codes = ['price', 'tax_class_id'];
        // Without a configured code the default-scope product is loaded without a weight, so it cannot move the price.
        if ($weight !== '') {
            $codes[] = $weight;
        }
        if ($length !== '') {
            $codes[] = $length;
        }
        // Read from the website's default store view then, whatever this store view's own value or dates are.
        if ($this->scopeConfig->isSetFlag(self::CONFIG_DEFAULT_STORE_PRICE, ScopeInterface::SCOPE_STORES, $storeId)) {
            $codes[] = 'special_price';
        }

        return $codes;
    }
}
