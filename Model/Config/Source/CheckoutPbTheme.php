<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class CheckoutPbTheme implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'painel', 'label' => __('Panel (summary on the left)')],
            ['value' => 'coluna', 'label' => __('Column (stacked)')],
            ['value' => 'central', 'label' => __('Center (compact card)')],
        ];
    }
}
