<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Block\Adminhtml\System;

use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

class CheckoutPbPreview extends Field
{
    protected function _getElementHtml(AbstractElement $element): string
    {
        $url = $this->getUrl('ricardomartins_pagbank/checkout_pb/preview');
        $label = $this->escapeHtml((string) __('Preview'));
        $error = $this->escapeJsQuote((string) __('Could not generate the preview.'), '"');

        return <<<HTML
<button type="button" class="action-default scalable" id="checkout_pb_preview_button">
    <span>{$label}</span>
</button>
<script>
require(['jquery'], function ($) {
    $('#checkout_pb_preview_button').on('click', function () {
        var settings = {};
        var prefix = 'payment_ricardomartins_pagbank_checkout_pb_';
        $('[id^="' + prefix + '"]').each(function () {
            var id = this.id.substring(prefix.length);
            if (!id || id === 'checkout_pb_preview') {
                return;
            }
            var \$el = $(this);
            if (\$el.is('select[multiple]')) {
                settings[id] = (\$el.val() || []).join(',');
            } else if (\$el.is(':checkbox')) {
                settings[id] = \$el.is(':checked') ? '1' : '0';
            } else {
                settings[id] = \$el.val();
            }
        });
        $.ajax({
            url: '{$url}',
            type: 'POST',
            dataType: 'json',
            data: {form_key: window.FORM_KEY, settings: settings}
        }).done(function (response) {
            if (response && response.url) {
                window.open(response.url, '_blank', 'noopener');
                return;
            }
            window.alert((response && response.message) ? response.message : "{$error}");
        }).fail(function (xhr) {
            var message = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : "{$error}";
            window.alert(message);
        });
    });
});
</script>
HTML;
    }
}
