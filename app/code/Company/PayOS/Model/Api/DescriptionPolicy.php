<?php
/**
 * Chính sách "description" gửi sang payOS.
 *
 * ĐÃ XÁC MINH: khi tài khoản ngân hàng CHƯA liên kết qua payOS, description bị giới hạn 9 ký tự
 * (https://payos.vn/docs/api/ -> "Tạo link thanh toán" -> field description).
 * CHƯA XÁC MINH: giới hạn khi tài khoản đã liên kết payOS.
 *
 * Chính sách hiện tại (bảo thủ):
 *  - Luôn dùng tối đa 9 ký tự, kể cả khi truyền bankLinked = true.
 *  - Không hardcode một giới hạn "đoán" nào khác. Khi có xác minh chính thức, chỉ cần
 *    truyền maxLength khác qua constructor/DI (không sửa logic).
 *  - Không cắt chuỗi tuỳ tiện: description luôn là "DH" + phần ĐUÔI của increment_id
 *    (phần số cuối — phần định danh đơn), quy tắc này được test và ghi rõ ở đây.
 */
declare(strict_types=1);

namespace Company\PayOS\Model\Api;

use Company\PayOS\Model\Api\Exception\InvalidPayloadException;

class DescriptionPolicy
{
    public const PREFIX = 'DH';

    /** Giới hạn đã xác minh cho tài khoản chưa liên kết payOS. */
    public const MAX_LENGTH = 9;

    private int $maxLength;

    public function __construct(int $maxLength = self::MAX_LENGTH)
    {
        if ($maxLength < strlen(self::PREFIX) + 1) {
            throw new InvalidPayloadException('payOS description max length is too small for prefix "' . self::PREFIX . '".');
        }

        $this->maxLength = $maxLength;
    }

    /**
     * $bankLinked hiện bị bỏ qua có chủ đích: chưa có xác minh giới hạn khi đã liên kết ngân hàng,
     * nên luôn dùng giới hạn bảo thủ.
     */
    public function getMaxLength(bool $bankLinked = false): int
    {
        return $this->maxLength;
    }

    /**
     * "DH" + tối đa (maxLength - 2) chữ số cuối của increment_id.
     * Ví dụ: increment "000000019" -> "DH0000019" (9 ký tự).
     */
    public function build(string $incrementId, bool $bankLinked = false): string
    {
        $digits = preg_replace('/\D+/', '', $incrementId) ?? '';
        if ($digits === '') {
            throw new InvalidPayloadException('Order increment id has no digits to build payOS description.');
        }

        $available = $this->maxLength - strlen(self::PREFIX);
        $suffix = substr($digits, -min($available, strlen($digits)));
        $description = self::PREFIX . $suffix;

        if (strlen($description) > $this->maxLength) {
            throw new InvalidPayloadException(
                sprintf('payOS description "%s" exceeds max length %d.', $description, $this->maxLength)
            );
        }

        return $description;
    }
}
