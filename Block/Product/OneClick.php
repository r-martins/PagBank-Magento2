<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Block\Product;

use Magento\Catalog\Block\Product\View;
use Magento\Framework\Data\Form\FormKey;
use RicardoMartins\PagBank\Gateway\Config\ConfigCheckoutPb;
use RicardoMartins\PagBank\Model\Partner\Capabilities;

class OneClick extends View
{
    public function __construct(
        \Magento\Catalog\Block\Product\Context $context,
        \Magento\Framework\Url\EncoderInterface $urlEncoder,
        \Magento\Framework\Json\EncoderInterface $jsonEncoder,
        \Magento\Framework\Stdlib\StringUtils $string,
        \Magento\Catalog\Helper\Product $productHelper,
        \Magento\Catalog\Model\ProductTypes\ConfigInterface $productTypeConfig,
        \Magento\Framework\Locale\FormatInterface $localeFormat,
        \Magento\Customer\Model\Session $customerSession,
        \Magento\Catalog\Api\ProductRepositoryInterface $productRepository,
        \Magento\Framework\Pricing\PriceCurrencyInterface $priceCurrency,
        private readonly ConfigCheckoutPb $checkoutConfig,
        private readonly Capabilities $capabilities,
        private readonly FormKey $formKey,
        array $data = []
    ) {
        parent::__construct(
            $context,
            $urlEncoder,
            $jsonEncoder,
            $string,
            $productHelper,
            $productTypeConfig,
            $localeFormat,
            $customerSession,
            $productRepository,
            $priceCurrency,
            $data
        );
    }

    public function getFormKey(): string
    {
        return $this->formKey->getFormKey();
    }

    public function canShow(): bool
    {
        $product = $this->getProduct();
        if (!$product || !$product->isSaleable()) {
            return false;
        }
        $storeId = $product->getStoreId();
        if (!$this->capabilities->forStore($storeId)->hasCheckoutPb()) {
            return false;
        }
        if (!$this->checkoutConfig->isEnabled($storeId) || !$this->checkoutConfig->isOneClickEnabled($storeId)) {
            return false;
        }

        return true;
    }

    public function getButtonLabel(): string
    {
        return $this->checkoutConfig->getOneClickLabel($this->getProduct()->getStoreId());
    }

    public function getActionUrl(): string
    {
        return $this->getUrl('pb/checkout/oneclick');
    }
}
