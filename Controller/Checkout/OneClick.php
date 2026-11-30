<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Controller\Checkout;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use RicardoMartins\PagBank\Gateway\Config\ConfigCheckoutPb;
use RicardoMartins\PagBank\Model\CheckoutPb\PayUrl;
use RicardoMartins\PagBank\Model\CheckoutPb\QuotePlacer;
use RicardoMartins\PagBank\Model\Partner\Capabilities;

class OneClick implements HttpPostActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly ConfigCheckoutPb $config,
        private readonly Capabilities $capabilities,
        private readonly QuotePlacer $quotePlacer,
        private readonly PayUrl $payUrl,
        private readonly RedirectFactory $redirectFactory,
        private readonly ManagerInterface $messageManager
    ) {
    }

    public function execute()
    {
        $redirect = $this->redirectFactory->create();
        $productId = (int) $this->request->getParam('product');
        $storeId = null;
        if (!$this->capabilities->hasCheckoutPb($storeId)
            || !$this->config->isEnabled($storeId)
            || !$this->config->isOneClickEnabled($storeId)
        ) {
            $this->messageManager->addErrorMessage(__('One-click buy is not enabled.'));

            return $redirect->setPath('catalog/product/view', ['id' => $productId]);
        }

        $buyRequest = [
            'qty' => max(1, (float) $this->request->getParam('qty', 1)),
        ];
        $super = $this->request->getParam('super_attribute');
        if (is_array($super)) {
            $buyRequest['super_attribute'] = $super;
        }
        $options = $this->request->getParam('options');
        if (is_array($options)) {
            $buyRequest['options'] = $options;
        }
        $bundle = $this->request->getParam('bundle_option');
        if (is_array($bundle)) {
            $buyRequest['bundle_option'] = $bundle;
            $bundleQty = $this->request->getParam('bundle_option_qty');
            if (is_array($bundleQty)) {
                $buyRequest['bundle_option_qty'] = $bundleQty;
            }
        }

        try {
            $order = $this->quotePlacer->placeFromProduct($productId, $buyRequest);
            $url = (string) $order->getPayment()->getAdditionalInformation('checkout_pb_pay_url');
            if (!$this->payUrl->isAllowed($url)) {
                throw new LocalizedException(__('Checkout PB did not return a payment URL.'));
            }

            return $redirect->setUrl($url);
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage(
                __('Could not start Checkout PB. %1', $e->getMessage())
            );

            return $redirect->setRefererOrBaseUrl();
        }
    }
}
