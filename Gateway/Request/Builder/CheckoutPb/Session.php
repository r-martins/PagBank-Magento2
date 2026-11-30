<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Gateway\Request\Builder\CheckoutPb;

use Magento\Payment\Gateway\Data\PaymentDataObjectInterface;
use Magento\Payment\Gateway\Request\BuilderInterface;
use Magento\Sales\Model\Order;
use RicardoMartins\PagBank\Model\CheckoutPb\Payload;

class Session implements BuilderInterface
{
    public function __construct(private readonly Payload $payload)
    {
    }

    /**
     * @param array<string, mixed> $buildSubject
     * @return array<string, mixed>
     */
    public function build(array $buildSubject): array
    {
        /** @var PaymentDataObjectInterface $paymentDataObject */
        $paymentDataObject = $buildSubject['payment'];
        $payment = $paymentDataObject->getPayment();
        $order = $payment->getOrder();
        if (!$order instanceof Order) {
            throw new \InvalidArgumentException('Checkout PB requires a sales order.');
        }

        return $this->payload->build($order);
    }
}
