<?php
declare(strict_types=1);

namespace Magenmagic\BradSearchPrice\Test\Unit;

use Magenmagic\BradSearchPrice\Model\MagenmagicPriceCalculator;
use Magenmagic\BradSearchPrice\Model\PreloadedDefaultProductProvider;
use PHPUnit\Framework\TestCase;

/**
 * Without this wiring prices stay right, but every product is queried on its own again and nothing else fails.
 */
class DiConfigTest extends TestCase
{
    public function testTheCalculatorPricesWithThePreloadedProducts(): void
    {
        $config = simplexml_load_file(dirname(__DIR__, 2) . '/etc/di.xml');
        $helper = $config->xpath(sprintf(
            '//type[@name="%s"]/arguments/argument[@name="helper"]',
            MagenmagicPriceCalculator::class
        ));
        $this->assertCount(1, $helper);

        $provider = $config->xpath(sprintf(
            '//virtualType[@name="%s"]/arguments/argument[@name="defaultProductProvider"]',
            (string) $helper[0]
        ));
        $this->assertCount(1, $provider);
        $this->assertSame(PreloadedDefaultProductProvider::class, (string) $provider[0]);
    }
}
