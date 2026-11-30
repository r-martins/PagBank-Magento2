<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use RicardoMartins\PagBank\Model\BoxFactory;
use RicardoMartins\PagBank\Model\ResourceModel\Box as BoxResource;
use RicardoMartins\PagBank\Model\ResourceModel\Box\CollectionFactory;

/**
 * Pre-loads Correios standard boxes (empty weight / thickness estimated — not published by Correios).
 *
 * Thickness: 2 mm single-wall corrugated (B/E-flute typical for e-commerce).
 * Empty weight: rough estimates from surface area × ~500 g/m² cardboard.
 */
class SeedCorreiosBoxes implements DataPatchInterface
{
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly BoxFactory $boxFactory,
        private readonly BoxResource $boxResource,
        private readonly CollectionFactory $collectionFactory
    ) {
    }

    public function apply()
    {
        $this->moduleDataSetup->getConnection()->startSetup();

        foreach ($this->boxes() as $data) {
            $existing = $this->collectionFactory->create()
                ->addFieldToFilter('reference', $data['reference'])
                ->setPageSize(1)
                ->getFirstItem();
            if ($existing && $existing->getId()) {
                continue;
            }
            $box = $this->boxFactory->create();
            $box->addData($data);
            $this->boxResource->save($box);
        }

        $this->moduleDataSetup->getConnection()->endSetup();

        return $this;
    }

    /**
     * Dimensions are C×L×A (length × width × height) in mm. Weights in grams.
     *
     * @return list<array<string, mixed>>
     */
    private function boxes(): array
    {
        return [
            [
                'reference' => 'Caixa P04 Correios',
                'is_available' => 1,
                'outer_length' => 160,
                'outer_width' => 120,
                'outer_depth' => 40,
                'thickness' => 2,
                'empty_weight' => 50,
                'max_weight' => 1500,
                'cost' => 0,
            ],
            [
                'reference' => 'Caixa C08 Correios',
                'is_available' => 1,
                'outer_length' => 320,
                'outer_width' => 120,
                'outer_depth' => 80,
                'thickness' => 2,
                'empty_weight' => 90,
                'max_weight' => 3000,
                'cost' => 0,
            ],
            [
                'reference' => 'Caixa M08 Correios',
                'is_available' => 1,
                'outer_length' => 240,
                'outer_width' => 160,
                'outer_depth' => 80,
                'thickness' => 2,
                'empty_weight' => 100,
                'max_weight' => 3000,
                'cost' => 0,
            ],
            [
                'reference' => 'Caixa M12 Correios',
                'is_available' => 1,
                'outer_length' => 240,
                'outer_width' => 160,
                'outer_depth' => 120,
                'thickness' => 2,
                'empty_weight' => 130,
                'max_weight' => 4000,
                'cost' => 0,
            ],
            [
                'reference' => 'Caixa G08 Correios',
                'is_available' => 1,
                'outer_length' => 320,
                'outer_width' => 240,
                'outer_depth' => 80,
                'thickness' => 2,
                'empty_weight' => 160,
                'max_weight' => 6000,
                'cost' => 0,
            ],
        ];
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
