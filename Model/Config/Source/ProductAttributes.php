<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\Config\Source;

use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * Product attributes suitable for mapping length / width / height / weight.
 */
class ProductAttributes implements OptionSourceInterface
{
    public function __construct(
        private readonly EavConfig $eavConfig
    ) {
    }

    public function toOptionArray(): array
    {
        $options = [['value' => '', 'label' => __('-- Please Select --')]];
        $entity = $this->eavConfig->getEntityType(Product::ENTITY);
        // Include "text" — some shipping modules (e.g. Correios) store dims as backend_type text.
        $collection = $entity->getAttributeCollection()
            ->addFieldToFilter('backend_type', ['in' => ['decimal', 'varchar', 'int', 'static', 'text']])
            ->setOrder('frontend_label', 'ASC');

        foreach ($collection as $attribute) {
            $code = (string) $attribute->getAttributeCode();
            if ($code === '' || str_starts_with($code, 'category_')) {
                continue;
            }
            $label = (string) ($attribute->getFrontendLabel() ?: $code);
            $options[] = [
                'value' => $code,
                'label' => sprintf('%s (%s)', $label, $code),
            ];
        }

        return $options;
    }
}
