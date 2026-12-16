<?php
declare(strict_types=1);

namespace Magenmagic\BradSearchPrice\Test\Unit\Model;

use Magenmagic\BradSearchPrice\Model\PriceSettings;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\TestCase;

class PriceSettingsTest extends TestCase
{
    /** @var array<string, string> */
    private array $config = [];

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
            '3 mmprices/general/min_round_price',
            '3 mmprices/general/use_default_store_price',
            '3 mmfreeshipping/price/threshold',
            '3 mmfreeshipping/attr_code/weight',
            '3 mmfreeshipping/attr_code/length',
        ];

        return array_combine($keys, array_map(static fn (string $key): array => [$key], $keys));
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
            fn (string $path, string $scope, int $storeId): ?string => $this->config["$storeId $path"] ?? null
        );
        $select = $this->createMock(Select::class);
        $select->method($this->anything())->willReturnSelf();
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchAll')->willReturnOnConsecutiveCalls(...$this->rows);
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);

        return (new PriceSettings($scopeConfig, $resource))->getSettings(3);
    }
}
