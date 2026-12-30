<?php
declare(strict_types=1);

namespace Magenmagic\ProductPrices\Model\Provider;

use Magento\Catalog\Api\Data\ProductInterface;

/**
 * Copy of the Verkter contract, for the unit tests. See Test/Stubs/ProductPrices/Helper/Price.php.
 */
interface DefaultProductProviderInterface
{
    public function provide(int $productId): ProductInterface;
}
