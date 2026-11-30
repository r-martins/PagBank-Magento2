<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class CheckoutPbDimsMode implements OptionSourceInterface
{
    public const MODE_MODULE = 'module';

    public const MODE_MAP = 'map';

    public function toOptionArray(): array
    {
        return [
            [
                'value' => self::MODE_MAP,
                'label' => __('Map existing product attributes'),
            ],
            [
                'value' => self::MODE_MODULE,
                'label' => __('Create Length/Width/Height attributes on save'),
            ],
        ];
    }
}
