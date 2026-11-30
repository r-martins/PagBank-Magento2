<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class CheckoutPbMethods implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'CREDIT_CARD', 'label' => __('Credit Card')],
            ['value' => 'PIX', 'label' => __('Pix')],
            ['value' => 'BOLETO', 'label' => __('Boleto')],
        ];
    }
}
