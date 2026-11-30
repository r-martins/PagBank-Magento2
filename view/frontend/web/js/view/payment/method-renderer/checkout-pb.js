define([
    'Magento_Checkout/js/view/payment/default',
    'Magento_Checkout/js/model/full-screen-loader',
    'mage/url',
    'mage/translate'
], function (Component, fullScreenLoader, url, $t) {
    'use strict';

    return Component.extend({
        defaults: {
            code: 'ricardomartins_pagbank_checkout_pb',
            template: 'RicardoMartins_PagBank/payment/checkout-pb',
            redirectAfterPlaceOrder: false
        },

        /**
         * @returns {String}
         */
        getCode: function () {
            return this.code;
        },

        /**
         * @returns {Boolean}
         */
        isActive: function () {
            return this.getCode() === this.isChecked();
        },

        /**
         * @returns {Object}
         */
        getData: function () {
            return {
                method: this.getCode(),
                additional_data: {
                    checkout_pb_flow: 'payment_method'
                }
            };
        },

        /**
         * Instructions under the payment title.
         * @returns {String}
         */
        getInstructions: function () {
            var payment = window.checkoutConfig.payment || {};
            var cfg = payment[this.getCode()] || {};

            return cfg.instructions || $t(
                'You will be redirected to the PB Integrações hosted checkout to finish payment.'
            );
        },

        /**
         * After Magento places the order, send the shopper to the hosted pay URL.
         */
        afterPlaceOrder: function () {
            fullScreenLoader.startLoader();
            window.location.replace(url.build('pb/checkout/redirect'));
        }
    });
});
