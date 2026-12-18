<?php
/**
 * Writes status history and audit log entries.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model;

class StatusLogger
{
    /**
     * @param StatusHistoryFactory $historyFactory
     * @param AuditLogFactory $auditFactory
     */
    public function __construct(
        private readonly StatusHistoryFactory $historyFactory,
        private readonly AuditLogFactory $auditFactory
    ) {
    }

    /**
     * @param QuoteRequest $request
     * @param string $from
     * @param string $to
     * @param string $actorType
     * @param int|null $actorId
     * @param string|null $actorName
     * @param string|null $comment
     * @param string|null $ip
     * @return void
     */
    public function requestTransition(
        QuoteRequest $request,
        string $from,
        string $to,
        string $actorType,
        ?int $actorId = null,
        ?string $actorName = null,
        ?string $comment = null,
        ?string $ip = null
    ): void {
        $history = $this->historyFactory->create();
        $history->setData([
            'request_id' => (int)$request->getId(),
            'entity_type' => StatusHistory::ENTITY_REQUEST,
            'quotation_id' => null,
            'from_status' => $from,
            'to_status' => $to,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'actor_name' => $actorName,
            'comment' => $comment,
        ]);
        $history->save();

        $this->audit(
            (int)$request->getId(),
            null,
            'request_status_changed',
            $actorType,
            $actorId,
            $actorName,
            $from,
            $to,
            $ip
        );
    }

    /**
     * @param Quotation $quotation
     * @param string $from
     * @param string $to
     * @param string $actorType
     * @param int|null $actorId
     * @param string|null $actorName
     * @param string|null $comment
     * @param string|null $ip
     * @return void
     */
    public function quotationTransition(
        Quotation $quotation,
        string $from,
        string $to,
        string $actorType,
        ?int $actorId = null,
        ?string $actorName = null,
        ?string $comment = null,
        ?string $ip = null
    ): void {
        $history = $this->historyFactory->create();
        $history->setData([
            'request_id' => (int)$quotation->getData('request_id'),
            'entity_type' => StatusHistory::ENTITY_QUOTATION,
            'quotation_id' => (int)$quotation->getId(),
            'from_status' => $from,
            'to_status' => $to,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'actor_name' => $actorName,
            'comment' => $comment,
        ]);
        $history->save();

        $this->audit(
            (int)$quotation->getData('request_id'),
            (int)$quotation->getId(),
            'quotation_status_changed',
            $actorType,
            $actorId,
            $actorName,
            $from,
            $to,
            $ip
        );
    }

    /**
     * @param int|null $requestId
     * @param int|null $quotationId
     * @param string $action
     * @param string $actorType
     * @param int|null $actorId
     * @param string|null $actorName
     * @param string|null $oldValue
     * @param string|null $newValue
     * @param string|null $ip
     * @return void
     */
    public function audit(
        ?int $requestId,
        ?int $quotationId,
        string $action,
        string $actorType,
        ?int $actorId = null,
        ?string $actorName = null,
        ?string $oldValue = null,
        ?string $newValue = null,
        ?string $ip = null
    ): void {
        $log = $this->auditFactory->create();
        $log->setData([
            'request_id' => $requestId,
            'quotation_id' => $quotationId,
            'action' => $action,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'actor_name' => $actorName,
            'old_value' => $oldValue,
            'new_value' => $newValue,
            'ip' => $ip,
        ]);
        $log->save();
    }
}
