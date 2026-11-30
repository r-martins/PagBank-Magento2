<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class Box extends AbstractDb
{
    protected function _construct(): void
    {
        $this->_init('ricardomartins_pagbank_box', 'box_id');
    }
}
