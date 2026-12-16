<?php
declare(strict_types=1);

namespace Magenmagic\BradSearchPrice\Test\Unit\Model;

use Magenmagic\BradSearchPrice\Model\PriceSettings;
use Magento\Customer\Api\Data\GroupInterface;
use Magento\Customer\Api\GroupManagementInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DataObject;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Model\Calculation;
use PHPUnit\Framework\TestCase;

class PriceSettingsTest extends TestCase
{
    /** @var array<string, string> */
    private array $config = [];

    /** @var array<string, float> "country, customer class, product class" => percent */
    private array $rates = ['LV 5 2' => 21.0, 'LV 3 2' => 12.0];

    private int $defaultGroupClass = 5;

    /** @var array<int, array<int, array<string, string>>> attribute sets, then shipping rates */
    private array $rows = [[['attribute_set_id' => '4', 'attribute_set_price' => '1.0000']], [['id' => '1', 'price' => '4.50']]];

    public function testEqualWhileNothingChanges(): void
    {
        $this->assertSame($this->settings(), $this->settings());
    }

    /**
     * @dataProvider configPaths
     */
    public function testEveryPriceSettingCounts(string $key): void
    {
        $before = $this->settings();
        $this->config[$key] = 'changed';

        $this->assertNotSame($before, $this->settings());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function configPaths(): array
    {
        $keys = [
            '3 mmprices/general/currency_coefficient',
            '3 mmprices/general/webstore_coefficient',
            '3 mmprices/general/tax_deduct',
            '0 mmprices/general/tax_deduct',
            // Read by website, see GeneralConfig::getMinRoundPrice().
            'websites 7 mmprices/general/min_round_price',
            '3 mmprices/general/use_default_store_price',
            '3 mmfreeshipping/price/threshold',
            'default mmfreeshipping/attr_code/weight',
            'default mmfreeshipping/attr_code/length',
        ];

        return array_combine($keys, array_map(static fn (string $key): array => [$key], $keys));
    }

    /**
     * QuotePercentProvider asks for the rate at the shipping origin with the store view's country.
     */
    public function testEveryInputOfTheTaxRateCounts(): void
    {
        $this->config['3 general/country/default'] = 'LV';
        $before = $this->settings();

        $this->rates['LT 5 2'] = 30.0;
        $this->assertSame($before, $this->settings(), 'the rate of another country');

        $this->rates['LV 5 2'] = 22.0;
        $rate = $this->settings();
        $this->assertNotSame($before, $rate);

        $this->defaultGroupClass = 3;
        $group = $this->settings();
        $this->assertNotSame($rate, $group);

        $this->config['3 general/country/default'] = 'LT';
        $this->defaultGroupClass = 5;
        $this->assertNotSame($rate, $this->settings());
    }

    public function testAttributeSetPricesAndShippingRatesCount(): void
    {
        $before = $this->settings();
        $this->rows[0][0]['attribute_set_price'] = '1.1500';
        $setChanged = $this->settings();
        $this->rows[1][0]['price'] = '5.50';

        $this->assertNotSame($before, $setChanged);
        $this->assertNotSame($setChanged, $this->settings());
    }

    /**
     * @return array<string, mixed>
     */
    private function settings(): array
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            fn (string $path, string $scope = 'default', ?int $id = null): ?string =>
                $this->config[($scope === 'store' ? '' : $scope . ($id === null ? '' : ' ')) . "$id $path"] ?? null
        );
        $select = $this->createMock(Select::class);
        $select->method($this->anything())->willReturnSelf();
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchCol')->willReturn(['2']);
        $connection->method('fetchAll')->willReturnOnConsecutiveCalls(...$this->rows);
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);

        $store = $this->createMock(StoreInterface::class);
        $store->method('getWebsiteId')->willReturn(7);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->with(3)->willReturn($store);

        $calculation = $this->createMock(Calculation::class);
        // Magento keeps the first store view's default customer class for all of them: here a wrong one.
        $calculation->method('getRateRequest')->with(false, false, false, 3)
            ->willReturn(new DataObject(['country_id' => 'EE', 'customer_class_id' => 99]));
        $calculation->method('getRate')->willReturnCallback(fn (DataObject $request): float => $this->rates[sprintf(
            '%s %s %s',
            $request->getData('country_id'),
            $request->getData('customer_class_id'),
            $request->getData('product_class_id')
        )] ?? 0.0);
        $group = $this->createMock(GroupInterface::class);
        $group->method('getTaxClassId')->willReturn($this->defaultGroupClass);
        $groups = $this->createMock(GroupManagementInterface::class);
        $groups->method('getDefaultGroup')->with(3)->willReturn($group);

        return (new PriceSettings($scopeConfig, $resource, $storeManager, $calculation, $groups))->getSettings(3);
    }
}
