<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\Order;

use Magento\Framework\Encryption\Encryptor;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\Data\TransactionInterface;
use Magento\Sales\Api\TransactionRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use RicardoMartins\PagBank\Api\Connect\ConnectInterface;
use RicardoMartins\PagBank\Api\Connect\ConsultOrderInterface;
use RicardoMartins\PagBank\Gateway\Config\Config;
use RicardoMartins\PagBank\Gateway\Config\ConfigCheckoutPb;
use RicardoMartins\PagBank\Model\CheckoutPb\SessionLookup;
use RicardoMartins\PagBank\Model\CheckoutPb\TransactionRetarget;

class ForceUpdater
{
    public function __construct(
        private readonly ConsultOrderInterface $consultOrder,
        private readonly PaymentUpdateApplicator $paymentUpdateApplicator,
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly Encryptor $encryptor,
        private readonly SessionLookup $sessionLookup,
        private readonly TransactionRetarget $transactionRetarget,
    ) {
    }

    /**
     * Consult PagBank/Vindi and apply charge updates when anything changed.
     *
     * @return \Magento\Framework\Phrase Result message for the admin flash notice
     * @throws LocalizedException
     */
    public function execute(Order $order): \Magento\Framework\Phrase
    {
        $payment = $order->getPayment();
        if (!$payment instanceof Payment) {
            throw new LocalizedException(__('Payment information is missing for this order.'));
        }

        $method = (string) $payment->getMethod();
        if (!str_starts_with($method, Config::METHOD_CODE)) {
            throw new LocalizedException(__('This order was not paid with PagBank Integrações.'));
        }

        $pagBankOrderId = $this->getTransactionId($payment);
        if ($pagBankOrderId === null || $pagBankOrderId === '') {
            throw new LocalizedException(__('PagBank payment ID was not found on this order.'));
        }

        $checkoutResponse = null;
        if ($method === ConfigCheckoutPb::METHOD_CODE && str_starts_with($pagBankOrderId, 'chk_')) {
            $checkoutResponse = $this->sessionLookup->get($pagBankOrderId, $order->getStoreId());
            if ($checkoutResponse === null) {
                throw new LocalizedException(__('Error consulting order/checkout: empty checkout response.'));
            }
            $this->paymentUpdateApplicator->applyDataSync($order, [], $checkoutResponse);
            $order->save();
            $payment->save();

            $resolved = $this->sessionLookup->orderIdFromResponse($checkoutResponse);
            if ($resolved === null) {
                $order->addCommentToStatusHistory(
                    __(
                        'Order updated manually: checkout consulted, but no paid order is linked yet (order_ids empty).'
                    ),
                    false
                );
                $order->save();

                return __('Checkout consulted, but there is still no paid order linked.');
            }
            $this->transactionRetarget->pointAtOrder($payment, $resolved);
            $pagBankOrderId = $resolved;
        }

        try {
            $pagBankResponse = $this->consultOrder->execute($pagBankOrderId);
        } catch (\Exception $e) {
            $order->addCommentToStatusHistory(
                __('Error consulting order/checkout: %1', $e->getMessage()),
                false
            );
            $order->save();
            throw new LocalizedException(__('Error consulting order/checkout: %1', $e->getMessage()));
        }

        $charges = $pagBankResponse['charges'] ?? null;
        if (empty($charges) || empty($pagBankResponse['id'])) {
            $this->paymentUpdateApplicator->applyDataSync($order, $pagBankResponse, $checkoutResponse);
            $order->addCommentToStatusHistory(
                __('Order updated manually: no charge data returned by the API yet.'),
                false
            );
            $order->save();
            $payment->save();

            return __('No charge data returned by the API yet.');
        }

        $chargesHash = $this->encryptor->hash(json_encode($charges), Encryptor::HASH_VERSION_MD5);
        if ($order->getData(ConnectInterface::PAGBANK_CHARGES) === $chargesHash) {
            $this->paymentUpdateApplicator->applyDataSync($order, $pagBankResponse, $checkoutResponse);
            $order->addCommentToStatusHistory(
                __('Order updated manually but nothing changed since the last update.'),
                false
            );
            $order->save();
            $payment->save();

            return __('Order updated manually but nothing changed since the last update.');
        }

        $this->paymentUpdateApplicator->apply($order, $pagBankResponse, $checkoutResponse);

        $order->addCommentToStatusHistory(
            __('Order updated manually.'),
            false
        );
        $order->setData(ConnectInterface::PAGBANK_NEXT_AUTO_UPDATE_DATE, null);
        $order->setData(ConnectInterface::PAGBANK_CHARGES, $chargesHash);
        $order->save();
        $payment->save();

        return __('Order updated successfully.');
    }

    private function getTransactionId(Payment $payment): ?string
    {
        try {
            $transaction = $this->transactionRepository->getByTransactionType(
                TransactionInterface::TYPE_ORDER,
                (int) $payment->getId()
            );
            if ($transaction && $transaction->getTxnId()) {
                return (string) $transaction->getTxnId();
            }
        } catch (\Exception) {
        }

        try {
            $transaction = $this->transactionRepository->getByTransactionType(
                TransactionInterface::TYPE_CAPTURE,
                (int) $payment->getId()
            );
            if ($transaction && $transaction->getTxnId()) {
                return (string) $transaction->getTxnId();
            }
        } catch (\Exception) {
        }

        $fromAdditional = (string) (
            $payment->getAdditionalInformation('payment_id')
            ?: $payment->getAdditionalInformation('checkout_pb_id')
            ?: ''
        );

        return $fromAdditional !== '' ? $fromAdditional : null;
    }
}
