<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Cron;

use Magento\Framework\Encryption\Encryptor;
use Magento\Framework\Exception\InputException;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\TransactionInterface;
use Magento\Sales\Api\TransactionRepositoryInterface;
use Magento\Sales\Model\ResourceModel\Order\Collection;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory;
use RicardoMartins\PagBank\Api\Connect\ConnectInterface;
use RicardoMartins\PagBank\Api\Connect\ConsultOrderInterface;
use RicardoMartins\PagBank\Gateway\Config\Config;
use RicardoMartins\PagBank\Gateway\Config\ConfigBoleto;
use RicardoMartins\PagBank\Gateway\Config\ConfigCc;
use RicardoMartins\PagBank\Gateway\Config\ConfigCheckoutPb;
use RicardoMartins\PagBank\Gateway\Config\ConfigQrCode;
use Magento\Sales\Api\OrderManagementInterface;
use Magento\Sales\Model\Order;
use RicardoMartins\PagBank\Model\CheckoutPb\SessionLookup;
use RicardoMartins\PagBank\Model\CheckoutPb\TransactionRetarget;
use RicardoMartins\PagBank\Model\Order\PaymentUpdateApplicator;

class SalesOrderUpdater
{
    public const ORDER_STATES_ALLOWED = [
        'pending',
        'pending_payment',
        'payment_review',
        'new'
    ];

    public const ORDER_STATUS_FOR_COMMENT = [
        'CANCELED',
    ];

    public function __construct(
        private readonly CollectionFactory $orderCollectionFactory,
        private readonly ConsultOrderInterface $consultOrder,
        private readonly Config $config,
        private readonly PaymentUpdateApplicator $paymentUpdateApplicator,
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly Encryptor $encryptor,
        private readonly SessionLookup $sessionLookup,
        private readonly TransactionRetarget $transactionRetarget,
        private readonly OrderManagementInterface $orderManagement,
    ){}

