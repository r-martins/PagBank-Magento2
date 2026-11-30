<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Block\Adminhtml\Box\Edit;

use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;

class SaveButton extends GenericButton implements ButtonProviderInterface
{
    public function getButtonData(): array
    {
        return [
            'label' => __('Save'),
            'class' => 'save primary',
            'data_attribute' => [
                'mage-init' => [
                    'buttonAdapter' => [
                        'actions' => [
                            [
                                'targetName' => 'ricardomartins_pagbank_box_form.ricardomartins_pagbank_box_form',
                                'actionName' => 'save',
                                'params' => [true, ['back' => 'close']],
                            ],
                        ],
                    ],
                ],
            ],
            'sort_order' => 30,
        ];
    }
}
