<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\CheckoutPb;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Directory\Model\RegionFactory;
use Magento\Directory\Model\ResourceModel\Region as RegionResource;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Registry;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\QuoteFactory;
use Magento\Quote\Model\QuoteManagement;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Store\Model\StoreManagerInterface;
use RicardoMartins\PagBank\Gateway\Config\ConfigCheckoutPb;

/**
 * Places a Magento order that the Checkout PB initialize command turns into a hosted session.
 */
class QuotePlacer
{
    public const SHIPPING_METHOD = 'rmpagbank_checkoutpb_hosted';

    public function __construct(
        private readonly ConfigCheckoutPb $config,
        private readonly QuoteManagement $quoteManagement,
        private readonly QuoteFactory $quoteFactory,
        private readonly CartRepositoryInterface $quoteRepository,
        private readonly CheckoutSession $checkoutSession,
        private readonly CustomerSession $customerSession,
        private readonly StoreManagerInterface $storeManager,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly RegionFactory $regionFactory,
        private readonly RegionResource $regionResource,
        private readonly Registry $registry,
        private readonly PayUrl $payUrl
    ) {
    }

    /**
     * @throws LocalizedException
     */
    public function placeFromCart(string $flow): Order
    {
        $quote = $this->checkoutSession->getQuote();
        if (!$quote->getItemsCount()) {
            throw new LocalizedException(__('Your cart is empty.'));
        }

        return $this->place($quote, $flow, true);
    }

    /**
     * @param array<string, mixed> $buyRequest
     * @throws LocalizedException
     */
    public function placeFromProduct(int $productId, array $buyRequest): Order
    {
        $store = $this->storeManager->getStore();
        $product = $this->productRepository->getById($productId, false, $store->getId());
        $quote = $this->quoteFactory->create();
        $quote->setStoreId($store->getId());
        $quote->setIsActive(false);
        $quote->setBaseCurrencyCode($store->getBaseCurrencyCode());
        $quote->setQuoteCurrencyCode($store->getCurrentCurrencyCode());
        $quote->setStoreCurrencyCode($store->getCurrentCurrencyCode());
        $result = $quote->addProduct($product, new DataObject($buyRequest));
        if (is_string($result)) {
            throw new LocalizedException(__($result));
        }
        $quote->collectTotals();
        if (!$quote->getItemsCount()) {
            throw new LocalizedException(__('Could not add the product to the order.'));
        }

        // Persist before payment: Quote::getPayment() only calls setQuote() when the quote has an ID.
        // Without that, importData → getMethodInstance() fatals on getStoreId() of a null quote.
        $this->quoteRepository->save($quote);
        $quote = $this->quoteRepository->get((int) $quote->getId());

        return $this->place($quote, ConfigCheckoutPb::FLOW_ONE_CLICK, false);
    }

    /**
     * @throws LocalizedException
     */
    private function place(Quote $quote, string $flow, bool $cartQuote): Order
    {
        $this->prepareCustomer($quote, $flow);

        $shippingAmount = $this->shippingAmount($flow, $quote->getStoreId());
        $this->registry->unregister('rm_pagbank_checkout_pb_place');
        $this->registry->unregister('rm_pagbank_checkout_pb_ship_amount');
        // Registry must be set before importData/submit so isAvailable() allows the method in default mode.
        $this->registry->register('rm_pagbank_checkout_pb_place', true);
        $this->registry->register('rm_pagbank_checkout_pb_ship_amount', $shippingAmount);

        $payment = $quote->getPayment();
        if (!$payment->getQuote()) {
            $payment->setQuote($quote);
        }
        $payment->importData(['method' => ConfigCheckoutPb::METHOD_CODE]);
        $payment->setAdditionalInformation('checkout_pb_flow', $flow);
        // Magento needs a valid order; placeholders must not be sent as Checkout PB prefill.
        $payment->setAdditionalInformation(
            'checkout_pb_placeholder_customer',
            $this->usingPlaceholderCustomer($quote) ? 1 : 0
        );

        try {
            if (!$quote->isVirtual()) {
                $this->assignCheckoutPbShipping($quote);
            }
            $quote->setTotalsCollectedFlag(false);
            $quote->collectTotals();
            $order = $this->quoteManagement->submit($quote);
        } catch (LocalizedException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new LocalizedException(__($e->getMessage()));
        } finally {
            $this->registry->unregister('rm_pagbank_checkout_pb_place');
            $this->registry->unregister('rm_pagbank_checkout_pb_ship_amount');
        }

        if (!$order instanceof Order || !$order->getEntityId()) {
            throw new LocalizedException(__('Could not create the order.'));
        }

        $url = (string) $order->getPayment()->getAdditionalInformation('checkout_pb_pay_url');
        if (!$this->payUrl->isAllowed($url)) {
            $order->cancel();
            $order->addCommentToStatusHistory(
                (string) __('Order canceled: Checkout PB did not return a payment URL.')
            );
            $this->orderRepository->save($order);
            throw new LocalizedException(__('Checkout PB did not return a payment URL.'));
        }

        if ($cartQuote) {
            $this->checkoutSession->setLastQuoteId($quote->getId());
            $this->checkoutSession->setLastSuccessQuoteId($quote->getId());
            $this->checkoutSession->setLastOrderId($order->getId());
            $this->checkoutSession->setLastRealOrderId($order->getIncrementId());
            $this->checkoutSession->setLastOrderStatus($order->getStatus());
        }

        return $order;
    }

