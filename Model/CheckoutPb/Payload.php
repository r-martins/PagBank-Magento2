<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\CheckoutPb;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Item as OrderItem;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use RicardoMartins\PagBank\Gateway\Config\Config;
use RicardoMartins\PagBank\Gateway\Config\ConfigCheckoutPb;
use RicardoMartins\PagBank\Model\Request\Customer\StreetAddressMapper;

/**
 * Builds the PB v1 POST /checkouts body (amounts in cents).
 */
class Payload
{
    public function __construct(
        private readonly ConfigCheckoutPb $checkoutConfig,
        private readonly Config $config,
        private readonly Discount $discount,
        private readonly Installments $installments,
        private readonly Boxes $boxes,
        private readonly ProductDims $productDims,
        private readonly StreetAddressMapper $streetAddressMapper,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly ImageHelper $imageHelper,
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(Order $order): array
    {
        $storeId = $order->getStoreId();
        $flow = (string) $order->getPayment()->getAdditionalInformation('checkout_pb_flow');
        if (!in_array($flow, [
            ConfigCheckoutPb::FLOW_DEFAULT,
            ConfigCheckoutPb::FLOW_ONE_CLICK,
            ConfigCheckoutPb::FLOW_PAYMENT_METHOD,
        ], true)) {
            $flow = ConfigCheckoutPb::FLOW_PAYMENT_METHOD;
        }

        $items = $this->items($order);
        if ($items === []) {
            throw new \InvalidArgumentException('Checkout PB order has no billable items.');
        }

        $shipping = $this->shipping($order, $flow, $storeId);
        $subtotal = 0.0;
        foreach ($items as $item) {
            $subtotal += ($item['unit_amount'] * $item['quantity']) / 100;
        }
        $shippingReais = isset($shipping['amount']) ? ((int) $shipping['amount']) / 100 : 0.0;
        $pbDiscount = $this->discount->amount(
            $this->checkoutConfig->getDiscountConfig($storeId),
            $subtotal,
            $shippingReais,
            $this->checkoutConfig->discountExcludesShipping($storeId)
        );
        $catalogDiscount = abs((float) $order->getDiscountAmount());
        $discountCents = $this->discount->toCents($pbDiscount + $catalogDiscount);

        $methods = $this->checkoutConfig->getPaymentMethods($storeId);
        $paymentMethods = [];
        foreach ($methods as $type) {
            $paymentMethods[] = ['type' => $type];
        }

        $orderTotalReais = max(0.0, $subtotal + $shippingReais - ($discountCents / 100));
        $payload = [
            'reference_id' => (string) $order->getIncrementId(),
            'customer_modifiable' => true,
            'items' => $items,
            'payment_methods' => $paymentMethods,
            'notification_urls' => [$this->notificationUrl($order)],
            'return_url' => $this->returnUrl($order),
            'redirect_url' => $this->returnUrl($order),
            'reusable' => false,
            'expiration_date' => (new \DateTimeImmutable('now'))
                ->modify('+' . $this->checkoutConfig->getExpiryMinutes($storeId) . ' minutes')
                ->format(\DateTimeInterface::ATOM),
            'store_id' => $storeId,
        ];

        // Prefill only real shopper data. Magento placeholders stay on the order, not in the hosted form.
        $customer = $this->customer($order);
        if ($customer !== []) {
            $payload['customer'] = $customer;
        }

        if ($shipping !== []) {
            $payload['shipping'] = $shipping;
        }
        if ($discountCents > 0) {
            $payload['discount_amount'] = $discountCents;
        }

        $configs = $this->paymentMethodConfigs($storeId, $methods, $orderTotalReais);
        if ($configs !== []) {
            $payload['payment_methods_configs'] = $configs;
        }

        $branding = $this->branding($storeId);
        if ($branding !== []) {
            $payload['branding'] = $branding;
        }
        $background = $this->checkoutConfig->getSummaryBackground($storeId);
        if ($this->isHttpsImage($background)) {
            $payload['extras'] = ['summary_background_image' => $background];
        }
        $ga4 = $this->checkoutConfig->getGa4($storeId);
        if ($ga4 !== '' && preg_match('/^G-[A-Z0-9]+$/i', $ga4)) {
            $payload['analytics'] = ['ga4_measurement_id' => $ga4];
        }

        return $payload;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function items(Order $order): array
    {
        $rows = [];
        foreach ($order->getAllItems() as $item) {
            if (!$item instanceof OrderItem || $item->getParentItem()) {
                continue;
            }
            $qty = (int) $item->getQtyOrdered();
            if ($qty < 1) {
                continue;
            }
            $rowTotal = (float) $item->getRowTotal();
            if ($rowTotal <= 0) {
                continue;
            }
            $unit = $rowTotal / $qty;
            $row = [
                'reference_id' => substr((string) ($item->getSku() ?: $item->getProductId()), 0, 255),
                'name' => substr((string) $item->getName(), 0, 100) ?: 'Item',
                'quantity' => $qty,
                'unit_amount' => $this->discount->toCents($unit),
            ];
            $product = $this->loadProduct((int) $item->getProductId());
            if ($product) {
                $image = $this->productImageUrl($product);
                if ($image !== null) {
                    $row['image_url'] = $image;
                }
                $dims = $this->productDims->forProduct($product, $order->getStoreId());
                if ($dims !== null) {
                    $row = array_merge($row, $dims);
                }
            }
            if ($row['unit_amount'] < 1) {
                continue;
            }
            $rows[] = $row;
        }

        $tax = (float) $order->getTaxAmount();
        if ($tax > 0) {
            $rows[] = [
                'reference_id' => 'tax',
                'name' => 'Impostos',
                'quantity' => 1,
                'unit_amount' => $this->discount->toCents($tax),
            ];
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private function shipping(Order $order, string $flow, $storeId): array
    {
        if ($order->getIsVirtual()) {
            return [];
        }

        if ($flow === ConfigCheckoutPb::FLOW_PAYMENT_METHOD) {
            return $this->shippingFromOrder($order);
        }

        $mode = $flow === ConfigCheckoutPb::FLOW_ONE_CLICK
            ? 'calculate'
            : $this->checkoutConfig->getShippingMode($storeId);

        if ($mode === 'calculate') {
            $origin = preg_replace('/\D+/', '', $this->originPostcode($storeId)) ?? '';
            if (strlen($origin) !== 8) {
                throw new \InvalidArgumentException(
                    'Configure the origin postal code to calculate shipping in Checkout PB.'
                );
            }
            $boxes = $this->boxes->toPayload();
            if ($boxes === []) {
                throw new \InvalidArgumentException(
                    'Register at least one available package under Catalog > Packages.'
                );
            }

            return [
                'type' => 'CALCULATE',
                'origin_postal_code' => $origin,
                'boxes' => $boxes,
                'address_modifiable' => true,
            ];
        }

        if ($mode === 'fixed') {
            $cents = $this->discount->toCents($this->checkoutConfig->getFixedShippingAmount($storeId));
            if ($cents > 0) {
                return [
                    'type' => 'FIXED',
                    'amount' => $cents,
                    'address_modifiable' => true,
                ];
            }
        }

        return [
            'type' => 'FREE',
            'amount' => 0,
            'address_modifiable' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function shippingFromOrder(Order $order): array
    {
        $address = $order->getShippingAddress();
        $amount = $this->discount->toCents((float) $order->getShippingAmount());
        $shipping = [
            'type' => $amount > 0 ? 'FIXED' : 'FREE',
            'amount' => $amount,
            'address_modifiable' => false,
        ];
        $method = (string) $order->getShippingMethod();
        if (stripos($method, 'sedex') !== false) {
            $shipping['service_type'] = 'SEDEX';
        } elseif (stripos($method, 'pac') !== false) {
            $shipping['service_type'] = 'PAC';
        }
        if ($address && trim(implode('', (array) $address->getStreet())) !== '') {
            $mapped = $this->addressFromMagento($address);
            if ($mapped !== []) {
                $shipping['address'] = $mapped;
            }
        }

        return $shipping;
    }

    /**
     * @return array<string, mixed>
     */
    private function customer(Order $order): array
    {
        if ((int) $order->getPayment()->getAdditionalInformation('checkout_pb_placeholder_customer') === 1) {
            return [];
        }

        $email = trim((string) $order->getCustomerEmail());
        if (PlaceholderCustomer::isPlaceholderEmail($email)) {
            return [];
        }

        $name = trim((string) $order->getCustomerName());
        if ($name === '') {
            $name = trim($order->getCustomerFirstname() . ' ' . $order->getCustomerLastname());
        }
        if ($name === '' || strcasecmp($name, 'Comprador Checkout PB') === 0) {
            // Real email but no name yet — still omit full prefill; hosted form collects it.
            $name = '';
        }

        $customer = [];
        if ($name !== '') {
            $customer['name'] = substr($name, 0, 120);
        }
        $customer['email'] = $email;

        $taxId = preg_replace('/\D+/', '', (string) $order->getCustomerTaxvat()) ?? '';
        if ($taxId === '') {
            $taxId = preg_replace('/\D+/', '', (string) $order->getPayment()->getAdditionalInformation('tax_id')) ?? '';
        }
        if (strlen($taxId) === 11 || strlen($taxId) === 14) {
            $customer['tax_id'] = $taxId;
        }

        $billing = $order->getBillingAddress();
        if ($billing && !$this->isPlaceholderAddress($billing)) {
            $mapped = $this->addressFromMagento($billing);
            if ($mapped !== []) {
                $customer['address'] = $mapped;
            }
        }

        return $customer;
    }

    /**
     * @param \Magento\Sales\Model\Order\Address $address
     */
    private function isPlaceholderAddress($address): bool
    {
        $street = trim(implode(' ', (array) $address->getStreet()));
        if ($street === '' || str_contains($street, 'A confirmar')) {
            return true;
        }
        $phone = preg_replace('/\D+/', '', (string) $address->getTelephone()) ?? '';
        if ($phone === '11999999999') {
            return true;
        }

        return false;
    }

    /**
     * @param \Magento\Sales\Model\Order\Address $address
     * @return array<string, string>
     */
    private function addressFromMagento($address): array
    {
        $parts = $this->streetAddressMapper->mapFromStreetLines((array) $address->getStreet());
        $postal = preg_replace('/\D+/', '', (string) $address->getPostcode()) ?? '';
        $region = strtoupper(substr((string) $address->getRegionCode(), 0, 2));
        if ($parts['street'] === '' || $postal === '' || $region === '') {
            return [];
        }
        $mapped = [
            'street' => substr($parts['street'], 0, 160),
            'number' => substr($parts['number'] !== '' ? $parts['number'] : 'S/N', 0, 20),
            'locality' => substr($parts['locality'], 0, 60),
            'city' => substr((string) $address->getCity(), 0, 90),
            'region_code' => $region,
            'country' => 'BRA',
            'postal_code' => substr($postal, 0, 8),
        ];
        if (!empty($parts['complement'])) {
            $mapped['complement'] = substr((string) $parts['complement'], 0, 40);
        }

        return $mapped;
    }

    /**
     * @param list<string> $methods
     * @return list<array<string, mixed>>
     */
    private function paymentMethodConfigs($storeId, array $methods, float $orderTotalReais): array
    {
        if (!in_array('CREDIT_CARD', $methods, true)) {
            return [];
        }
        $options = [];
        $limit = $this->installments->maxInstallments(
            $this->checkoutConfig->limitInstallments($storeId),
            $this->checkoutConfig->getMaxInstallments($storeId)
        );
        if ($limit !== null) {
            $options[] = ['option' => 'INSTALLMENTS_LIMIT', 'value' => (string) $limit];
        }
        $free = $this->installments->interestFree(
            $this->checkoutConfig->getInstallmentOption($storeId),
            $this->checkoutConfig->getFixedInterestFreeInstallments($storeId),
            $this->checkoutConfig->getMinInstallmentTotal($storeId),
            $orderTotalReais
        );
        if ($free > 1) {
            $options[] = ['option' => 'INTEREST_FREE_INSTALLMENTS', 'value' => (string) $free];
        }
        if ($options === []) {
            return [];
        }

        return [[
            'type' => 'CREDIT_CARD',
            'config_options' => $options,
        ]];
    }

    /**
     * @return array<string, mixed>
     */
    private function branding($storeId): array
    {
        $name = $this->checkoutConfig->getBrandName($storeId);
        if ($name === '') {
            $name = (string) $this->scopeConfig->getValue(
                'general/store_information/name',
                ScopeInterface::SCOPE_STORE,
                $storeId
            );
        }
        if ($name === '') {
            try {
                $name = (string) $this->storeManager->getStore($storeId)->getName();
            } catch (NoSuchEntityException) {
                $name = '';
            }
        }
        $branding = [
            'theme' => $this->checkoutConfig->getTheme($storeId),
        ];
        if ($name !== '') {
            $branding['name'] = substr($name, 0, 80);
        }
        $colors = $this->checkoutConfig->getColors($storeId);
        if ($colors !== []) {
            $branding['colors'] = $colors;
        }
        $logo = $this->checkoutConfig->getLogoUrl($storeId);
        if ($this->isHttpsImage($logo)) {
            $branding['logo_url'] = $logo;
        }

        return $branding;
    }

    private function notificationUrl(Order $order): string
    {
        $hash = $this->config->getOrderHash((string) $order->getIncrementId());
        $base = $this->storeManager->getStore($order->getStoreId())->getBaseUrl();

        return $base . $this->config->getNotificationEndpoint() . '?hash=' . $hash;
    }

    private function returnUrl(Order $order): string
    {
        $hash = $this->config->getOrderHash((string) $order->getIncrementId());

        return $this->storeManager->getStore($order->getStoreId())->getUrl(
            'pb/checkout/complete',
            [
                '_query' => [
                    'order' => (string) $order->getIncrementId(),
                    'hash' => $hash,
                ],
                '_nosid' => true,
            ]
        );
    }

    private function originPostcode($storeId): string
    {
        $configured = $this->checkoutConfig->getOriginPostcode($storeId);
        if (trim($configured) !== '') {
            return $configured;
        }

        return (string) $this->scopeConfig->getValue(
            'general/store_information/postcode',
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    private function loadProduct(int $productId): ?\Magento\Catalog\Api\Data\ProductInterface
    {
        if ($productId < 1) {
            return null;
        }
        try {
            return $this->productRepository->getById($productId);
        } catch (\Exception) {
            return null;
        }
    }

    private function productImageUrl(\Magento\Catalog\Api\Data\ProductInterface $product): ?string
    {
        try {
            $url = (string) $this->imageHelper->init($product, 'product_thumbnail_image')->getUrl();
        } catch (\Exception) {
            return null;
        }
        if (str_starts_with($url, 'http://')) {
            $url = 'https://' . substr($url, 7);
        }

        return $this->isHttpsImage($url) ? $url : null;
    }

    private function isHttpsImage(string $url): bool
    {
        if ($url === '' || !preg_match('#^https://#i', $url)) {
            return false;
        }
        $path = (string) (parse_url($url, PHP_URL_PATH) ?? '');
        if (preg_match('#\.svg$#i', $path)) {
            return false;
        }

        return (bool) preg_match('#\.(png|jpe?g|gif|webp)$#i', $path);
    }
}
