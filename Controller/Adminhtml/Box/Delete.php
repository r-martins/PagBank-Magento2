<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Controller\Adminhtml\Box;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use RicardoMartins\PagBank\Model\BoxFactory;
use RicardoMartins\PagBank\Model\ResourceModel\Box as BoxResource;

class Delete extends Action implements HttpPostActionInterface, HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'RicardoMartins_PagBank::box';

    public function __construct(
        Context $context,
        private readonly BoxFactory $boxFactory,
        private readonly BoxResource $boxResource
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $redirect = $this->resultRedirectFactory->create()->setPath('*/*/');
        $id = (int) $this->getRequest()->getParam('box_id');
        if ($id < 1) {
            return $redirect;
        }
        try {
            $box = $this->boxFactory->create();
            $this->boxResource->load($box, $id);
            if ($box->getId()) {
                $this->boxResource->delete($box);
                $this->messageManager->addSuccessMessage(__('You deleted the package.'));
            }
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            return $this->resultRedirectFactory->create()->setPath('*/*/edit', ['box_id' => $id]);
        }

        return $redirect;
    }
}