    private function shippingAmount(string $flow, $storeId): float
    {
        if ($flow === ConfigCheckoutPb::FLOW_PAYMENT_METHOD || $flow === ConfigCheckoutPb::FLOW_ONE_CLICK) {
            return 0.0;
        }
        if ($this->config->getShippingMode($storeId) === 'fixed') {
            return $this->config->getFixedShippingAmount($storeId);
        }

        return 0.0;
    }

    /**
     * True when we still lack real shopper identity (hosted default / one-click before Checkout PB).
     */
    private function usingPlaceholderCustomer(Quote $quote): bool
    {
        $email = (string) $quote->getCustomerEmail();
        if (PlaceholderCustomer::isPlaceholderEmail($email)) {
            return true;
        }
        $billing = $quote->getBillingAddress();
        $street = trim(implode('', (array) $billing->getStreet()));
        if ($street === '' || str_starts_with($street, 'A confirmar')) {
            return true;
        }

        return false;
    }

    /**
     * Magento requires a collected rate matching the shipping method (even for FREE / R$ 0).
     */
    private function assignCheckoutPbShipping(Quote $quote): void
    {
        $shipping = $quote->getShippingAddress();
        $this->copyAddressGaps($quote->getBillingAddress(), $shipping);
        $shipping->setCollectShippingRates(true);
        $shipping->removeAllShippingRates();
        $shipping->setShippingMethod(null);
        // Collect rates while the Checkout PB carrier registry flag is set.
        $shipping->collectShippingRates();
        $rate = $shipping->getShippingRateByCode(self::SHIPPING_METHOD);
        if (!$rate) {
            throw new LocalizedException(
                __('Could not assign Checkout PB shipping. Check that the Checkout PB carrier is enabled.')
            );
        }
        $shipping->setShippingMethod(self::SHIPPING_METHOD);
        $quote->setTotalsCollectedFlag(false);
        $quote->collectTotals();
        // collectTotals can rebuild rates; re-assert method + rate presence.
        if (!$shipping->getShippingRateByCode(self::SHIPPING_METHOD)) {
            $shipping->setCollectShippingRates(true);
            $shipping->collectShippingRates();
        }
        $shipping->setShippingMethod(self::SHIPPING_METHOD);
    }

