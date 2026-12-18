/**
 * Đăng ký renderer (UI component) cho phương thức payOS.
 * Magento chỉ vẽ các payment method có entry trong renderer-list.
 */
define([
    'uiComponent',
    'Magento_Checkout/js/model/payment/renderer-list'
], function (Component, rendererList) {
    'use strict';

    rendererList.push(
        {
            type: 'payos',
            component: 'Company_PayOS/js/view/payment/method-renderer/payos'
        }
    );

    return Component.extend({});
});
