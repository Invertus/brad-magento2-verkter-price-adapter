<?php
declare(strict_types=1);

namespace Magenmagic\BradSearchPrice\Test\Unit\Model;

use ArrayIterator;
use Magenmagic\BradSearchPrice\Model\PreloadedDefaultProductProvider;
use Magenmagic\ProductPrices\Model\Provider\DefaultProductProviderInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class PreloadedDefaultProductProviderTest extends TestCase
{
    /** @var DefaultProductProviderInterface&MockObject */
    private $fallback;

    /** @var CollectionFactory&MockObject */
    private $collectionFactory;

    /** @var array<string, string> */
    private array $config = [];

    private PreloadedDefaultProductProvider $provider;

    protected function setUp(): void
    {
        $this->fallback = $this->createMock(DefaultProductProviderInterface::class);
        $this->collectionFactory = $this->getMockBuilder(CollectionFactory::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['create'])
            ->getMock();
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(fn (string $path): ?string => $this->config[$path] ?? null);

        $this->provider = new PreloadedDefaultProductProvider($this->fallback, $this->collectionFactory, $scopeConfig);
    }

    public function testPreloadedProductsComeFromOneDefaultScopeCollection(): void
    {
        $first = $this->product(11);
        $second = $this->product(12);
        $collection = $this->collection([$first, $second]);
        $collection->expects(self::once())->method('setStoreId')->with(0);
        $collection->expects(self::once())->method('addIdFilter')->with([11, 12]);
        $this->collectionFactory->expects(self::once())->method('create')->willReturn($collection);
        $this->fallback->expects(self::never())->method('provide');

        $this->provider->preload([$this->product(11), $this->product(12)]);

        self::assertSame($first, $this->provider->provide(11));
        self::assertSame($second, $this->provider->provide(12));
    }

    /**
     * The list in Verkter's DefaultProductProvider. Another list can give another price than the storefront's.
     */
    public function testTheSameAttributesAreLoadedAsInVerktersProvider(): void
    {
        $this->config = [
            'mmfreeshipping/attr_code/weight' => 'shipping_weight',
            'mmfreeshipping/attr_code/length' => 'shipping_length',
        ];
        $collection = $this->collection([]);
        $collection->expects(self::once())->method('addAttributeToSelect')->with([
            'price_type',
            'price',
            'special_price',
            'tax_class_id',
            'special_from_date',
            'special_to_date',
            'shipping_weight',
            'shipping_length',
        ]);
        $this->collectionFactory->method('create')->willReturn($collection);

        $this->provider->preload([$this->product(11)]);
    }

    public function testAttributesThatAreNotConfiguredAreLeftOut(): void
    {
        $collection = $this->collection([]);
        $collection->expects(self::once())->method('addAttributeToSelect')->with(
            ['price_type', 'price', 'special_price', 'tax_class_id', 'special_from_date', 'special_to_date']
        );
        $this->collectionFactory->method('create')->willReturn($collection);

        $this->provider->preload([$this->product(11)]);
    }

    public function testAProductThatWasNotPreloadedUsesVerktersProvider(): void
    {
        $full = $this->product(99);
        $this->fallback->expects(self::once())->method('provide')->with(99)->willReturn($full);

        self::assertSame($full, $this->provider->provide(99));
    }

    public function testANewPageReplacesThePreviousOne(): void
    {
        $this->collectionFactory->method('create')->willReturnOnConsecutiveCalls(
            $this->collection([$this->product(11)]),
            $this->collection([$this->product(12)])
        );
        $this->fallback->expects(self::once())->method('provide')->with(11)->willReturn($this->product(11));

        $this->provider->preload([$this->product(11)]);
        $this->provider->preload([$this->product(12)]);

        $this->provider->provide(11);
    }

    /**
     * @param Product[] $products
     * @return Collection&MockObject
     */
    private function collection(array $products)
    {
        $collection = $this->createMock(Collection::class);
        $collection->method('getIterator')->willReturn(new ArrayIterator($products));

        return $collection;
    }

    /**
     * @return Product&MockObject
     */
    private function product(int $id)
    {
        $product = $this->createMock(Product::class);
        // Magento returns the id as the string the database gave.
        $product->method('getId')->willReturn((string) $id);

        return $product;
    }
}
