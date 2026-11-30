<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class CheckoutPbMode implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'disabled', 'label' => __('Disabled')],
            ['value' => 'default', 'label' => __('Use as the default checkout')],
            ['value' => 'payment_method', 'label' => __('Offer as a payment method')],
        ];
    }
}
