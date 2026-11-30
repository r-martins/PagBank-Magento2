<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\Order;

use Magento\Payment\Gateway\Data\PaymentDataObjectFactory;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Email\Sender\OrderSender;
use Magento\Sales\Model\Order\Payment;
use Psr\Log\LoggerInterface;
use RicardoMartins\PagBank\Api\Connect\ResponseInterface;
use RicardoMartins\PagBank\Gateway\Config\ConfigCheckoutPb;
use RicardoMartins\PagBank\Gateway\Response\CheckoutPbPaidSync;
use RicardoMartins\PagBank\Gateway\Response\FetchPaymentHandler;
use RicardoMartins\PagBank\Gateway\Response\PaymentDetailsHandler;
use RicardoMartins\PagBank\Gateway\Response\QrCodeDetailsHandler;
use RicardoMartins\PagBank\Model\CheckoutPb\PlaceholderCustomer;

/**
 * Applies Checkout PB + charge sync (same order as gateway fetch handlers) and sends new-order email once.
 */
class PaymentUpdateApplicator
{
    public function __construct(
        private readonly CheckoutPbPaidSync $checkoutPbPaidSync,
        private readonly PaymentDetailsHandler $paymentDetailsHandler,
        private readonly QrCodeDetailsHandler $qrCodeDetailsHandler,
        private readonly FetchPaymentHandler $fetchPaymentHandler,
        private readonly PaymentDataObjectFactory $paymentDataObjectFactory,
        private readonly OrderSender $orderSender,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Customer / address / shipping only (no capture).
     *
     * @param array<string, mixed>|null $checkoutResponse
     * @param array<string, mixed> $orderResponse
     */
    public function applyDataSync(Order $order, array $orderResponse = [], ?array $checkoutResponse = null): void
    {
        $payment = $order->getPayment();
        if (!$payment instanceof Payment || $payment->getMethod() !== ConfigCheckoutPb::METHOD_CODE) {
            return;
        }

        $paymentDataObject = $this->paymentDataObjectFactory->create($payment);
        $subject = ['payment' => $paymentDataObject];

        if (is_array($checkoutResponse) && $checkoutResponse !== []) {
            $this->checkoutPbPaidSync->handle($subject, $checkoutResponse);
        }
        if ($orderResponse !== []) {
            $this->checkoutPbPaidSync->handle($subject, $orderResponse);
            $this->paymentDetailsHandler->handle($subject, $orderResponse);
            $this->qrCodeDetailsHandler->handle($subject, $orderResponse);
        }
    }

    /**
     * @param array<string, mixed>|null $checkoutResponse GET /checkouts (shipping); optional
     * @param array<string, mixed> $orderResponse GET /orders (customer + charges)
     */
    public function apply(Order $order, array $orderResponse, ?array $checkoutResponse = null): void
    {
        $payment = $order->getPayment();
        if (!$payment instanceof Payment) {
            return;
        }

        $this->applyDataSync($order, $orderResponse, $checkoutResponse);

        $paymentDataObject = $this->paymentDataObjectFactory->create($payment);
        $this->fetchPaymentHandler->handle(['payment' => $paymentDataObject], $orderResponse);
        $this->sendNewOrderEmailIfNeeded($order, $orderResponse);
    }

    /**
     * @param array<string, mixed> $orderResponse
     */
    private function sendNewOrderEmailIfNeeded(Order $order, array $orderResponse): void
    {
        if ($order->getEmailSent()) {
            return;
        }
        if (PlaceholderCustomer::isPlaceholderEmail((string) $order->getCustomerEmail())) {
            return;
        }

        $charges = $orderResponse[ResponseInterface::CHARGES] ?? null;
        $status = is_array($charges) && isset($charges[0][ResponseInterface::CHARGE_STATUS])
            ? (string) $charges[0][ResponseInterface::CHARGE_STATUS]
            : '';
        $paidStatuses = [
            ResponseInterface::STATUS_PAID,
            ResponseInterface::STATUS_AUTHORIZED,
        ];
        if (!in_array($status, $paidStatuses, true)) {
            return;
        }

        try {
            $this->orderSender->send($order, true);
        } catch (\Exception $e) {
            $this->logger->critical(
                'Error sending Checkout PB new order email: [' . $order->getIncrementId() . '] ' . $e->getMessage()
            );
        }
    }
}
