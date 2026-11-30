<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Setup\Patch\Data;

use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * No-op. Dimension attributes must not be created on install — only when the merchant
 * selects "Create Checkout PB attributes" and saves Stores > Configuration.
 *
 * Kept so Magento patch history stays valid on environments that already applied it.
 */
class CreateProductDimensionAttributes implements DataPatchInterface
{
    public function apply()
    {
        return $this;
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }
}
