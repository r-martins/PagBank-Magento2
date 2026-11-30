<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Gateway\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Payment\Gateway\Config\Config as BaseConfig;
use Magento\Payment\Gateway\ConfigInterface;

class ConfigCheckoutPb extends BaseConfig implements ConfigInterface
{
    public const METHOD_CODE = 'ricardomartins_pagbank_checkout_pb';

    public const MODE_DISABLED = 'disabled';

    public const MODE_DEFAULT = 'default';

    public const MODE_PAYMENT_METHOD = 'payment_method';

    public const FLOW_PAYMENT_METHOD = 'payment_method';

    public const FLOW_DEFAULT = 'default';

    public const FLOW_ONE_CLICK = 'one_click';

    public function __construct(
        ScopeConfigInterface $scopeConfig,
        string $methodCode = self::METHOD_CODE,
        string $pathPattern = BaseConfig::DEFAULT_PATH_PATTERN
    ) {
        parent::__construct($scopeConfig, $methodCode, $pathPattern);
    }

    public function getMode($storeId = null): string
    {
        $mode = (string) $this->getValue('checkout_pb_mode', $storeId);
        if (!in_array($mode, [self::MODE_DISABLED, self::MODE_DEFAULT, self::MODE_PAYMENT_METHOD], true)) {
            return self::MODE_DISABLED;
        }

        return $mode;
    }

    public function isDefaultMode($storeId = null): bool
    {
        return $this->getMode($storeId) === self::MODE_DEFAULT;
    }

    public function isEnabled($storeId = null): bool
    {
        return $this->getMode($storeId) !== self::MODE_DISABLED;
    }

    public function getTitle($storeId = null): string
    {
        $title = trim((string) $this->getValue('title', $storeId));

        return $title !== '' ? $title : (string) __('External checkout');
    }

    public function getShippingMode($storeId = null): string
    {
        $mode = (string) $this->getValue('checkout_pb_shipping_mode', $storeId);

        return in_array($mode, ['free', 'fixed', 'calculate'], true) ? $mode : 'free';
    }

    public function getFixedShippingAmount($storeId = null): float
    {
        $raw = str_replace(',', '.', trim((string) $this->getValue('checkout_pb_shipping_fixed_amount', $storeId)));
        if ($raw === '' || !is_numeric($raw)) {
            return 0.0;
        }

        return max(0.0, (float) $raw);
    }

    public function getExpiryMinutes($storeId = null): int
    {
        $minutes = (int) $this->getValue('checkout_pb_expiry_minutes', $storeId);

        return max(5, $minutes > 0 ? $minutes : 120);
    }

    public function getDiscountConfig($storeId = null): string
    {
        return trim((string) $this->getValue('checkout_pb_discount', $storeId));
    }

    public function discountExcludesShipping($storeId = null): bool
    {
        return (string) $this->getValue('checkout_pb_discount_excludes_shipping', $storeId) === '1';
    }

    /**
     * @return list<string>
     */
    public function getPaymentMethods($storeId = null): array
    {
        $raw = $this->getValue('checkout_pb_payment_methods', $storeId);
        if (is_array($raw)) {
            $parts = $raw;
        } else {
            $parts = explode(',', (string) $raw);
        }
        $allowed = ['CREDIT_CARD', 'PIX', 'BOLETO'];
        $methods = [];
        foreach ($parts as $part) {
            $code = strtoupper(trim((string) $part));
            if (in_array($code, $allowed, true) && !in_array($code, $methods, true)) {
                $methods[] = $code;
            }
        }

        return $methods !== [] ? $methods : ['CREDIT_CARD', 'PIX'];
    }

    public function getInstallmentOption($storeId = null): string
    {
        $option = (string) $this->getValue('checkout_pb_installment_options', $storeId);

        return in_array($option, ['buyer', 'fixed', 'min_total'], true) ? $option : 'buyer';
    }

