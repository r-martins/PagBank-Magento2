<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Gateway\Response;

use Magento\Payment\Gateway\Data\PaymentDataObjectInterface;
use Magento\Payment\Gateway\Response\HandlerInterface;
use Magento\Sales\Api\Data\OrderAddressInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use RicardoMartins\PagBank\Gateway\Config\ConfigCheckoutPb;
use RicardoMartins\PagBank\Model\CheckoutPb\PlaceholderCustomer;

/**
 * Aligns the Magento order with Checkout PB / paid order data before capture.
 * Accepts GET order (customer + shipping) or GET checkout (shipping only).
 */
class CheckoutPbPaidSync implements HandlerInterface
{
    /**
     * @param array<string, mixed> $handlingSubject
     * @param array<string, mixed> $response
     */
    public function handle(array $handlingSubject, array $response)
    {
        if (!isset($handlingSubject['payment'])) {
            return;
        }
        /** @var PaymentDataObjectInterface|Order $paymentDataObject */
        $paymentDataObject = $handlingSubject['payment'];
        /** @var Payment $payment */
        $payment = $paymentDataObject instanceof Order
            ? $paymentDataObject->getPayment()
            : $paymentDataObject->getPayment();
        if (!$payment instanceof Payment || $payment->getMethod() !== ConfigCheckoutPb::METHOD_CODE) {
            return;
        }
        $order = $payment->getOrder();
        if (!$order instanceof Order || $order->getTotalInvoiced() > 0) {
            return;
        }

        $this->applyCustomer($order, $response);
        $this->applyAddresses($order, $response);
        $this->applyShipping($order, $response);

        if (!PlaceholderCustomer::isPlaceholderEmail((string) $order->getCustomerEmail())) {
            $payment->setAdditionalInformation('checkout_pb_placeholder_customer', 0);
        }
    }

    /**
     * @param array<string, mixed> $response
     */
    private function applyCustomer(Order $order, array $response): void
    {
        $customer = $response['customer'] ?? null;
        if (!is_array($customer)) {
            return;
        }
        $email = trim((string) ($customer['email'] ?? ''));
        if ($email !== '' && !PlaceholderCustomer::isPlaceholderEmail($email)) {
            $order->setCustomerEmail($email);
            if ($order->getBillingAddress()) {
                $order->getBillingAddress()->setEmail($email);
            }
        }
        $name = trim((string) ($customer['name'] ?? ''));
        if ($name !== '') {
            $parts = preg_split('/\s+/', $name, 2) ?: [];
            $order->setCustomerFirstname($parts[0] ?? $name);
            $order->setCustomerLastname($parts[1] ?? 'Checkout PB');
        }
        $taxId = preg_replace('/\D+/', '', (string) ($customer['tax_id'] ?? '')) ?? '';
        if ($taxId !== '' && $order->getBillingAddress()) {
            $order->getBillingAddress()->setVatId($taxId);
        }
    }

