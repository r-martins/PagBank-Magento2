<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Controller\Adminhtml\Box;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Ui\Component\MassAction\Filter;
use RicardoMartins\PagBank\Model\ResourceModel\Box as BoxResource;
use RicardoMartins\PagBank\Model\ResourceModel\Box\CollectionFactory;

class MassDelete extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'RicardoMartins_PagBank::box';

    public function __construct(
        Context $context,
        private readonly Filter $filter,
        private readonly CollectionFactory $collectionFactory,
        private readonly BoxResource $boxResource
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $collection = $this->filter->getCollection($this->collectionFactory->create());
        $deleted = 0;
        foreach ($collection as $box) {
            $this->boxResource->delete($box);
            $deleted++;
        }
        if ($deleted) {
            $this->messageManager->addSuccessMessage(__('A total of %1 record(s) have been deleted.', $deleted));
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/');
    }
}
