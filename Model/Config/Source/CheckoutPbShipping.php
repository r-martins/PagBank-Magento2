<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class CheckoutPbShipping implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'free', 'label' => __('Free shipping')],
            ['value' => 'fixed', 'label' => __('Fixed amount')],
            ['value' => 'calculate', 'label' => __('Calculate shipping in Checkout PB')],
        ];
    }
}