    public function getFixedInterestFreeInstallments($storeId = null): int
    {
        return max(0, min(12, (int) $this->getValue('checkout_pb_installment_options_fixed', $storeId)));
    }

    public function getMinInstallmentTotal($storeId = null): int
    {
        return max(5, (int) $this->getValue('checkout_pb_installments_options_min_total', $storeId) ?: 50);
    }

    public function limitInstallments($storeId = null): bool
    {
        return (string) $this->getValue('checkout_pb_installments_options_limit_installments', $storeId) === 'yes';
    }

    public function getMaxInstallments($storeId = null): int
    {
        return max(1, min(12, (int) $this->getValue('checkout_pb_installments_options_max_installments', $storeId) ?: 12));
    }

    public function sendNewOrderEmail($storeId = null): bool
    {
        $value = $this->getValue('checkout_pb_send_new_order_email', $storeId);

        return $value === null || $value === '' || (string) $value === '1';
    }

    public function showAbandonedOrders($storeId = null): bool
    {
        return (string) $this->getValue('checkout_pb_show_abandoned_orders', $storeId) === '1';
    }

    public function getBrandName($storeId = null): string
    {
        return trim((string) $this->getValue('checkout_pb_brand_name', $storeId));
    }

    public function getTheme($storeId = null): string
    {
        $theme = (string) $this->getValue('checkout_pb_theme', $storeId);

        return in_array($theme, ['painel', 'coluna', 'central'], true) ? $theme : 'painel';
    }

    public function getLogoUrl($storeId = null): string
    {
        return trim((string) $this->getValue('checkout_pb_logo_url', $storeId));
    }

    public function getSummaryBackground($storeId = null): string
    {
        return trim((string) $this->getValue('checkout_pb_summary_bg_image', $storeId));
    }

    public function getGa4($storeId = null): string
    {
        return trim((string) $this->getValue('checkout_pb_ga4', $storeId));
    }

    /**
     * @return list<string>
     */
    public function getColors($storeId = null): array
    {
        $keys = [
            'checkout_pb_color_button',
            'checkout_pb_color_summary',
            'checkout_pb_color_background',
            'checkout_pb_color_text',
        ];
        $colors = [];
        foreach ($keys as $key) {
            $hex = self::normalizeHex((string) $this->getValue($key, $storeId));
            if ($hex !== '') {
                $colors[] = $hex;
            }
        }

        return $colors;
    }

    public function getOriginPostcode($storeId = null): string
    {
        return (string) $this->getValue('checkout_pb_origin_postcode', $storeId);
    }

    public function getProductDimsMode($storeId = null): string
    {
        $mode = (string) $this->getValue('checkout_pb_product_dims_mode', $storeId);

        return $mode === 'map' ? 'map' : 'module';
    }

    public function getMappedLengthAttribute($storeId = null): string
    {
        return (string) $this->getValue('checkout_pb_attr_length', $storeId);
    }

    public function getMappedWidthAttribute($storeId = null): string
    {
        return (string) $this->getValue('checkout_pb_attr_width', $storeId);
    }

    public function getMappedHeightAttribute($storeId = null): string
    {
        return (string) $this->getValue('checkout_pb_attr_height', $storeId);
    }

    public function getMappedWeightAttribute($storeId = null): string
    {
        $code = trim((string) $this->getValue('checkout_pb_attr_weight', $storeId));

        return $code !== '' ? $code : 'weight';
    }

    public function isOneClickEnabled($storeId = null): bool
    {
        return (string) $this->getValue('checkout_pb_one_click_enabled', $storeId) === '1';
    }

    public function getOneClickLabel($storeId = null): string
    {
        $label = trim((string) $this->getValue('checkout_pb_one_click_label', $storeId));

        return $label !== '' ? $label : (string) __('One-click buy');
    }

    public static function normalizeHex(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if ($value[0] !== '#') {
            $value = '#' . $value;
        }
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
            return '';
        }

        return strtolower($value);
    }
}
