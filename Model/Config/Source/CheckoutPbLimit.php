<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class CheckoutPbLimit implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'no', 'label' => __('No (recommended)')],
            ['value' => 'yes', 'label' => __('Yes')],
        ];
    }
}
