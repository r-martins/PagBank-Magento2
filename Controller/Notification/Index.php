<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Controller\Notification;

use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Payment\Model\Method\Logger;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\TransactionInterface;
use Magento\Sales\Api\TransactionRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\OrderRepository;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Magento\Sales\Model\Spi\OrderResourceInterface;
use RicardoMartins\PagBank\Gateway\Config\Config;
use RicardoMartins\PagBank\Gateway\Config\ConfigCheckoutPb;
use RicardoMartins\PagBank\Model\CheckoutPb\SessionLookup;
use RicardoMartins\PagBank\Model\CheckoutPb\TransactionRetarget;

class Index implements CsrfAwareActionInterface, HttpPostActionInterface
{
    /** @var array */
    public const PENDING_PAYMENT_STATES = [
        'new',
        'payment_review',
        'pending_payment'
    ];

    public function __construct(
        private readonly ResultFactory $resultFactory,
        private readonly RequestInterface $request,
        private readonly SerializerInterface $serializer,
        private readonly SearchCriteriaBuilder $searchCriteriaBuilder,
        private readonly OrderResourceInterface $orderResource,
        private readonly OrderRepository $orderRepository,
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly Config $config,
        private readonly Logger $logger,
        private readonly OrderCollectionFactory $orderCollectionFactory,
        private readonly SessionLookup $sessionLookup,
        private readonly TransactionRetarget $transactionRetarget
    ) {}

    /**
     * @inheritDoc
     */
    public function execute()
    {
        $result = $this->resultFactory->create(ResultFactory::TYPE_JSON);

        if (!$this->request->isPost()) {
            $result->setHttpResponseCode(404);
            return $result;
        }
        $content = $this->request->getContent();
        $hash = $this->request->getParam('hash');
        $content = $this->serializer->unserialize($content);

        $pagbankPaymentId = $content['id'];
        $orderIncrementId = $content['reference_id'];

        $this->logger->debug(['message' => __("Received PagBank Notification for order {$orderIncrementId}")]);

        if ($hash !== $this->config->getOrderHash($orderIncrementId)) {
            $message = __("Invalid hash for order {$orderIncrementId}");
            $this->logger->debug(['message' => $message, 'hash' => $hash]);
            $result->setHttpResponseCode(500);
            $result->setData(['message' => $message]);
            return $result;
        }

        $order = $this->getOrderByTransaction((string) $pagbankPaymentId);

        if (!$order) {
            $order = $this->getCheckoutPbOrderByIncrementId((string) $orderIncrementId);
        }

        if (!$order) {
            $message = __("Order {$orderIncrementId} not found");
            $this->logger->debug(['message' => $message]);
            $result->setHttpResponseCode(500);
            $result->setData(['message' => $message]);
            return $result;
        }

        if ($order->getPayment() && $order->getPayment()->getMethod() === ConfigCheckoutPb::METHOD_CODE) {
            $targetId = $this->resolveCheckoutPbOrderId((string) $pagbankPaymentId, $content, $order->getStoreId());
            if ($targetId === null) {
                $result->setHttpResponseCode(200);
                $result->setData(['message' => 'checkout pending']);
                return $result;
            }
            $this->transactionRetarget->pointAtOrder($order->getPayment(), $targetId);
        }

        $canProcess = $this->canProcessNotification($order);
        if (!$canProcess) {
            $message = __("Order {$orderIncrementId} cannot be processed. The order is in state {$order->getState()}");
            $this->logger->debug(['message' => $message]);
            $result->setHttpResponseCode(500);
            $result->setData(['message' => $message]);
            return $result;
        }

        try {
            $payment = $order->getPayment();
            $payment->update(true);
            $this->orderResource->save($order);
        } catch (\Exception $e) {
            $this->logger->debug(['message' => $e->getMessage()]);
            $result->setHttpResponseCode(500);
            return $result;
        }

        $result->setHttpResponseCode(200);

        return $result;
    }

    /**
     * @param string $transactionId
     * @return OrderInterface|null
     */
    public function getOrderByTransaction(string $transactionId)
    {
        $order = null;
        $searchCriteria = $this->searchCriteriaBuilder->addFilter('txn_id', $transactionId)
            ->addFilter(TransactionInterface::TXN_TYPE, [TransactionInterface::TYPE_ORDER, TransactionInterface::TYPE_CAPTURE], 'in')
            ->create();

        try {
            $transaction = $this->transactionRepository->getList($searchCriteria)->getFirstItem();
            $order = $this->orderRepository->get($transaction->getOrderId());
        } catch (\Exception $e) {
            $this->logger->debug(['message' => $e->getMessage()]);
            return null;
        }

        return $order;
    }

    private function getCheckoutPbOrderByIncrementId(string $incrementId): ?OrderInterface
    {
        if ($incrementId === '') {
            return null;
        }
        $order = $this->orderCollectionFactory->create()
            ->addFieldToFilter('increment_id', $incrementId)
            ->setPageSize(1)
            ->getFirstItem();
        if (!$order->getEntityId() || !$order->getPayment()) {
            return null;
        }
        if ($order->getPayment()->getMethod() !== ConfigCheckoutPb::METHOD_CODE) {
            return null;
        }

        return $order;
    }

    /**
     * @param array<string, mixed> $content
     */
    private function resolveCheckoutPbOrderId(string $notifiedId, array $content, $storeId): ?string
    {
        if ($notifiedId !== '' && !str_starts_with($notifiedId, 'chk_')) {
            return $notifiedId;
        }
        $ids = $content['order_ids'] ?? [];
        if (is_array($ids) && isset($ids[0]) && is_string($ids[0]) && $ids[0] !== '' && !str_starts_with($ids[0], 'chk_')) {
            return $ids[0];
        }
        $resolved = $this->sessionLookup->firstOrderId($notifiedId, $storeId);

        return $resolved !== null && $resolved !== '' ? $resolved : null;
    }

    /**
     * @inheritDoc
     */
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    /**
     * @inheritDoc
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }

    /**
     * @param OrderInterface $order
     * @return bool
     */
    private function canProcessNotification(OrderInterface $order)
    {
        if (in_array($order->getState(), self::PENDING_PAYMENT_STATES)) {
            return true;
        }

        return false;
    }
}
