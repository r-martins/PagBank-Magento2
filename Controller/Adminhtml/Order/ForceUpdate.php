<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Controller\Adminhtml\Order;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\OrderRepositoryInterface;
use RicardoMartins\PagBank\Model\Order\ForceUpdater;

class ForceUpdate extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'RicardoMartins_PagBank::force_order_update';

    public function __construct(
        Context $context,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly ForceUpdater $forceUpdater,
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        $orderId = (int) $this->getRequest()->getParam('order_id');
        $resultRedirect = $this->resultRedirectFactory->create();

        if ($orderId <= 0) {
            $this->messageManager->addErrorMessage(__('Order ID is missing.'));
            return $resultRedirect->setPath('sales/order/index');
        }

        $resultRedirect->setPath('sales/order/view', ['order_id' => $orderId]);

        try {
            $order = $this->orderRepository->get($orderId);
            $message = $this->forceUpdater->execute($order);
            $this->messageManager->addSuccessMessage($message);
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage(
                __('Unable to force order update: %1', $e->getMessage())
            );
        }

        return $resultRedirect;
    }
}
