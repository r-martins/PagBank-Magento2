<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Controller\Checkout;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Sales\Api\OrderRepositoryInterface;
use RicardoMartins\PagBank\Gateway\Config\Config;

class Complete implements HttpGetActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly Config $config,
        private readonly SearchCriteriaBuilder $searchCriteriaBuilder,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly CheckoutSession $checkoutSession,
        private readonly RedirectFactory $redirectFactory
    ) {
    }

    public function execute()
    {
        $redirect = $this->redirectFactory->create();
        $incrementId = (string) $this->request->getParam('order');
        $hash = (string) $this->request->getParam('hash');
        if ($incrementId === '' || !hash_equals($this->config->getOrderHash($incrementId), $hash)) {
            return $redirect->setPath('');
        }

        $criteria = $this->searchCriteriaBuilder
            ->addFilter('increment_id', $incrementId)
            ->setPageSize(1)
            ->create();
        $orders = $this->orderRepository->getList($criteria)->getItems();
        $order = $orders ? reset($orders) : null;
        if (!$order) {
            return $redirect->setPath('');
        }

        $this->checkoutSession->setLastQuoteId($order->getQuoteId());
        $this->checkoutSession->setLastSuccessQuoteId($order->getQuoteId());
        $this->checkoutSession->setLastOrderId($order->getEntityId());
        $this->checkoutSession->setLastRealOrderId($order->getIncrementId());
        $this->checkoutSession->setLastOrderStatus($order->getStatus());
        // Success page must not auto-redirect back to the hosted pay URL after return.
        $this->checkoutSession->setData('checkout_pb_returned', 1);

        return $redirect->setPath('checkout/onepage/success');
    }
}
