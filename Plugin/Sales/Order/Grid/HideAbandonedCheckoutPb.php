<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Plugin\Sales\Order\Grid;

use Magento\Sales\Model\ResourceModel\Order\Grid\Collection;
use RicardoMartins\PagBank\Gateway\Config\ConfigCheckoutPb;
use RicardoMartins\PagBank\Model\CheckoutPb\PlaceholderCustomer;

/**
 * Hides canceled Checkout PB orders that still have a placeholder customer email.
 */
class HideAbandonedCheckoutPb
{
    public function __construct(
        private readonly ConfigCheckoutPb $config
    ) {
    }

    public function beforeLoad(Collection $subject, bool $printQuery = false, bool $logQuery = false): array
    {
        if ($this->config->showAbandonedOrders()) {
            return [$printQuery, $logQuery];
        }

        if ($subject->hasFlag('rm_pagbank_hide_abandoned_checkout_pb')) {
            return [$printQuery, $logQuery];
        }
        $subject->setFlag('rm_pagbank_hide_abandoned_checkout_pb', true);

        $connection = $subject->getConnection();
        $domain = PlaceholderCustomer::EMAIL_DOMAIN;
        $subject->getSelect()->where(
            $connection->quoteInto(
                '(main_table.payment_method IS NULL OR main_table.payment_method != ?)',
                ConfigCheckoutPb::METHOD_CODE
            )
            . ' OR ' . $connection->quoteInto('main_table.status != ?', 'canceled')
            . ' OR ('
            . $connection->quoteInto('main_table.customer_email NOT LIKE ?', '%@' . $domain)
            . ' AND '
            . $connection->quoteInto('main_table.customer_email NOT LIKE ?', '%@example.com')
            . ')'
        );

        return [$printQuery, $logQuery];
    }
}
