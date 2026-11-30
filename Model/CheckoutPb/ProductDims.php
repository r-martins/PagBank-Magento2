<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\CheckoutPb;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use RicardoMartins\PagBank\Gateway\Config\ConfigCheckoutPb;
use RicardoMartins\PagBank\Model\Config\Source\CheckoutPbDimsMode;

/**
 * Resolves product packaging dimensions (mm) and weight (g) for Checkout PB items.
 */
class ProductDims
{
    public const ATTR_LENGTH = 'rm_pagbank_length';

    public const ATTR_WIDTH = 'rm_pagbank_width';

    public const ATTR_HEIGHT = 'rm_pagbank_height';

    public function __construct(
        private readonly ConfigCheckoutPb $checkoutConfig,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * @return array{width:int,length:int,depth:int,weight:int}|null
     */
    public function forProduct(ProductInterface $product, $storeId = null): ?array
    {
        $length = $this->mm($this->attributeValue($product, $this->lengthCode($storeId)));
        $width = $this->mm($this->attributeValue($product, $this->widthCode($storeId)));
        $height = $this->mm($this->attributeValue($product, $this->heightCode($storeId)));
        $weight = (float) $this->attributeValue($product, $this->weightCode($storeId));
        if ($length < 1 || $width < 1 || $height < 1 || $weight <= 0) {
            return null;
        }

        $unit = (string) $this->scopeConfig->getValue('general/locale/weight_unit');
        $grams = $unit === 'lbs' ? (int) round($weight * 453.592) : (int) round($weight * 1000);

        return [
            'width' => $width,
            'length' => $length,
            'depth' => $height,
            'weight' => max(1, $grams),
        ];
    }

    public function lengthCode($storeId = null): string
    {
        if ($this->checkoutConfig->getProductDimsMode($storeId) === CheckoutPbDimsMode::MODE_MAP) {
            $code = trim($this->checkoutConfig->getMappedLengthAttribute($storeId));

            return $code !== '' ? $code : self::ATTR_LENGTH;
        }

        return self::ATTR_LENGTH;
    }

    public function widthCode($storeId = null): string
    {
        if ($this->checkoutConfig->getProductDimsMode($storeId) === CheckoutPbDimsMode::MODE_MAP) {
            $code = trim($this->checkoutConfig->getMappedWidthAttribute($storeId));

            return $code !== '' ? $code : self::ATTR_WIDTH;
        }

        return self::ATTR_WIDTH;
    }

    public function heightCode($storeId = null): string
    {
        if ($this->checkoutConfig->getProductDimsMode($storeId) === CheckoutPbDimsMode::MODE_MAP) {
            $code = trim($this->checkoutConfig->getMappedHeightAttribute($storeId));

            return $code !== '' ? $code : self::ATTR_HEIGHT;
        }

        return self::ATTR_HEIGHT;
    }

    /**
     * Weight is never created by this module: the mapped attribute (default Magento "weight")
     * applies in both dims modes.
     */
    public function weightCode($storeId = null): string
    {
        $code = trim($this->checkoutConfig->getMappedWeightAttribute($storeId));

        return $code !== '' ? $code : 'weight';
    }

    private function attributeValue(ProductInterface $product, string $code): float
    {
        if ($code === '') {
            return 0.0;
        }
        $raw = $product->getData($code);
        if ($raw === null || $raw === '') {
            return 0.0;
        }

        return (float) str_replace(',', '.', (string) $raw);
    }

    /**
     * Values &lt; 100 are treated as centimetres; otherwise millimetres.
     */
    private function mm(float $value): int
    {
        if ($value <= 0) {
            return 0;
        }
        if ($value < 100) {
            return (int) round($value * 10);
        }

        return (int) round($value);
    }
}
