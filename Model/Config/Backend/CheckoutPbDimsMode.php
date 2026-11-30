<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\Config\Backend;

use Magento\Framework\App\Config\Value;
use RicardoMartins\PagBank\Model\CheckoutPb\ProductDimensionAttributes;
use RicardoMartins\PagBank\Model\Config\Source\CheckoutPbDimsMode as DimsModeSource;

/**
 * Creates product dimension attributes only when the merchant consciously selects that mode and saves.
 */
class CheckoutPbDimsMode extends Value
{
    public function __construct(
        \Magento\Framework\Model\Context $context,
        \Magento\Framework\Registry $registry,
        \Magento\Framework\App\Config\ScopeConfigInterface $config,
        \Magento\Framework\App\Cache\TypeListInterface $cacheTypeList,
        private readonly ProductDimensionAttributes $productDimensionAttributes,
        ?\Magento\Framework\Model\ResourceModel\AbstractResource $resource = null,
        ?\Magento\Framework\Data\Collection\AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    public function afterSave()
    {
        if ((string) $this->getValue() === DimsModeSource::MODE_MODULE) {
            $this->productDimensionAttributes->ensureExist();
        }

        return parent::afterSave();
    }
}
