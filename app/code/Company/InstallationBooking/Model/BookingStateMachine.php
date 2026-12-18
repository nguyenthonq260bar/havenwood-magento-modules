<?php
/**
 * Booking status transition rules.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Model;

use Magento\Framework\Exception\LocalizedException;

class BookingStateMachine
{
    /**
     * Pending -> Confirmed | Cancelled
     * Confirmed -> Completed | Cancelled
     *
     * @var array<string, string[]>
     */
    private const TRANSITIONS = [
        Booking::STATUS_PENDING => [
            Booking::STATUS_CONFIRMED,
            Booking::STATUS_CANCELLED,
        ],
        Booking::STATUS_CONFIRMED => [
            Booking::STATUS_COMPLETED,
            Booking::STATUS_CANCELLED,
        ],
    ];

    /**
     * @param string $from
     * @param string $to
     * @return bool
     */
    public function canTransit(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /**
     * @param string $from
     * @param string $to
     * @return void
     * @throws LocalizedException
     */
    public function assertCanTransit(string $from, string $to): void
    {
        if (!$this->canTransit($from, $to)) {
            throw new LocalizedException(
                __('Cannot change installation booking status from "%1" to "%2".', $from, $to)
            );
        }
    }

    /**
     * @param string $status
     * @return string[]
     */
    public function getAvailableTransitions(string $status): array
    {
        return self::TRANSITIONS[$status] ?? [];
    }
}