    /**
     * @param array<string, mixed> $response
     */
    private function applyAddresses(Order $order, array $response): void
    {
        $customer = is_array($response['customer'] ?? null) ? $response['customer'] : [];
        $billingData = is_array($customer['address'] ?? null) ? $customer['address'] : [];
        if ($billingData !== [] && $order->getBillingAddress()) {
            $this->mapAddress($order->getBillingAddress(), $billingData, $customer);
        }

        $shipping = is_array($response['shipping'] ?? null) ? $response['shipping'] : [];
        $shippingData = is_array($shipping['address'] ?? null) ? $shipping['address'] : [];
        if ($shippingData !== [] && $order->getShippingAddress() && !$order->getIsVirtual()) {
            $this->mapAddress($order->getShippingAddress(), $shippingData, $customer);
        }
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $customer
     */
    private function mapAddress(OrderAddressInterface $address, array $data, array $customer): void
    {
        $street = trim((string) ($data['street'] ?? ''));
        $number = trim((string) ($data['number'] ?? ''));
        $complement = trim((string) ($data['complement'] ?? ''));
        $locality = trim((string) ($data['locality'] ?? ($data['district'] ?? '')));
        $lines = array_values(array_filter([$street, $number, $complement, $locality], static fn ($v) => $v !== ''));
        if ($lines !== []) {
            $address->setStreet($lines);
        }
        if (!empty($data['city'])) {
            $address->setCity((string) $data['city']);
        }
        if (!empty($data['region_code'])) {
            $address->setRegion((string) $data['region_code']);
            $address->setRegionCode((string) $data['region_code']);
        }
        $postcode = preg_replace('/\D+/', '', (string) ($data['postal_code'] ?? '')) ?? '';
        if ($postcode !== '') {
            $address->setPostcode($postcode);
        }
        $country = strtoupper((string) ($data['country'] ?? 'BRA'));
        $address->setCountryId($country === 'BRA' ? 'BR' : substr($country, 0, 2));

        $name = trim((string) ($customer['name'] ?? ''));
        if ($name !== '') {
            $parts = preg_split('/\s+/', $name, 2) ?: [];
            $address->setFirstname($parts[0] ?? $name);
            $address->setLastname($parts[1] ?? 'Checkout PB');
        }
        $phone = $this->phoneDigits($customer['phone'] ?? ($customer['phones'][0] ?? ($data['phone'] ?? null)));
        if ($phone !== '') {
            $address->setTelephone($phone);
        }
        if (!empty($customer['email']) && !PlaceholderCustomer::isPlaceholderEmail((string) $customer['email'])) {
            $address->setEmail((string) $customer['email']);
        }
    }

    /**
     * @param array<string, mixed> $response
     */
    private function applyShipping(Order $order, array $response): void
    {
        $shipping = $response['shipping'] ?? null;
        if (!is_array($shipping) || $order->getIsVirtual()) {
            return;
        }

        $labelRaw = $shipping['service_type']
            ?? $shipping['method']
            ?? ($shipping['selected']['service_type'] ?? null)
            ?? ($shipping['selected']['method'] ?? null)
            ?? '';
        $label = is_scalar($labelRaw) ? trim((string) $labelRaw) : '';
        if ($label !== '') {
            $order->setShippingDescription($label);
        }

        if (!isset($shipping['amount']) && !isset($shipping['selected']['amount'])) {
            return;
        }
        $rawAmount = $shipping['amount'] ?? ($shipping['selected']['amount'] ?? 0);
        $amount = round(((int) $rawAmount) / 100, 2);
        $current = round((float) $order->getShippingAmount(), 2);
        if (abs($current - $amount) < 0.009) {
            return;
        }
        $delta = $amount - $current;
        $order->setShippingAmount($amount);
        $order->setBaseShippingAmount($amount);
        $order->setShippingInclTax($amount);
        $order->setBaseShippingInclTax($amount);
        $order->setGrandTotal(round((float) $order->getGrandTotal() + $delta, 2));
        $order->setBaseGrandTotal(round((float) $order->getBaseGrandTotal() + $delta, 2));
        $order->setTotalDue(round((float) $order->getTotalDue() + $delta, 2));
        $order->setBaseTotalDue(round((float) $order->getBaseTotalDue() + $delta, 2));
    }

    private function phoneDigits(mixed $phone): string
    {
        if (is_array($phone)) {
            if (isset($phone['number']) || isset($phone['area']) || isset($phone['area_code'])) {
                $phone = implode('', [
                    (string) ($phone['country'] ?? ($phone['country_code'] ?? '')),
                    (string) ($phone['area'] ?? ($phone['area_code'] ?? '')),
                    (string) ($phone['number'] ?? ''),
                ]);
            } else {
                $scalar = '';
                foreach ($phone as $value) {
                    if (is_scalar($value) && (string) $value !== '') {
                        $scalar = (string) $value;
                        break;
                    }
                }
                $phone = $scalar;
            }
        }
        if (!is_scalar($phone)) {
            return '';
        }

        return preg_replace('/\D+/', '', (string) $phone) ?? '';
    }
}
