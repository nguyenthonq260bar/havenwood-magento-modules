<?php
/**
 * Quotation status transition rules.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model;

use Magento\Framework\Exception\LocalizedException;

class QuotationStateMachine
{
    /**
     * @var array<string, string[]>
     */
    private const TRANSITIONS = [
        Quotation::STATUS_DRAFT => [
            Quotation::STATUS_SENT,
        ],
        Quotation::STATUS_SENT => [
            Quotation::STATUS_ACCEPTED,
            Quotation::STATUS_REJECTED,
            Quotation::STATUS_EXPIRED,
            Quotation::STATUS_SUPERSEDED,
        ],
        Quotation::STATUS_ACCEPTED => [],
        Quotation::STATUS_REJECTED => [],
        Quotation::STATUS_EXPIRED => [],
        Quotation::STATUS_SUPERSEDED => [],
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
                __('Cannot change quotation status from "%1" to "%2".', $from, $to)
            );
        }
    }
}
