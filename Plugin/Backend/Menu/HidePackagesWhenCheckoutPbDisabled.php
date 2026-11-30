<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Plugin\Backend\Menu;

use Magento\Backend\Model\Menu;
use Magento\Backend\Model\Menu\Config;
use RicardoMartins\PagBank\Gateway\Config\ConfigCheckoutPb;
use RicardoMartins\PagBank\Model\Partner\Capabilities;

/**
 * Packages (Catalog > Embalagens) are only used by Checkout PB CALCULATE shipping.
 */
class HidePackagesWhenCheckoutPbDisabled
{
    private const MENU_ID = 'RicardoMartins_PagBank::box';

    public function __construct(
        private readonly ConfigCheckoutPb $checkoutPbConfig,
        private readonly Capabilities $capabilities,
    ) {
    }

    public function afterGetMenu(Config $subject, Menu $result): Menu
    {
        if ($this->checkoutPbConfig->isEnabled() && $this->capabilities->hasCheckoutPb()) {
            return $result;
        }
        if ($result->get(self::MENU_ID)) {
            $result->remove(self::MENU_ID);
        }

        return $result;
    }
}
