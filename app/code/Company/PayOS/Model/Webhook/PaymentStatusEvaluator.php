<?php
/**
 * Quyết định webhook có phải "đã thanh toán" hay không.
 *
 * Điều kiện PAID theo payload mẫu chính thức của payOS
 * (https://payos.vn/docs/du-lieu-tra-ve/webhook):
 *   { "code": "00", "desc": "success", "success": true,
 *     "data": { ..., "code": "00", "desc": "Success" } }
 * => success (boolean, bắt buộc) === true && code === "00" && data.code === "00".
 *
 * KHÔNG nới lỏng: thiếu/sai bất kỳ field nào đều coi là unsupported và
 * không xử lý thanh toán (webhook không có "success" là payload test cũ).
 * Không xử lý EXPIRED/FAILED vì chưa có enum chính thức trong tài liệu.
 */
declare(strict_types=1);

namespace Company\PayOS\Model\Webhook;

class PaymentStatusEvaluator
{
    public const PAID = 'paid';

    /** Mọi trường hợp còn lại: không xử lý nghiệp vụ. */
    public const UNSUPPORTED = 'unsupported';

    /**
     * @param array<string, mixed> $payload webhook payload gốc (đã verify signature ở lớp khác)
     */
    public function evaluate(array $payload): string
    {
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $topCode = isset($payload['code']) && is_scalar($payload['code']) ? (string)$payload['code'] : '';
        $dataCode = isset($data['code']) && is_scalar($data['code']) ? (string)$data['code'] : '';
        $success = array_key_exists('success', $payload) && $payload['success'] === true;

        if ($success && $topCode === '00' && $dataCode === '00') {
            return self::PAID;
        }

        return self::UNSUPPORTED;
    }
}
