<?php
/**
 * Ánh xạ Magento order -> payOS orderCode.
 *
 * payOS orderCode là integer, unique theo từng kênh thanh toán và KHÔNG giữ được số 0 đầu,
 * nên KHÔNG dùng trực tiếp sales_order.increment_id ("000000019").
 *
 * Quy ước: orderCode = order_entity_id * 100 + attempt (attempt 1..99).
 *  - Duy nhất: entity_id duy nhất, attempt duy nhất cho mỗi order (unique index DB là chốt cuối).
 *  - Có thể giải mã ngược để debug: orderId = intdiv(code, 100), attempt = code % 100.
 *  - GIẢ ĐỊNH (không phải giới hạn chính thức của payOS): orderCode nằm trong Int32,
 *    nên entity_id <= 21_474_835 để max orderCode = 21_474_835 * 100 + 99 = 2_147_483_599
 *    <= 2_147_483_647. Giới hạn thật của payOS CHƯA được xác minh trong tài liệu.
 */
declare(strict_types=1);

namespace Company\PayOS\Model\OrderCode;

class OrderCodeResolver
{
    public const MULTIPLIER = 100;

    public const MAX_ATTEMPT = 99;

    /** intdiv(2_147_483_647 - MAX_ATTEMPT, 100) — giữ orderCode trong phạm vi Int32. */
    public const MAX_ORDER_ID = 21474835;

    public function resolve(int $orderEntityId, int $attempt = 1): int
    {
        if ($orderEntityId < 1) {
            throw new InvalidOrderCodeException('Magento order entity_id must be a positive integer.');
        }
        if ($orderEntityId > self::MAX_ORDER_ID) {
            throw new InvalidOrderCodeException(
                sprintf('Order entity_id %d exceeds payOS orderCode safe range (max %d).', $orderEntityId, self::MAX_ORDER_ID)
            );
        }
        if ($attempt < 1 || $attempt > self::MAX_ATTEMPT) {
            throw new InvalidOrderCodeException(
                sprintf('Attempt must be between 1 and %d.', self::MAX_ATTEMPT)
            );
        }

        return $orderEntityId * self::MULTIPLIER + $attempt;
    }

    /**
     * @return array{order_id:int, attempt:int}
     */
    public function decode(int $orderCode): array
    {
        if ($orderCode < self::MULTIPLIER + 1) {
            throw new InvalidOrderCodeException('orderCode is not in the Company_PayOS format.');
        }

        $orderId = intdiv($orderCode, self::MULTIPLIER);
        $attempt = $orderCode % self::MULTIPLIER;

        if ($attempt < 1 || $attempt > self::MAX_ATTEMPT) {
            throw new InvalidOrderCodeException('orderCode contains an invalid attempt number.');
        }

        return ['order_id' => $orderId, 'attempt' => $attempt];
    }

    /**
     * Attempt tiếp theo dựa trên attempt lớn nhất đã dùng (0 nếu chưa có).
     */
    public function nextAttempt(int $maxUsedAttempt): int
    {
        $next = $maxUsedAttempt + 1;
        if ($next > self::MAX_ATTEMPT) {
            throw new InvalidOrderCodeException(
                sprintf('Order has used all %d payOS orderCode attempts.', self::MAX_ATTEMPT)
            );
        }

        return max(1, $next);
    }
}
