<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use RicardoMartins\PagBank\Model\CheckoutPb\ProductDimensionAttributes;

/**
 * Moves existing dimension attributes next to Weight and drops Checkout PB branding.
 */
class RelocateProductDimensionAttributes implements DataPatchInterface
{
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly ProductDimensionAttributes $productDimensionAttributes
    ) {
    }

    public function apply()
    {
        $this->moduleDataSetup->getConnection()->startSetup();
        // Only update/move attributes that already exist — never create on install.
        $this->productDimensionAttributes->relocateExisting();
        $this->moduleDataSetup->getConnection()->endSetup();

        return $this;
    }

    public static function getDependencies(): array
    {
        return [CreateProductDimensionAttributes::class];
    }

    public function getAliases(): array
    {
        return [];
    }
}
