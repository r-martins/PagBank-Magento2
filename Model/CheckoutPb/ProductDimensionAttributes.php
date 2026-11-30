<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\CheckoutPb;

use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Eav\Setup\EavSetup;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;

/**
 * Length / Width / Height for shipping (Checkout PB, future Envio Fácil, etc.).
 * Created only on demand (config save), placed next to Weight in General.
 */
class ProductDimensionAttributes
{
    private const GROUP = 'General';

    public function __construct(
        private readonly ModuleDataSetupInterface $setup,
        private readonly EavSetupFactory $eavSetupFactory
    ) {
    }

    /**
     * Create missing attributes (merchant opted in) and keep them next to Weight.
     */
    public function ensureExist(): void
    {
        $this->sync(true);
    }

    /**
     * Update labels/group for attributes that already exist — never creates new ones.
     */
    public function relocateExisting(): void
    {
        $this->sync(false);
    }

    private function sync(bool $createMissing): void
    {
        $eavSetup = $this->eavSetupFactory->create(['setup' => $this->setup]);
        $entityTypeId = (int) $eavSetup->getEntityTypeId(Product::ENTITY);
        $attributeSetId = (int) $eavSetup->getDefaultAttributeSetId($entityTypeId);

        foreach ($this->definitions() as $code => $meta) {
            $exists = (bool) $eavSetup->getAttributeId(Product::ENTITY, $code);
            if (!$exists) {
                if (!$createMissing) {
                    continue;
                }
                $eavSetup->addAttribute(Product::ENTITY, $code, [
                    'type' => 'decimal',
                    'label' => $meta['label'],
                    'input' => 'text',
                    'required' => false,
                    'sort_order' => $meta['sort_order'],
                    'global' => ScopedAttributeInterface::SCOPE_GLOBAL,
                    'group' => self::GROUP,
                    'used_in_product_listing' => false,
                    'visible_on_front' => false,
                    'user_defined' => true,
                    'searchable' => false,
                    'filterable' => false,
                    'comparable' => false,
                    'visible' => true,
                    'is_html_allowed_on_front' => false,
                    'note' => $meta['note'],
                ]);
            } else {
                $eavSetup->updateAttribute(Product::ENTITY, $code, 'frontend_label', $meta['label']);
                $eavSetup->updateAttribute(Product::ENTITY, $code, 'note', $meta['note']);
            }
            $eavSetup->addAttributeToGroup(
                $entityTypeId,
                $attributeSetId,
                self::GROUP,
                $code,
                $meta['sort_order']
            );
        }

        $this->removeEmptyCheckoutPbGroup($eavSetup, $entityTypeId, $attributeSetId);
    }

    /**
     * @return array<string, array{label:string,sort_order:int,note:string}>
     */
    private function definitions(): array
    {
        return [
            ProductDims::ATTR_LENGTH => [
                'label' => 'Length',
                'sort_order' => 71,
                // Stored in DB (attribute notes are not passed through __() in the product form).
                'note' => 'Centímetros. Usado no cálculo de embalagem para frete.',
            ],
            ProductDims::ATTR_WIDTH => [
                'label' => 'Width',
                'sort_order' => 72,
                'note' => 'Centímetros. Usado no cálculo de embalagem para frete.',
            ],
            ProductDims::ATTR_HEIGHT => [
                'label' => 'Height',
                'sort_order' => 73,
                'note' => 'Centímetros. Usado no cálculo de embalagem para frete.',
            ],
        ];
    }

    private function removeEmptyCheckoutPbGroup(EavSetup $eavSetup, int $entityTypeId, int $attributeSetId): void
    {
        try {
            $groupId = $eavSetup->getAttributeGroupId($entityTypeId, $attributeSetId, 'Checkout PB');
        } catch (\Exception) {
            return;
        }
        if (!$groupId) {
            return;
        }
        $connection = $this->setup->getConnection();
        $count = (int) $connection->fetchOne(
            $connection->select()
                ->from($this->setup->getTable('eav_entity_attribute'), 'COUNT(*)')
                ->where('attribute_group_id = ?', $groupId)
        );
        if ($count === 0) {
            $eavSetup->removeAttributeGroup($entityTypeId, $attributeSetId, 'Checkout PB');
        }
    }
}
