<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\Box;

use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Ui\DataProvider\AbstractDataProvider;
use RicardoMartins\PagBank\Model\ResourceModel\Box\CollectionFactory;

class DataProvider extends AbstractDataProvider
{
    /** @var array<int|string, array<string, mixed>> */
    private array $loadedData = [];

    public function __construct(
        $name,
        $primaryFieldName,
        $requestFieldName,
        CollectionFactory $collectionFactory,
        private readonly DataPersistorInterface $dataPersistor,
        array $meta = [],
        array $data = []
    ) {
        $this->collection = $collectionFactory->create();
        parent::__construct($name, $primaryFieldName, $requestFieldName, $meta, $data);
    }

    public function getData(): array
    {
        if ($this->loadedData !== []) {
            return $this->loadedData;
        }

        foreach ($this->collection->getItems() as $box) {
            $row = $box->getData();
            // Form edits dimensions in cm.
            foreach (['outer_width', 'outer_length', 'outer_depth', 'thickness'] as $field) {
                if (isset($row[$field])) {
                    $row[$field] = round(((int) $row[$field]) / 10, 1);
                }
            }
            $this->loadedData[(int) $box->getId()] = $row;
        }

        $persisted = $this->dataPersistor->get('ricardomartins_pagbank_box');
        if (is_array($persisted) && $persisted !== []) {
            // Form::getDataSourceData() looks up by request box_id (null on "new").
            // Key must be null/"" — not integer 0 — or the form reloads empty.
            $id = isset($persisted['box_id']) && $persisted['box_id'] !== '' && (int) $persisted['box_id'] > 0
                ? (int) $persisted['box_id']
                : null;
            $this->loadedData[$id] = $persisted;
            $this->dataPersistor->clear('ricardomartins_pagbank_box');
        }

        return $this->loadedData;
    }
}
