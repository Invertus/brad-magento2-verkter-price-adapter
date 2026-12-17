<?php
declare(strict_types=1);

namespace Magenmagic\BradSearchPrice\Model;

use Magenmagic\ProductPrices\Model\Provider\DefaultProductProviderInterface;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\Store;

/**
 * Default-scope products for Verkter's price helper, loaded for a whole page in one go.
 *
 * Verkter's DefaultProductProvider builds the same collection for one product at a time. The attribute
 * list must stay the same as there, or BradSearch indexes a price the storefront does not show.
 *
 * Used only by the price helper BradSearch calls; the storefront keeps Verkter's provider.
 */
class PreloadedDefaultProductProvider implements DefaultProductProviderInterface
{
    private const CONFIG_WEIGHT_ATTRIBUTE = 'mmfreeshipping/attr_code/weight';
    private const CONFIG_LENGTH_ATTRIBUTE = 'mmfreeshipping/attr_code/length';

    private DefaultProductProviderInterface $fallback;
    private CollectionFactory $collectionFactory;
    private ScopeConfigInterface $scopeConfig;

    /**
     * @var array<int, ProductInterface>
     */
    private array $products = [];

    public function __construct(
        DefaultProductProviderInterface $fallback,
        CollectionFactory $collectionFactory,
        ScopeConfigInterface $scopeConfig
    ) {
        $this->fallback = $fallback;
        $this->collectionFactory = $collectionFactory;
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * Replaces the products of the previous page.
     *
     * @param ProductInterface[] $products
     */
    public function preload(array $products): void
    {
        $this->products = [];

        $ids = array_map(static fn (ProductInterface $product): int => (int) $product->getId(), $products);

        $collection = $this->collectionFactory->create();
        $collection->addIdFilter($ids);
        $collection->addAttributeToSelect(array_filter([
            'price_type',
            'price',
            'special_price',
            'tax_class_id',
            'special_from_date',
            'special_to_date',
            $this->scopeConfig->getValue(self::CONFIG_WEIGHT_ATTRIBUTE),
            $this->scopeConfig->getValue(self::CONFIG_LENGTH_ATTRIBUTE),
        ]));
        $collection->setStoreId(Store::DEFAULT_STORE_ID);

        foreach ($collection as $product) {
            $this->products[(int) $product->getId()] = $product;
        }
    }

    public function provide(int $productId): ProductInterface
    {
        return $this->products[$productId] ?? $this->fallback->provide($productId);
    }
}
