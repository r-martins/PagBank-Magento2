<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Controller\Adminhtml\Box;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Exception\LocalizedException;
use RicardoMartins\PagBank\Model\BoxFactory;
use RicardoMartins\PagBank\Model\ResourceModel\Box as BoxResource;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'RicardoMartins_PagBank::box';

    public function __construct(
        Context $context,
        private readonly BoxFactory $boxFactory,
        private readonly BoxResource $boxResource,
        private readonly DataPersistorInterface $dataPersistor
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $redirect = $this->resultRedirectFactory->create();
        $data = $this->getRequest()->getPostValue('data');
        if (!is_array($data) || $data === []) {
            $data = $this->getRequest()->getPostValue();
        }
        if (!is_array($data) || $data === []) {
            return $redirect->setPath('*/*/');
        }

        $id = (int) ($data['box_id'] ?? 0);
        $box = $this->boxFactory->create();
        if ($id > 0) {
            $this->boxResource->load($box, $id);
            if (!$box->getId()) {
                $this->messageManager->addErrorMessage(__('This package no longer exists.'));

                return $redirect->setPath('*/*/');
            }
        }

        try {
            $box->addData($this->normalize($data));
            $this->validate($box);
            $this->boxResource->save($box);
            $this->messageManager->addSuccessMessage(__('You saved the package.'));
            $this->dataPersistor->clear('ricardomartins_pagbank_box');
            if ($this->getRequest()->getParam('back') === 'continue') {
                return $redirect->setPath('*/*/edit', ['box_id' => (int) $box->getId()]);
            }

            return $redirect->setPath('*/*/');
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Exception $e) {
            $this->messageManager->addExceptionMessage($e, __('Something went wrong while saving the package.'));
        }
        $this->dataPersistor->set('ricardomartins_pagbank_box', $data);

        return $redirect->setPath('*/*/edit', ['box_id' => $id ?: null]);
    }

    /**
     * Admin form uses cm for dimensions; DB stores mm.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     * @throws LocalizedException
     */
    private function normalize(array $data): array
    {
        if (isset($data['is_available'])) {
            $data['is_available'] = (int) $data['is_available'];
        }
        foreach (['outer_width', 'outer_length', 'outer_depth', 'thickness'] as $field) {
            if (!isset($data[$field]) || $data[$field] === '') {
                continue;
            }
            $cm = $this->parseDecimal((string) $data[$field]);
            $data[$field] = (int) round($cm * 10);
        }
        foreach (['max_weight', 'empty_weight'] as $field) {
            if (!isset($data[$field]) || $data[$field] === '') {
                continue;
            }
            $raw = trim((string) $data[$field]);
            if (!preg_match('/^\d+$/', $raw)) {
                throw new LocalizedException(__('Please enter a valid whole number.'));
            }
            $data[$field] = (int) $raw;
        }
        if (isset($data['cost']) && $data['cost'] !== '') {
            $data['cost'] = $this->parseDecimal((string) $data['cost']);
        }
        if (isset($data['reference'])) {
            $data['reference'] = substr(trim((string) $data['reference']), 0, 30);
        }
        if (empty($data['box_id'])) {
            unset($data['box_id']);
        }

        return $data;
    }

    private function validate(\RicardoMartins\PagBank\Model\Box $box): void
    {
        $limits = [
            'outer_length' => [150, 1000, __('Length must be between %1 cm and %2 cm.', 15, 100)],
            'outer_width' => [100, 1000, __('Width must be between %1 cm and %2 cm.', 10, 100)],
            'outer_depth' => [10, 1000, __('Height must be between %1 cm and %2 cm.', 1, 100)],
            'max_weight' => [300, 10000, __('Max weight must be between %1 g and %2 kg.', 300, 10)],
        ];
        foreach ($limits as $field => [$min, $max, $message]) {
            $value = (int) $box->getData($field);
            if ($value < $min || $value > $max) {
                throw new LocalizedException($message);
            }
        }
        if ((int) $box->getData('empty_weight') >= (int) $box->getData('max_weight')) {
            throw new LocalizedException(__('Empty weight must be less than max weight.'));
        }
        if (trim((string) $box->getData('reference')) === '') {
            throw new LocalizedException(__('Reference is required.'));
        }
    }

    /**
     * @throws LocalizedException
     */
    private function parseDecimal(string $raw): float
    {
        $normalized = trim(str_replace(',', '.', $raw));
        // Reject PHP's silent (float)"10cm" === 10.0
        if ($normalized === '' || !preg_match('/^-?\d+(\.\d+)?$/', $normalized)) {
            throw new LocalizedException(__('Please enter a valid number.'));
        }

        return (float) $normalized;
    }
}
