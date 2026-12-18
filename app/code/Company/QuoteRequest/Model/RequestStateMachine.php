<?php
/**
 * Quote request status transition rules.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model;

use Magento\Framework\Exception\LocalizedException;

class RequestStateMachine
{
    /**
     * @var array<string, string[]>
     */
    private const TRANSITIONS = [
        QuoteRequest::STATUS_NEW => [
            QuoteRequest::STATUS_IN_REVIEW,
            QuoteRequest::STATUS_CLOSED,
            QuoteRequest::STATUS_EXPIRED,
        ],
        QuoteRequest::STATUS_IN_REVIEW => [
            QuoteRequest::STATUS_QUOTED,
            QuoteRequest::STATUS_CLOSED,
            QuoteRequest::STATUS_EXPIRED,
        ],
        QuoteRequest::STATUS_QUOTED => [
            QuoteRequest::STATUS_NEGOTIATING,
            QuoteRequest::STATUS_ACCEPTED,
            QuoteRequest::STATUS_CLOSED,
            QuoteRequest::STATUS_EXPIRED,
        ],
        QuoteRequest::STATUS_NEGOTIATING => [
            QuoteRequest::STATUS_QUOTED,
            QuoteRequest::STATUS_ACCEPTED,
            QuoteRequest::STATUS_CLOSED,
            QuoteRequest::STATUS_EXPIRED,
        ],
        QuoteRequest::STATUS_ACCEPTED => [
            QuoteRequest::STATUS_CLOSED,
        ],
        QuoteRequest::STATUS_CLOSED => [],
        QuoteRequest::STATUS_EXPIRED => [
            QuoteRequest::STATUS_IN_REVIEW,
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
                __('Cannot change quote request status from "%1" to "%2".', $from, $to)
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
