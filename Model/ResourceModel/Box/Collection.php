<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\ResourceModel\Box;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use RicardoMartins\PagBank\Model\Box;
use RicardoMartins\PagBank\Model\ResourceModel\Box as BoxResource;

class Collection extends AbstractCollection
{
    protected $_idFieldName = 'box_id';

    protected function _construct(): void
    {
        $this->_init(Box::class, BoxResource::class);
    }
}
