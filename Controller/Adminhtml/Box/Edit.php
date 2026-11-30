<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Controller\Adminhtml\Box;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Result\PageFactory;
use RicardoMartins\PagBank\Model\BoxFactory;
use RicardoMartins\PagBank\Model\ResourceModel\Box as BoxResource;

class Edit extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'RicardoMartins_PagBank::box';

    public function __construct(
        Context $context,
        private readonly PageFactory $resultPageFactory,
        private readonly BoxFactory $boxFactory,
        private readonly BoxResource $boxResource,
        private readonly Registry $registry
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $id = (int) $this->getRequest()->getParam('box_id');
        $box = $this->boxFactory->create();
        if ($id > 0) {
            $this->boxResource->load($box, $id);
            if (!$box->getId()) {
                $this->messageManager->addErrorMessage(__('This package no longer exists.'));

                return $this->resultRedirectFactory->create()->setPath('*/*/');
            }
        }
        $this->registry->register('ricardomartins_pagbank_box', $box);

        $page = $this->resultPageFactory->create();
        $page->setActiveMenu('RicardoMartins_PagBank::box');
        $page->getConfig()->getTitle()->prepend(
            $box->getId() ? __('Edit Package') : __('New Package')
        );

        return $page;
    }
}
