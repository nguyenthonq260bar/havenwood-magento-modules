<?php
/**
 * Expires sent quotations whose validity date has passed.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Cron;

use Company\QuoteRequest\Api\QuoteRequestRepositoryInterface;
use Company\QuoteRequest\Api\QuotationRepositoryInterface;
use Company\QuoteRequest\Model\Quotation;
use Company\QuoteRequest\Model\ResourceModel\Quotation\CollectionFactory as QuotationCollectionFactory;
use Company\QuoteRequest\Model\QuotationStateMachine;
use Company\QuoteRequest\Model\QuoteRequest;
use Company\QuoteRequest\Model\RequestStateMachine;
use Company\QuoteRequest\Model\StatusHistory;
use Company\QuoteRequest\Model\StatusLogger;
use Magento\Framework\Lock\LockManagerInterface;
use Psr\Log\LoggerInterface;

class ExpireQuotations
{
    private const LOCK_NAME = 'company_quote_request_expire';

    /**
     * @param QuotationRepositoryInterface $quotationRepository
     * @param QuoteRequestRepositoryInterface $requestRepository
     * @param QuotationCollectionFactory $quotationCollectionFactory
     * @param QuotationStateMachine $quotationStateMachine
     * @param RequestStateMachine $requestStateMachine
     * @param StatusLogger $statusLogger
     * @param LockManagerInterface $lockManager
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly QuotationRepositoryInterface $quotationRepository,
        private readonly QuoteRequestRepositoryInterface $requestRepository,
        private readonly QuotationCollectionFactory $quotationCollectionFactory,
        private readonly QuotationStateMachine $quotationStateMachine,
        private readonly RequestStateMachine $requestStateMachine,
        private readonly StatusLogger $statusLogger,
        private readonly LockManagerInterface $lockManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @return void
     */
    public function execute(): void
    {
        if (!$this->lockManager->lock(self::LOCK_NAME, 1)) {
            return;
        }

        try {
            $this->processExpiredQuotations();
        } finally {
            $this->lockManager->unlock(self::LOCK_NAME);
        }
    }

    /**
     * @return void
     */
    private function processExpiredQuotations(): void
    {
        $collection = $this->quotationCollectionFactory->create();
        $collection->addFieldToFilter('status', Quotation::STATUS_SENT)
            ->addFieldToFilter('valid_until', ['notnull' => true])
            ->addFieldToFilter('valid_until', ['lt' => date('Y-m-d')]);

        $expired = 0;
        foreach ($collection as $quotation) {
            try {
                $this->expireQuotation($quotation);
                $expired++;
            } catch (\Throwable $exception) {
                $this->logger->error(sprintf(
                    'Quote request: failed to expire quotation #%s: %s',
                    (string)$quotation->getId(),
                    $exception->getMessage()
                ));
            }
        }

        if ($expired > 0) {
            $this->logger->info(sprintf('Quote request: %d quotation(s) expired.', $expired));
        }
    }

    /**
     * @param Quotation $quotation
     * @return void
     */
    private function expireQuotation(Quotation $quotation): void
    {
        $this->quotationStateMachine->assertCanTransit(Quotation::STATUS_SENT, Quotation::STATUS_EXPIRED);

        $quotation->setData('status', Quotation::STATUS_EXPIRED);
        if ((int)$quotation->getData('is_current') === 1) {
            $quotation->setData('is_current', 0);
        }
        $this->quotationRepository->save($quotation);
        $this->statusLogger->quotationTransition(
            $quotation,
            Quotation::STATUS_SENT,
            Quotation::STATUS_EXPIRED,
            StatusHistory::ACTOR_SYSTEM,
            null,
            'cron',
            'Quotation validity expired'
        );

        $this->expireRequestIfNeeded((int)$quotation->getData('request_id'), (int)$quotation->getId());
    }

    /**
     * @param int $requestId
     * @param int $expiredQuotationId
     * @return void
     */
    private function expireRequestIfNeeded(int $requestId, int $expiredQuotationId): void
    {
        $request = $this->requestRepository->getById($requestId);

        if (in_array((string)$request->getData('status'), [
            QuoteRequest::STATUS_ACCEPTED,
            QuoteRequest::STATUS_CLOSED,
            QuoteRequest::STATUS_EXPIRED,
        ], true)) {
            return;
        }

        if ((int)$request->getData('current_quotation_id') !== $expiredQuotationId) {
            return;
        }

        foreach ($this->quotationRepository->getListByRequestId($requestId) as $other) {
            if ((int)$other->getId() !== $expiredQuotationId
                && in_array((string)$other->getData('status'), [Quotation::STATUS_DRAFT, Quotation::STATUS_SENT], true)
            ) {
                return;
            }
        }

        $from = (string)$request->getData('status');
        if (!$this->requestStateMachine->canTransit($from, QuoteRequest::STATUS_EXPIRED)) {
            return;
        }

        $request->setData('status', QuoteRequest::STATUS_EXPIRED);
        $this->requestRepository->save($request);
        $this->statusLogger->requestTransition(
            $request,
            $from,
            QuoteRequest::STATUS_EXPIRED,
            StatusHistory::ACTOR_SYSTEM,
            null,
            'cron',
            'All quotations expired'
        );
    }
}
