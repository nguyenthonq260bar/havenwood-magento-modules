/**
 * Renderer cho payOS: radio + nút Place Order.
 * Sau khi đặt hàng, SuccessPlugin sẽ chuyển sang trang tạo payment link.
 */
define([
    'Magento_Checkout/js/view/payment/default'
], function (Component) {
    'use strict';

    return Component.extend({
        defaults: {
            template: 'Company_PayOS/payment/payos'
        }
    });
});
