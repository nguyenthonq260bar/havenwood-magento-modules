<?php
/**
 * Kết quả của một lần lấy/tạo payment link (không chứa dữ liệu nhạy cảm).
 */
declare(strict_types=1);

namespace Company\PayOS\Model\Checkout;

use Company\PayOS\Model\Transaction;

class PaymentLinkResult
{
    /** Vừa gọi API thành công và lưu được link. */
    public const CREATED = 'created';

    /** Đã có link từ trước (refresh / bấm lại) — không gọi API lần nữa. */
    public const REUSED = 'reused';

    /** Transaction đã ở trạng thái PAID. */
    public const PAID = 'paid';

    /** API lỗi tạm thời/chưa xác định — không được tự retry. */
    public const UNKNOWN = 'unknown';

    /** Lỗi dứt điểm (credentials/4xx) — có thể tạo attempt mới. */
    public const FAILED = 'failed';

    /** Đang có request khác xử lý cùng order (lock). */
    public const BUSY = 'busy';

    /** Order không cho phép tạo link (state/số tiền/invoice). */
    public const INVALID_ORDER = 'invalid_order';

    /** Order không phải phương thức payos. */
    public const NOT_PAYOS = 'not_payos';

    /** Lỗi hệ thống khi lưu transaction. */
    public const ERROR = 'error';

    private string $state;

    private ?string $checkoutUrl;

    private ?Transaction $transaction;

    private string $message;

    public function __construct(
        string $state,
        string $message = '',
        ?string $checkoutUrl = null,
        ?Transaction $transaction = null
    ) {
        $this->state = $state;
        $this->message = $message;
        $this->checkoutUrl = $checkoutUrl;
        $this->transaction = $transaction;
    }

    public function getState(): string
    {
        return $this->state;
    }

    public function getCheckoutUrl(): ?string
    {
        return $this->checkoutUrl;
    }

    public function getTransaction(): ?Transaction
    {
        return $this->transaction;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function isRedirect(): bool
    {
        return in_array($this->state, [self::CREATED, self::REUSED], true) && $this->checkoutUrl !== null;
    }

    public function isPaid(): bool
    {
        return $this->state === self::PAID;
    }

    /**
     * Chỉ lỗi dứt điểm mới cho phép khách thử tạo link lại.
     */
    public function canRetry(): bool
    {
        return $this->state === self::FAILED;
    }
}
