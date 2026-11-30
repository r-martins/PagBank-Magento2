<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Gateway\Http\TransferFactory;

use Laminas\Http\Request;
use Magento\Payment\Gateway\Http\TransferBuilder;
use Magento\Payment\Gateway\Http\TransferFactoryInterface;
use RicardoMartins\PagBank\Gateway\Config\Config;
use RicardoMartins\PagBank\Gateway\Converter\Converter;

class PostCheckoutTransferFactory implements TransferFactoryInterface
{
    public function __construct(
        private readonly TransferBuilder $transferBuilder,
        private readonly Converter $converter,
        private readonly Config $config
    ) {
    }

    /**
     * @param array<string, mixed> $request
     */
    public function create(array $request)
    {
        $storeId = $request['store_id'] ?? null;
        unset($request['store_id']);

        return $this->transferBuilder
            ->setHeaders($this->config->getHeaders($storeId))
            ->setUri($this->config->getApiV1BaseUrl() . 'checkouts')
            ->setMethod(Request::METHOD_POST)
            ->setBody($this->converter->convert($request))
            ->build();
    }
}
