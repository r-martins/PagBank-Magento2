<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model;

use Magento\Framework\Model\AbstractModel;
use RicardoMartins\PagBank\Model\ResourceModel\Box as BoxResource;

class Box extends AbstractModel
{
    public const CACHE_TAG = 'rm_pagbank_box';

    protected function _construct(): void
    {
        $this->_init(BoxResource::class);
    }

    public function getIdentities(): array
    {
        return [self::CACHE_TAG . '_' . $this->getId()];
    }

    /**
     * Recalculate inner dimensions before save (mm).
     */
    public function beforeSave()
    {
        $thickness = max(1, (int) $this->getData('thickness'));
        $outerWidth = (int) $this->getData('outer_width');
        $outerLength = (int) $this->getData('outer_length');
        $outerDepth = (int) $this->getData('outer_depth');
        $this->setData('thickness', $thickness);
        $this->setData('inner_width', max(1, $outerWidth - $thickness));
        $this->setData('inner_length', max(1, $outerLength - $thickness));
        $this->setData('inner_depth', max(1, $outerDepth - $thickness));
        if ($this->getData('is_available') === null) {
            $this->setData('is_available', 1);
        }

        return parent::beforeSave();
    }

    /**
     * @return array<string, int|string>
     */
    public function toCheckoutPayload(): array
    {
        return [
            'reference' => (string) $this->getData('reference'),
            'outerWidth' => (int) $this->getData('outer_width'),
            'outerLength' => (int) $this->getData('outer_length'),
            'outerDepth' => (int) $this->getData('outer_depth'),
            'emptyWeight' => (int) $this->getData('empty_weight'),
            'innerWidth' => (int) $this->getData('inner_width'),
            'innerLength' => (int) $this->getData('inner_length'),
            'innerDepth' => (int) $this->getData('inner_depth'),
            'maxWeight' => (int) $this->getData('max_weight'),
        ];
    }
}