    /**
     * @return void
     * @throws InputException
     * @throws \Exception
     */
    public function execute()
    {
        if (!$this->config->forceOrderUpdateCron()) {
            return;
        }

        $orders = $this->getPagBankOrders();

        /** @var OrderInterface $orders */
        foreach ($orders as $order) {
            $state = strtolower($order->getState());

            if (
                !in_array($state, self::ORDER_STATES_ALLOWED) &&
                !in_array($order->getStatus(), self::ORDER_STATUS_FOR_COMMENT)
            ) {
                $order->setData(ConnectInterface::PAGBANK_NEXT_AUTO_UPDATE_DATE, null);
                $order->save();
                continue;
            }
            $payment = $order->getPayment();
            $pagBankOrderId = $this->getTransactionId($payment);
            $checkoutResponse = null;
            if (
                $payment
                && $payment->getMethod() === ConfigCheckoutPb::METHOD_CODE
                && is_string($pagBankOrderId)
                && str_starts_with($pagBankOrderId, 'chk_')
            ) {
                $checkoutResponse = $this->sessionLookup->get($pagBankOrderId, $order->getStoreId());
                if ($checkoutResponse === null) {
                    $nextUpdate = new \DateTime('now');
                    $nextUpdate->modify('+1 hour');
                    $order->setData(
                        ConnectInterface::PAGBANK_NEXT_AUTO_UPDATE_DATE,
                        $nextUpdate->format('Y-m-d H:i:s')
                    );
                    $order->save();
                    continue;
                }
                $this->paymentUpdateApplicator->applyDataSync($order, [], $checkoutResponse);
                $resolved = $this->sessionLookup->orderIdFromResponse($checkoutResponse);
                if ($resolved === null) {
                    if ($this->sessionLookup->isExpiredOrInactive($checkoutResponse)
                        || $this->isCheckoutPbExpiredLocally($order)
                    ) {
                        $this->cancelExpiredCheckoutPb($order);
                        continue;
                    }
                    $nextUpdate = new \DateTime('now');
                    $nextUpdate->modify('+1 hour');
                    $order->setData(
                        ConnectInterface::PAGBANK_NEXT_AUTO_UPDATE_DATE,
                        $nextUpdate->format('Y-m-d H:i:s')
                    );
                    $order->save();
                    $payment->save();
                    continue;
                }
                $this->transactionRetarget->pointAtOrder($payment, $resolved);
                $pagBankOrderId = $resolved;
            }

            $pagBankResponse = $this->consultOrder->execute($pagBankOrderId);
            $charges = isset($pagBankResponse['charges']) ? $pagBankResponse['charges'] : null;

            $chargesHash = $this->encryptor->hash(json_encode($charges), Encryptor::HASH_VERSION_MD5);
            $chargesUpdated = $order->getData(ConnectInterface::PAGBANK_CHARGES) !== $chargesHash;

            if (in_array($order->getStatus(), self::ORDER_STATUS_FOR_COMMENT)) {

                if ($chargesUpdated) {
                    $order->setData(ConnectInterface::PAGBANK_CHARGES, $chargesHash);
                    $order->addCommentToStatusHistory(
                        __('There was an update on PagBank, but the order was not changed as it has been cancelled.'),
                        false
                    );
                }

                $order->setData(ConnectInterface::PAGBANK_NEXT_AUTO_UPDATE_DATE, null);
                $order->save();
                continue;
            }

            if ($chargesUpdated) {
                $this->paymentUpdateApplicator->apply($order, $pagBankResponse, $checkoutResponse);
                $order->setData(ConnectInterface::PAGBANK_NEXT_AUTO_UPDATE_DATE, null);
                $order->setData(ConnectInterface::PAGBANK_CHARGES, null);
                $order->save();
                $payment->save();
                continue;
            }

            $paymentMethod = $payment->getMethod();
            $orderCreatedAt = $order->getCreatedAt();
            $orderCreatedAt = new \DateTime($orderCreatedAt);
            $now = new \DateTime('now');
            $difference = $now->diff($orderCreatedAt);

            switch ($paymentMethod) {
                case ConfigQrCode::METHOD_CODE:
                    $pixExpiration = $pagBankResponse['qr_codes'][0]['expiration_date'];
                    $pixExpiration = new \DateTime($pixExpiration);
                    $pixExpiration->modify('+1 day');
                    $expired = !$pixExpiration->diff($now)->invert;
                    if ($expired) {
                        $order->setData(ConnectInterface::PAGBANK_NEXT_AUTO_UPDATE_DATE, null);
                        $order->save();
                        break;
                    }

                    $nextUpdate = $now;
                    if ($difference->days < 7) {
                        $nextUpdate->modify('+6 hours');
                    } elseif ($difference->days > 7) {
                        $nextUpdate->modify('+24 hours');
                    }
                    $order->setData(ConnectInterface::PAGBANK_NEXT_AUTO_UPDATE_DATE, $nextUpdate->format('Y-m-d H:i:s'));
                    $order->save();
                    break;

                case ConfigBoleto::METHOD_CODE:
                    $boletoExpiration = $pagBankResponse['charges'][0]['payment_method']['boleto']['due_date'];
                    $boletoExpiration = new \DateTime($boletoExpiration);
                    $boletoExpiration->modify('+4 days');
                    $expired = !$boletoExpiration->diff($now)->invert;
                    if ($expired) {
                        $order->setData(ConnectInterface::PAGBANK_NEXT_AUTO_UPDATE_DATE, null);
                        $order->save();
                        break;
                    }

                    $nextUpdate = $now;
                    $nextUpdate->modify('+6 hours');
                    $order->setData(ConnectInterface::PAGBANK_NEXT_AUTO_UPDATE_DATE, $nextUpdate->format('Y-m-d H:i:s'));
                    $order->save();
                    break;

                case ConfigCc::METHOD_CODE:
                    $status = $pagBankResponse['charges'][0]['status'];
                    if ($status === 'IN_ANALYSIS') {
                        if ($difference->days < 3) {
                            $nextUpdate = $now;
                            $nextUpdate->modify('+6 hours');
                            $order->setData(ConnectInterface::PAGBANK_NEXT_AUTO_UPDATE_DATE, $nextUpdate->format('Y-m-d H:i:s'));
                            $order->save();
                        } elseif ($difference->days > 3) {
                            $order->setData(ConnectInterface::PAGBANK_NEXT_AUTO_UPDATE_DATE, null);
                            $order->save();
                        }
                    }
                    break;

                case ConfigCheckoutPb::METHOD_CODE:
                    $nextUpdate = $now;
                    if ($difference->days < 2) {
                        $nextUpdate->modify('+1 hour');
                    } elseif ($difference->days < 7) {
                        $nextUpdate->modify('+6 hours');
                    } else {
                        $order->setData(ConnectInterface::PAGBANK_NEXT_AUTO_UPDATE_DATE, null);
                        $order->save();
                        break;
                    }
                    $order->setData(
                        ConnectInterface::PAGBANK_NEXT_AUTO_UPDATE_DATE,
                        $nextUpdate->format('Y-m-d H:i:s')
                    );
                    $order->save();
                    break;
            }
        }
    }