    private function prepareCustomer(Quote $quote, string $flow): void
    {
        $email = (string) $quote->getCustomerEmail();
        $first = (string) $quote->getCustomerFirstname();
        $last = (string) $quote->getCustomerLastname();
        if ($this->customerSession->isLoggedIn()) {
            $customer = $this->customerSession->getCustomer();
            $quote->setCustomerId((int) $customer->getId());
            $quote->setCustomerIsGuest(false);
            $quote->setCustomerGroupId((int) $customer->getGroupId());
            $email = $email !== '' ? $email : (string) $customer->getEmail();
            $first = $first !== '' ? $first : (string) $customer->getFirstname();
            $last = $last !== '' ? $last : (string) $customer->getLastname();
        } else {
            $quote->setCustomerIsGuest(true);
            $quote->setCustomerId(null);
        }
        if ($email === '') {
            $email = PlaceholderCustomer::email((int) $quote->getId());
        }
        if ($first === '') {
            $first = 'Comprador';
        }
        if ($last === '') {
            $last = 'Checkout PB';
        }
        $quote->setCustomerEmail($email);
        $quote->setCustomerFirstname($first);
        $quote->setCustomerLastname($last);

        // Hosted flows collect the real address on Checkout PB; Magento only needs a valid placeholder.
        $hostedPlaceholder = in_array(
            $flow,
            [ConfigCheckoutPb::FLOW_DEFAULT, ConfigCheckoutPb::FLOW_ONE_CLICK],
            true
        );

        $billing = $quote->getBillingAddress();
        $billing->setEmail($email);
        $billing->setFirstname($billing->getFirstname() ?: $first);
        $billing->setLastname($billing->getLastname() ?: $last);
        if ($hostedPlaceholder || !$billing->getCountryId()) {
            $billing->setCountryId('BR');
        }
        if (!$billing->getCity()) {
            $billing->setCity('São Paulo');
        }
        if (!$billing->getPostcode()) {
            $billing->setPostcode('01001000');
        }
        if (!$billing->getTelephone()) {
            $billing->setTelephone('11999999999');
        }
        if ($this->streetEmpty($billing)) {
            $billing->setStreet(['A confirmar', '0', 'Centro']);
        }
        $this->ensureRegion($billing);
        $billing->setSaveInAddressBook(0);
        if ($quote->getCustomerId()) {
            $billing->setCustomerId((int) $quote->getCustomerId());
        }

        if (!$quote->isVirtual()) {
            $shipping = $quote->getShippingAddress();
            if ($hostedPlaceholder) {
                $shipping->setCountryId('BR');
            }
            $this->copyAddressGaps($billing, $shipping);
            $shipping->setSameAsBilling(1);
            $shipping->setSaveInAddressBook(0);
            $shipping->setEmail($email);
            if ($quote->getCustomerId()) {
                $shipping->setCustomerId((int) $quote->getCustomerId());
            }
            $this->ensureRegion($shipping);
        }
    }

    private function copyAddressGaps(Address $from, Address $to): void
    {
        if (!$to->getFirstname()) {
            $to->setFirstname((string) $from->getFirstname());
        }
        if (!$to->getLastname()) {
            $to->setLastname((string) $from->getLastname());
        }
        if (!$to->getCountryId()) {
            $to->setCountryId((string) ($from->getCountryId() ?: 'BR'));
        }
        if (!$to->getCity()) {
            $to->setCity((string) $from->getCity());
        }
        if (!$to->getPostcode()) {
            $to->setPostcode((string) $from->getPostcode());
        }
        if (!$to->getTelephone()) {
            $to->setTelephone((string) $from->getTelephone());
        }
        if ($this->streetEmpty($to)) {
            $to->setStreet($from->getStreet());
        }
        if (!$to->getRegionId() && $from->getRegionId()) {
            $to->setRegionId($from->getRegionId());
            $to->setRegionCode($from->getRegionCode());
            $to->setRegion($from->getRegion());
        }
        $this->ensureRegion($to);
    }

    private function streetEmpty(Address $address): bool
    {
        return trim(implode('', (array) $address->getStreet())) === '';
    }

    private function ensureRegion(Address $address): void
    {
        $countryId = trim((string) $address->getCountryId());
        if ($countryId === '') {
            $countryId = 'BR';
            $address->setCountryId($countryId);
        }

        $regionId = (int) $address->getRegionId();
        if ($regionId > 0) {
            $region = $this->regionFactory->create();
            $this->regionResource->load($region, $regionId);
            if ($region->getId() && (string) $region->getCountryId() === $countryId) {
                $this->assignRegion($address, $region);

                return;
            }
            // regionId from another country (or stale quote data) — clear and resolve again
            $address->setRegionId(null);
            $address->setRegionCode('');
            $address->setRegion('');
        }

        $code = strtoupper(trim((string) ($address->getRegionCode() ?: '')));
        $region = $this->regionFactory->create();
        if (strlen($code) === 2) {
            $this->regionResource->loadByCode($region, $code, $countryId);
        }
        if (!$region->getId() && $countryId === 'BR') {
            $this->regionResource->loadByCode($region, 'SP', 'BR');
        }
        if ($region->getId()) {
            $this->assignRegion($address, $region);
        }
    }

    private function assignRegion(Address $address, \Magento\Directory\Model\Region $region): void
    {
        // Magento Country validator compares regionId with getAllIds() using strict in_array;
        // collection IDs are strings — keep the same type.
        $address->setRegionId((string) $region->getId());
        $address->setRegionCode((string) $region->getCode());
        $address->setRegion((string) $region->getName());
    }
}
