<?php
/**
 * Kết quả xử lý 1 webhook (không phụ thuộc HTTP).
 */
declare(strict_types=1);

namespace Company\PayOS\Model\Webhook;

class WebhookResult
{
    public const PAID = 'paid';
    public const DUPLICATE = 'duplicate';
    public const INVALID_PAYLOAD = 'invalid_payload';
    public const INVALID_SIGNATURE = 'invalid_signature';
    public const UNSUPPORTED_STATUS = 'unsupported_status';
    public const TRANSACTION_NOT_FOUND = 'transaction_not_found';
    public const PAYMENT_LINK_MISMATCH = 'payment_link_mismatch';
    public const TRANSACTION_AMOUNT_MISMATCH = 'transaction_amount_mismatch';
    public const CURRENCY_MISMATCH = 'currency_mismatch';
    public const TRANSACTION_STATE_NOT_ALLOWED = 'transaction_state_not_allowed';
    public const ORDER_NOT_FOUND = 'order_not_found';
    public const ORDER_ID_MISSING = 'order_id_missing';
    public const ORDER_METHOD_MISMATCH = 'order_method_mismatch';
    public const ORDER_ALREADY_INVOICED = 'order_already_invoiced';
    public const INVOICE_CONFLICT = 'invoice_conflict';
    public const NEEDS_REVIEW = 'needs_review';
    public const ORDER_AMOUNT_MISMATCH = 'order_amount_mismatch';
    public const PROCESSING_ERROR = 'processing_error';

    private string $code;

    private string $message;

    private ?int $orderCode;

    private ?int $orderId;

    public function __construct(string $code, string $message, ?int $orderCode = null, ?int $orderId = null)
    {
        $this->code = $code;
        $this->message = $message;
        $this->orderCode = $orderCode;
        $this->orderId = $orderId;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getOrderCode(): ?int
    {
        return $this->orderCode;
    }

    public function getOrderId(): ?int
    {
        return $this->orderId;
    }

    /**
     * True khi webhook đã được xử lý an toàn (đã thanh toán hoặc đã xử lý trước đó).
     */
    public function isPaidOrAlreadyProcessed(): bool
    {
        return in_array($this->code, [self::PAID, self::DUPLICATE, self::ORDER_ALREADY_INVOICED], true);
    }
}
