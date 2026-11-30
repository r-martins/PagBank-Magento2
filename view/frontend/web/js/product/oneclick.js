define([
    'jquery'
], function ($) {
    'use strict';

    /**
     * One-click Checkout PB from the product page.
     * Must not use Magento's `.tocart` class or a nested form inside #product_addtocart_form —
     * both cause catalogAddToCart to hijack the click and rewrite the label.
     */
    return function (config, element) {
        var $button = $(element),
            actionUrl = config.actionUrl,
            formKey = config.formKey,
            productId = config.productId;

        $button.on('click', function (event) {
            var $productForm = $button.closest('form#product_addtocart_form'),
                $form,
                qty;

            event.preventDefault();
            event.stopPropagation();

            if ($button.prop('disabled')) {
                return;
            }

            if (!$productForm.length) {
                $productForm = $('#product_addtocart_form');
            }

            qty = $productForm.find('input[name="qty"]').val() || $('#qty').val() || 1;

            $form = $('<form>', {
                action: actionUrl,
                method: 'post',
                style: 'display:none'
            });

            $form.append($('<input>', {type: 'hidden', name: 'form_key', value: formKey}));
            $form.append($('<input>', {type: 'hidden', name: 'product', value: productId}));
            $form.append($('<input>', {type: 'hidden', name: 'qty', value: qty}));

            if ($productForm.length) {
                $productForm.serializeArray().forEach(function (field) {
                    if (field.name === 'form_key'
                        || field.name === 'product'
                        || field.name === 'qty'
                        || field.name === 'uenc'
                    ) {
                        return;
                    }
                    // Configurable / custom options / bundle for the buy request.
                    if (field.name.indexOf('super_attribute') === 0
                        || field.name.indexOf('options') === 0
                        || field.name.indexOf('bundle_option') === 0
                    ) {
                        $form.append($('<input>', {
                            type: 'hidden',
                            name: field.name,
                            value: field.value
                        }));
                    }
                });
            }

            $button.prop('disabled', true);
            $('body').append($form);
            $form.trigger('submit');
        });
    };
});
