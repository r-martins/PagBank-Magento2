<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Block\Adminhtml\Box\Edit;

use Magento\Backend\Block\Widget\Context;

class GenericButton
{
    public function __construct(
        private readonly Context $context
    ) {
    }

    public function getBoxId(): ?int
    {
        $id = (int) $this->context->getRequest()->getParam('box_id');

        return $id > 0 ? $id : null;
    }

    public function getUrl(string $route = '', array $params = []): string
    {
        return $this->context->getUrlBuilder()->getUrl($route, $params);
    }
}