    /**
     * @return Collection
     */
    private function getPagBankOrders(): Collection
    {
        $now = new \DateTime('now');

        $collection = $this->orderCollectionFactory->create()
            ->addAttributeToSelect('*')
            ->addFieldToFilter(
                ConnectInterface::PAGBANK_NEXT_AUTO_UPDATE_DATE,
                [
                    ['lteq' => $now->format('Y-m-d H:i:s')],
                    ['null' => true]
                ]
            )
            ->addFieldToFilter('status', ['nin' => ['processing', 'canceled', 'closed', 'complete']])
            ->addFieldToFilter('state', ['nin' => ['processing', 'canceled', 'closed', 'complete']])
            ->addFieldToFilter('state', ['notnull' => true])
            ->addFieldToFilter('state', ['neq' => '']);

        $collection->getSelect()
            ->join(
                ['payment' => $collection->getTable('sales_order_payment')],
                'main_table.entity_id = payment.parent_id',
                ['method']
            )->where('payment.method LIKE ?', Config::METHOD_CODE .'%');

        return $collection->setOrder('created_at', 'ASC');
    }

    /**
     * @param $payment
     * @return mixed
     * @throws InputException
     */
    private function getTransactionId($payment): mixed
    {
        $transaction = $this->transactionRepository->getByTransactionType(
            TransactionInterface::TYPE_ORDER,
            $payment->getId()
        );

        if (!$transaction) {
            $transaction = $this->transactionRepository->getByTransactionType(
                TransactionInterface::TYPE_CAPTURE,
                $payment->getId()
            );
        }

        return $transaction->getTxnId();
    }

    private function isCheckoutPbExpiredLocally(OrderInterface $order): bool
    {
        $expires = (string) $order->getPayment()->getAdditionalInformation('checkout_pb_expires');
        if ($expires === '') {
            return false;
        }
        try {
            return new \DateTimeImmutable($expires) < new \DateTimeImmutable('now');
        } catch (\Exception) {
            return false;
        }
    }

    private function cancelExpiredCheckoutPb(OrderInterface $order): void
    {
        if (!$order instanceof Order) {
            return;
        }
        if (in_array($order->getState(), [Order::STATE_CANCELED, Order::STATE_CLOSED, Order::STATE_COMPLETE], true)) {
            $order->setData(ConnectInterface::PAGBANK_NEXT_AUTO_UPDATE_DATE, null);
            $order->save();
            return;
        }
        $order->addCommentToStatusHistory(
            __('Checkout PB expired / unpaid. Order canceled automatically.'),
            false
        );
        $order->setData(ConnectInterface::PAGBANK_NEXT_AUTO_UPDATE_DATE, null);
        $order->save();
        try {
            $this->orderManagement->cancel((int) $order->getEntityId());
        } catch (\Exception) {
            $order->cancel();
            $order->save();
        }
    }
}
