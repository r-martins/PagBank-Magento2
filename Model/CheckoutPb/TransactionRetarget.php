<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\CheckoutPb;

use Magento\Sales\Api\Data\TransactionInterface;
use Magento\Sales\Api\TransactionRepositoryInterface;
use Magento\Sales\Model\Order\Payment;
use RicardoMartins\PagBank\Gateway\Config\ConfigCheckoutPb;

/**
 * Points the order transaction at the PB order id once the hosted checkout is paid.
 * Until then the transaction id is the checkout session (chk_…).
 */
class TransactionRetarget
{
    public function __construct(
        private readonly TransactionRepositoryInterface $transactionRepository
    ) {
    }

    public function pointAtOrder(Payment $payment, string $pbOrderId): void
    {
        if ($payment->getMethod() !== ConfigCheckoutPb::METHOD_CODE) {
            return;
        }
        if ($pbOrderId === '' || str_starts_with($pbOrderId, 'chk_')) {
            return;
        }
        $payment->setAdditionalInformation('payment_id', $pbOrderId);
        $payment->setLastTransId($pbOrderId);
        $payment->setTransactionId($pbOrderId);
        $payment->setCcTransId($pbOrderId);

        try {
            $transaction = $this->transactionRepository->getByTransactionType(
                TransactionInterface::TYPE_ORDER,
                (int) $payment->getId()
            );
        } catch (\Exception) {
            return;
        }
        if (!$transaction || !$transaction->getTransactionId()) {
            return;
        }
        $current = (string) $transaction->getTxnId();
        if ($current === $pbOrderId || !str_starts_with($current, 'chk_')) {
            return;
        }
        $transaction->setTxnId($pbOrderId);
        $this->transactionRepository->save($transaction);
    }
}
