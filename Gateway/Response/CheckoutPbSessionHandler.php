<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Gateway\Response;

use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Gateway\Data\PaymentDataObjectInterface;
use Magento\Payment\Gateway\Response\HandlerInterface;
use Magento\Sales\Api\Data\TransactionInterface;
use Magento\Sales\Model\Order\Payment;
use RicardoMartins\PagBank\Gateway\Config\Config;
use RicardoMartins\PagBank\Model\CheckoutPb\PayUrl;

class CheckoutPbSessionHandler implements HandlerInterface
{
    public function __construct(
        private readonly PayUrl $payUrl,
        private readonly Config $config
    ) {
    }

    /**
     * @param array<string, mixed> $handlingSubject
     * @param array<string, mixed> $response
     * @throws LocalizedException
     */
    public function handle(array $handlingSubject, array $response)
    {
        if (!isset($handlingSubject['payment'])) {
            throw new \InvalidArgumentException('Invalid response from gateway');
        }

        /** @var PaymentDataObjectInterface $paymentDataObject */
        $paymentDataObject = $handlingSubject['payment'];
        /** @var Payment $payment */
        $payment = $paymentDataObject->getPayment();

        $checkoutId = (string) ($response['id'] ?? '');
        $url = $this->payUrl->fromResponse($response);
        if ($checkoutId === '' || !$this->payUrl->isAllowed($url)) {
            throw new LocalizedException(__('Checkout PB did not return a payment URL.'));
        }

        $storeId = $payment->getOrder() ? $payment->getOrder()->getStoreId() : null;
        $detector = $this->config->getPartnerDetector($storeId);
        $payment->setAdditionalInformation(array_merge($payment->getAdditionalInformation() ?: [], [
            'checkout_pb_id' => $checkoutId,
            'checkout_pb_pay_url' => $url,
            'checkout_pb_expires' => (string) ($response['expiration_date'] ?? ($response['expires_at'] ?? '')),
            'payment_id' => $checkoutId,
            'is_sandbox' => $detector->isSandbox(),
            'partner' => $detector->getPartner(),
            'connect_key_fp' => $detector->fingerprint(),
        ]));

        $payment->setTransactionId($checkoutId);
        $payment->setCcTransId($checkoutId);
        $payment->setLastTransId($checkoutId);
        $payment->setIsTransactionPending(true);
        $payment->setIsTransactionClosed(false);
        $payment->setTransactionAdditionalInfo('raw_details_info', [
            'checkout_pb_id' => $checkoutId,
            'checkout_pb_pay_url' => $url,
        ]);
        $payment->addTransaction(TransactionInterface::TYPE_ORDER);

        $order = $payment->getOrder();
        if ($order) {
            $order->addCommentToStatusHistory(
                (string) __('Checkout PB session %1 created. Waiting for payment.', $checkoutId)
            );
        }
    }
}
