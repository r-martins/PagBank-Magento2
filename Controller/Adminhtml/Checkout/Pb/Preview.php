<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Controller\Adminhtml\Checkout\Pb;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\Controller\Result\JsonFactory;
use RicardoMartins\PagBank\Model\CheckoutPb\PreviewUrl;
use RicardoMartins\PagBank\Model\Partner\Capabilities;

class Preview extends Action
{
    public const ADMIN_RESOURCE = 'Magento_Config::config';

    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly PreviewUrl $previewUrl,
        private readonly Capabilities $capabilities,
        private readonly CollectionFactory $productCollectionFactory
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $result = $this->jsonFactory->create();
        if (!$this->capabilities->hasCheckoutPb()) {
            return $result->setHttpResponseCode(400)->setData([
                'message' => (string) __('Checkout PB is available only with a Vindi Connect Key (CONVD…).'),
            ]);
        }

        $settings = $this->getRequest()->getParam('settings');
        if (!is_array($settings)) {
            $settings = [];
        }

        try {
            $url = $this->previewUrl->build($settings, $this->previewItem());

            return $result->setData(['url' => $url]);
        } catch (\Throwable $e) {
            return $result->setHttpResponseCode(400)->setData(['message' => $e->getMessage()]);
        }
    }

    /**
     * @return array{name: string, quantity: int, unit_amount: int}
     */
    private function previewItem(): array
    {
        $collection = $this->productCollectionFactory->create();
        $collection->addAttributeToSelect(['name', 'price'])
            ->addAttributeToFilter('status', 1)
            ->setOrder('entity_id', 'DESC')
            ->setPageSize(1);
        $product = $collection->getFirstItem();
        $price = (float) $product->getPrice();
        if (!$product->getId() || $price <= 0) {
            return [
                'name' => 'Produto de exemplo',
                'quantity' => 1,
                'unit_amount' => 7900,
            ];
        }

        return [
            'name' => mb_substr((string) $product->getName(), 0, 80) ?: 'Produto',
            'quantity' => 1,
            'unit_amount' => max(100, (int) round($price * 100)),
        ];
    }
}
