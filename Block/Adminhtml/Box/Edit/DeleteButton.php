<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Block\Adminhtml\Box\Edit;

use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;

class DeleteButton extends GenericButton implements ButtonProviderInterface
{
    public function getButtonData(): array
    {
        if (!$this->getBoxId()) {
            return [];
        }

        return [
            'label' => __('Delete'),
            'class' => 'delete',
            'on_click' => sprintf(
                "deleteConfirm('%s', '%s')",
                __('Are you sure you want to delete this package?'),
                $this->getUrl('*/*/delete', ['box_id' => $this->getBoxId()])
            ),
            'sort_order' => 20,
        ];
    }
}
