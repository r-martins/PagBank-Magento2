<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Block\Adminhtml\System;

use Magento\Config\Model\Config\CommentInterface;
use Magento\Framework\View\Element\AbstractBlock;
use RicardoMartins\PagBank\Gateway\Config\Config;

class CheckoutPbModeComment extends AbstractBlock implements CommentInterface
{
    public function __construct(
        \Magento\Framework\View\Element\Context $context,
        private readonly Config $config,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getCommentText($elementValue): string
    {
        $text = (string) __(
            'Disabled: Checkout PB is not used. Default checkout: placing the order sends the shopper to finish payment on Checkout PB (configure shipping below). Payment method: shown in the Magento checkout, which already calculated shipping.'
        );
        if (!$this->config->isVindi()) {
            $text .= '<br/><strong>' . (string) __(
                'Available only with a Vindi Connect Key (CONVD…). With a PagBank key this method stays hidden.'
            ) . '</strong>';
        }

        return $text;
    }
}
