<?php
/**
 * Options cho cột "Last Result" (kết quả đối soát gần nhất do webhook ghi lại).
 */
declare(strict_types=1);

namespace Company\PayOS\Model\Source;

use Company\PayOS\Model\Checkout\PaymentLinkManager;
use Company\PayOS\Model\Webhook\WebhookResult;
use Magento\Framework\Data\OptionSourceInterface;

class LastResult implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        $labels = [
            WebhookResult::PAID => __('Paid'),
            WebhookResult::DUPLICATE => __('Duplicate (already processed)'),
            WebhookResult::ORDER_ALREADY_INVOICED => __('Order already invoiced'),
            WebhookResult::NEEDS_REVIEW => __('Needs review'),
            WebhookResult::INVOICE_CONFLICT => __('Invoice conflict'),
            WebhookResult::ORDER_AMOUNT_MISMATCH => __('Order amount mismatch'),
            WebhookResult::TRANSACTION_AMOUNT_MISMATCH => __('Transaction amount mismatch'),
            WebhookResult::CURRENCY_MISMATCH => __('Currency mismatch'),
            WebhookResult::PAYMENT_LINK_MISMATCH => __('Payment link mismatch'),
            WebhookResult::TRANSACTION_NOT_FOUND => __('Transaction not found'),
            WebhookResult::TRANSACTION_STATE_NOT_ALLOWED => __('Transaction state not allowed'),
            WebhookResult::ORDER_NOT_FOUND => __('Order not found'),
            WebhookResult::ORDER_ID_MISSING => __('Order id missing'),
            WebhookResult::ORDER_METHOD_MISMATCH => __('Order method mismatch'),
            WebhookResult::UNSUPPORTED_STATUS => __('Unsupported status'),
            WebhookResult::INVALID_PAYLOAD => __('Invalid payload'),
            WebhookResult::INVALID_SIGNATURE => __('Invalid signature'),
            WebhookResult::PROCESSING_ERROR => __('Processing error'),
            PaymentLinkManager::LAST_CREATE_STARTED => __('Create link started'),
            PaymentLinkManager::LAST_LINK_CREATED => __('Link created'),
            PaymentLinkManager::LAST_LINK_NOT_PERSISTED => __('Link created but not persisted'),
            PaymentLinkManager::LAST_CREDENTIALS_REJECTED => __('Credentials rejected (401)'),
            PaymentLinkManager::LAST_RATE_LIMITED => __('Rate limited (429)'),
            PaymentLinkManager::LAST_REJECTED => __('Request rejected (4xx)'),
            PaymentLinkManager::LAST_SERVER_ERROR => __('payOS server error (5xx)'),
            PaymentLinkManager::LAST_TIMEOUT => __('Timeout / no response'),
            PaymentLinkManager::LAST_INVALID_RESPONSE => __('Invalid API response'),
            PaymentLinkManager::LAST_MISSING_LINK => __('Response missing checkoutUrl/paymentLinkId'),
        ];

        $options = [];
        foreach ($labels as $value => $label) {
            $options[] = ['value' => $value, 'label' => $label];
        }

        return $options;
    }
}
