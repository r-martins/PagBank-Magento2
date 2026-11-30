<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\CheckoutPb;

use RicardoMartins\PagBank\Model\Box;
use RicardoMartins\PagBank\Model\ResourceModel\Box\CollectionFactory;

/**
 * Available packaging boxes for Checkout PB CALCULATE shipping.
 */
class Boxes
{
    public function __construct(
        private readonly CollectionFactory $collectionFactory
    ) {
    }

    /**
     * @return list<array<string, int|string>>
     */
    public function toPayload(): array
    {
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('is_available', 1);
        $collection->setOrder('reference', 'ASC');

        $rows = [];
        /** @var Box $box */
        foreach ($collection as $box) {
            $rows[] = $box->toCheckoutPayload();
        }

        return $rows;
    }

    public function hasAvailable(): bool
    {
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('is_available', 1);
        $collection->setPageSize(1);

        return (int) $collection->getSize() > 0;
    }
}
