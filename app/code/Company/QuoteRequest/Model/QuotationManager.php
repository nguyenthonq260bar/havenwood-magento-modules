<?php
/**
 * Quotation creation, versioning, sending and customer decisions.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model;

use Company\QuoteRequest\Api\QuoteRequestRepositoryInterface;
use Company\QuoteRequest\Api\QuotationRepositoryInterface;
use Company\QuoteRequest\Model\Email\Sender;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Psr\Log\LoggerInterface;

class QuotationManager
{
    /**
     * @param QuotationRepositoryInterface $quotationRepository
     * @param QuoteRequestRepositoryInterface $requestRepository
     * @param QuotationFactory $quotationFactory
     * @param QuotationItemFactory $quotationItemFactory
     * @param QuotationStateMachine $quotationStateMachine
     * @param RequestStateMachine $requestStateMachine
     * @param StatusLogger $statusLogger
     * @param QuoteRequestManager $requestManager
     * @param TokenService $tokenService
     * @param Sender $emailSender
     * @param Config $config
     * @param ResourceConnection $resourceConnection
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly QuotationRepositoryInterface $quotationRepository,
        private readonly QuoteRequestRepositoryInterface $requestRepository,
        private readonly QuotationFactory $quotationFactory,
        private readonly QuotationItemFactory $quotationItemFactory,
        private readonly QuotationStateMachine $quotationStateMachine,
        private readonly RequestStateMachine $requestStateMachine,
        private readonly StatusLogger $statusLogger,
        private readonly QuoteRequestManager $requestManager,
        private readonly TokenService $tokenService,
        private readonly Sender $emailSender,
        private readonly Config $config,
        private readonly ResourceConnection $resourceConnection,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Create a draft quotation (new version).
     *
     * @param int $requestId
     * @param array<string, mixed> $data
     * @param array<int, array<string, mixed>> $items
     * @param int|null $adminUserId
     * @param string|null $adminUserName
     * @param string|null $ip
     * @return Quotation
     * @throws LocalizedException
     */
    public function createDraft(
        int $requestId,
        array $data,
        array $items,
        ?int $adminUserId,
        ?string $adminUserName = null,
        ?string $ip = null
    ): Quotation {
        $request = $this->requestRepository->getById($requestId);
        if (in_array((string)$request->getData('status'), [
            QuoteRequest::STATUS_ACCEPTED,
            QuoteRequest::STATUS_CLOSED,
            QuoteRequest::STATUS_EXPIRED,
        ], true)) {
            throw new LocalizedException(__('This quote request can no longer receive a quotation.'));
        }
        if ($items === []) {
            throw new LocalizedException(__('Please add at least one quotation item.'));
        }

        $connection = $this->resourceConnection->getConnection();
        $connection->beginTransaction();

        try {
            /* Serialize version generation for this request. */
            $connection->fetchOne(
                $connection->select()
                    ->from($connection->getTableName('company_quote_request'), ['request_id'])
                    ->where('request_id = ?', $requestId)
                    ->forUpdate(true)
            );

            $version = $this->nextVersion($connection, $requestId);
            [$totals, $normalizedItems] = $this->calculate($items, $data);

            $quotation = $this->quotationFactory->create();
            $quotation->setData(array_merge($totals, [
                'request_id' => $requestId,
                'quotation_number' => $this->generateQuotationNumber(),
                'version' => $version,
                'status' => Quotation::STATUS_DRAFT,
                'currency' => 'VND',
                'is_current' => 0,
                'email_status' => Quotation::EMAIL_PENDING,
                'email_attempts' => 0,
                'created_by_admin_user_id' => $adminUserId,
            ]));
            $this->quotationRepository->save($quotation);

            $this->replaceItems($quotation, $normalizedItems);

            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();
            throw $exception instanceof LocalizedException
                ? $exception
                : new LocalizedException(__('Could not create the quotation: %1', $exception->getMessage()), $exception);
        }

        $this->statusLogger->audit(
            $requestId,
            (int)$quotation->getId(),
            'quotation_created',
            StatusHistory::ACTOR_ADMIN,
            $adminUserId,
            $adminUserName,
            null,
            (string)$quotation->getData('quotation_number') . ' v' . (int)$quotation->getData('version'),
            $ip
        );

        return $quotation;
    }

    /**
     * Update an existing draft quotation.
     *
     * @param int $quotationId
     * @param array<string, mixed> $data
     * @param array<int, array<string, mixed>> $items
     * @param int|null $adminUserId
     * @param string|null $adminUserName
     * @param string|null $ip
     * @return Quotation
     * @throws LocalizedException
     */
    public function updateDraft(
        int $quotationId,
        array $data,
        array $items,
        ?int $adminUserId,
        ?string $adminUserName = null,
        ?string $ip = null
    ): Quotation {
        $quotation = $this->quotationRepository->getById($quotationId);
        if (!$quotation->isEditable()) {
            throw new LocalizedException(__('A sent quotation cannot be modified. Create a new version instead.'));
        }
        if ($items === []) {
            throw new LocalizedException(__('Please add at least one quotation item.'));
        }

        [$totals, $normalizedItems] = $this->calculate($items, $data);
        $quotation->setData($totals);
        $this->quotationRepository->save($quotation);
        $this->replaceItems($quotation, $normalizedItems);

        $this->statusLogger->audit(
            (int)$quotation->getData('request_id'),
            $quotationId,
            'quotation_updated',
            StatusHistory::ACTOR_ADMIN,
            $adminUserId,
            $adminUserName,
            null,
            (string)$quotation->getData('quotation_number') . ' v' . (int)$quotation->getData('version'),
            $ip
        );

        return $quotation;
    }

    /**
     * Send a draft quotation. The quotation only becomes "Sent" when the
     * email was delivered successfully.
     *
     * @param int $quotationId
     * @param int|null $adminUserId
     * @param string|null $adminUserName
     * @param string|null $ip
     * @return string customer access URL
     * @throws LocalizedException
     */
    public function send(
        int $quotationId,
        ?int $adminUserId,
        ?string $adminUserName = null,
        ?string $ip = null
    ): string {
        $quotation = $this->quotationRepository->getById($quotationId);
        $this->quotationStateMachine->assertCanTransit((string)$quotation->getData('status'), Quotation::STATUS_SENT);

        $request = $this->requestRepository->getById((int)$quotation->getData('request_id'));
        $token = $this->tokenService->issue($request, (int)$request->getData('store_id'));
        $this->requestRepository->save($request);
        $accessUrl = $this->requestManager->buildAccessUrl($request, $token);

        $error = $this->emailSender->send('quotation_sent', $request, $quotation, $accessUrl);
        if ($error !== '') {
            $quotation->setData('email_status', Quotation::EMAIL_FAILED);
            $quotation->setData('email_error', $error);
            $quotation->setData('email_attempts', (int)$quotation->getData('email_attempts') + 1);
            $this->quotationRepository->save($quotation);

            $this->statusLogger->audit(
                (int)$quotation->getData('request_id'),
                $quotationId,
                'email_failed',
                StatusHistory::ACTOR_SYSTEM,
                $adminUserId,
                $adminUserName,
                null,
                $error,
                $ip
            );

            throw new LocalizedException(
                __('The quotation was saved as draft but the email could not be sent: %1', $error)
            );
        }

        $connection = $this->resourceConnection->getConnection();
        $connection->beginTransaction();

        try {
            $connection->fetchOne(
                $connection->select()
                    ->from($connection->getTableName('company_quote_request'), ['request_id'])
                    ->where('request_id = ?', (int)$request->getId())
                    ->forUpdate(true)
            );

            $this->supersedePrevious($request, $quotation);

            $fromQuotation = (string)$quotation->getData('status');
            $quotation->setData('status', Quotation::STATUS_SENT);
            $quotation->setData('is_current', 1);
            $quotation->setData('sent_at', date('Y-m-d H:i:s'));
            $quotation->setData('email_status', Quotation::EMAIL_SENT);
            $quotation->setData('email_sent_at', date('Y-m-d H:i:s'));
            $quotation->setData('email_error', null);
            $quotation->setData('email_attempts', (int)$quotation->getData('email_attempts') + 1);
            $this->quotationRepository->save($quotation);

            $request->setData('current_quotation_id', (int)$quotation->getId());
            $fromRequest = (string)$request->getData('status');

            /* A quotation can be sent straight from a fresh request: move it to
               In Review first so the state machine records the full path. */
            if ($fromRequest === QuoteRequest::STATUS_NEW) {
                $this->requestStateMachine->assertCanTransit($fromRequest, QuoteRequest::STATUS_IN_REVIEW);
                $request->setData('status', QuoteRequest::STATUS_IN_REVIEW);
                $this->requestRepository->save($request);
                $this->statusLogger->requestTransition(
                    $request,
                    $fromRequest,
                    QuoteRequest::STATUS_IN_REVIEW,
                    StatusHistory::ACTOR_ADMIN,
                    $adminUserId,
                    $adminUserName,
                    'Automatic review when a quotation was sent',
                    $ip
                );
                $fromRequest = QuoteRequest::STATUS_IN_REVIEW;
            }

            if (in_array($fromRequest, [QuoteRequest::STATUS_IN_REVIEW, QuoteRequest::STATUS_NEGOTIATING], true)) {
                $this->requestStateMachine->assertCanTransit($fromRequest, QuoteRequest::STATUS_QUOTED);
                $request->setData('status', QuoteRequest::STATUS_QUOTED);
            }
            $this->requestRepository->save($request);

            $this->quotationStateMachine->assertCanTransit($fromQuotation, Quotation::STATUS_SENT);
            $this->statusLogger->quotationTransition(
                $quotation,
                $fromQuotation,
                Quotation::STATUS_SENT,
                StatusHistory::ACTOR_ADMIN,
                $adminUserId,
                $adminUserName,
                'Quotation sent to customer',
                $ip
            );
            if ($fromRequest !== (string)$request->getData('status')) {
                $this->statusLogger->requestTransition(
                    $request,
                    $fromRequest,
                    (string)$request->getData('status'),
                    StatusHistory::ACTOR_ADMIN,
                    $adminUserId,
                    $adminUserName,
                    'Quotation sent',
                    $ip
                );
            }

            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();
            throw $exception instanceof LocalizedException
                ? $exception
                : new LocalizedException(__('Could not send the quotation: %1', $exception->getMessage()), $exception);
        }

        return $accessUrl;
    }

    /**
     * Accept a sent quotation (atomic with the request state).
     *
     * @param int $quotationId
     * @param string $actorType
     * @param int|null $actorId
     * @param string|null $actorName
     * @param string|null $ip
     * @return Quotation
     * @throws LocalizedException
     */
    public function accept(
        int $quotationId,
        string $actorType,
        ?int $actorId = null,
        ?string $actorName = null,
        ?string $ip = null
    ): Quotation {
        $quotation = $this->quotationRepository->getById($quotationId);
        $request = $this->requestRepository->getById((int)$quotation->getData('request_id'));

        $this->assertCanBeDecided($quotation, $request);

        if ($this->hasAcceptedQuotation((int)$request->getId())) {
            throw new LocalizedException(__('A quotation has already been accepted for this request.'));
        }

        $connection = $this->resourceConnection->getConnection();
        $connection->beginTransaction();

        try {
            $connection->fetchOne(
                $connection->select()
                    ->from($connection->getTableName('company_quote_request'), ['request_id'])
                    ->where('request_id = ?', (int)$request->getId())
                    ->forUpdate(true)
            );

            if ($this->hasAcceptedQuotation((int)$request->getId())) {
                throw new LocalizedException(__('A quotation has already been accepted for this request.'));
            }

            $fromRequest = (string)$request->getData('status');
            $this->requestStateMachine->assertCanTransit($fromRequest, QuoteRequest::STATUS_ACCEPTED);

            $fromQuotation = (string)$quotation->getData('status');
            $this->quotationStateMachine->assertCanTransit($fromQuotation, Quotation::STATUS_ACCEPTED);

            $quotation->setData('status', Quotation::STATUS_ACCEPTED);
            $quotation->setData('accepted_at', date('Y-m-d H:i:s'));
            $quotation->setData('is_current', 1);
            $this->quotationRepository->save($quotation);

            foreach ($this->quotationRepository->getListByRequestId((int)$request->getId()) as $other) {
                if ((int)$other->getId() !== $quotationId
                    && (string)$other->getData('status') === Quotation::STATUS_SENT
                ) {
                    $other->setData('status', Quotation::STATUS_SUPERSEDED);
                    $other->setData('is_current', 0);
                    $this->quotationRepository->save($other);
                    $this->statusLogger->quotationTransition(
                        $other,
                        Quotation::STATUS_SENT,
                        Quotation::STATUS_SUPERSEDED,
                        $actorType,
                        $actorId,
                        $actorName,
                        'Another quotation was accepted',
                        $ip
                    );
                }
            }

            $request->setData('status', QuoteRequest::STATUS_ACCEPTED);
            $this->requestRepository->save($request);

            $this->quotationStateMachine->assertCanTransit($fromQuotation, Quotation::STATUS_ACCEPTED);
            $this->statusLogger->quotationTransition(
                $quotation,
                $fromQuotation,
                Quotation::STATUS_ACCEPTED,
                $actorType,
                $actorId,
                $actorName,
                'Quotation accepted by customer',
                $ip
            );
            $this->statusLogger->requestTransition(
                $request,
                $fromRequest,
                QuoteRequest::STATUS_ACCEPTED,
                $actorType,
                $actorId,
                $actorName,
                'Quotation accepted',
                $ip
            );

            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();
            throw $exception instanceof LocalizedException
                ? $exception
                : new LocalizedException(__('Could not accept the quotation: %1', $exception->getMessage()), $exception);
        }

        $this->sendDecisionEmail('accepted', $request, $quotation);

        return $quotation;
    }

    /**
     * Reject a sent quotation; the request continues in Negotiating.
     *
     * @param int $quotationId
     * @param string $actorType
     * @param int|null $actorId
     * @param string|null $actorName
     * @param string|null $ip
     * @return Quotation
     * @throws LocalizedException
     */
    public function reject(
        int $quotationId,
        string $actorType,
        ?int $actorId = null,
        ?string $actorName = null,
        ?string $ip = null
    ): Quotation {
        $quotation = $this->quotationRepository->getById($quotationId);
        $request = $this->requestRepository->getById((int)$quotation->getData('request_id'));
        $this->assertCanBeDecided($quotation, $request);

        $fromQuotation = (string)$quotation->getData('status');
        $this->quotationStateMachine->assertCanTransit($fromQuotation, Quotation::STATUS_REJECTED);

        $quotation->setData('status', Quotation::STATUS_REJECTED);
        $quotation->setData('rejected_at', date('Y-m-d H:i:s'));
        $quotation->setData('is_current', 0);
        $this->quotationRepository->save($quotation);
        $this->statusLogger->quotationTransition(
            $quotation,
            $fromQuotation,
            Quotation::STATUS_REJECTED,
            $actorType,
            $actorId,
            $actorName,
            'Quotation rejected by customer',
            $ip
        );

        $fromRequest = (string)$request->getData('status');
        if ($this->requestStateMachine->canTransit($fromRequest, QuoteRequest::STATUS_NEGOTIATING)) {
            $request->setData('status', QuoteRequest::STATUS_NEGOTIATING);
            $this->requestRepository->save($request);
            $this->statusLogger->requestTransition(
                $request,
                $fromRequest,
                QuoteRequest::STATUS_NEGOTIATING,
                $actorType,
                $actorId,
                $actorName,
                'Quotation rejected; negotiation continues',
                $ip
            );
        }

        $this->sendDecisionEmail('rejected', $request, $quotation);

        return $quotation;
    }

    /**
     * @param int $quotationId
     * @param int $adminUserId
     * @param string|null $adminUserName
     * @param string|null $ip
     * @return string
     * @throws LocalizedException
     */
    public function retrySend(int $quotationId, int $adminUserId, ?string $adminUserName = null, ?string $ip = null): string
    {
        return $this->send($quotationId, $adminUserId, $adminUserName, $ip);
    }

    /**
     * @param Quotation $quotation
     * @param QuoteRequest $request
     * @return void
     * @throws LocalizedException
     */
    private function assertCanBeDecided(Quotation $quotation, QuoteRequest $request): void
    {
        if ((string)$quotation->getData('status') !== Quotation::STATUS_SENT) {
            throw new LocalizedException(__('Only a sent quotation can be accepted or rejected.'));
        }
        if ((int)$quotation->getData('is_current') !== 1) {
            throw new LocalizedException(__('This quotation is no longer the current quotation.'));
        }
        if (in_array((string)$request->getData('status'), [
            QuoteRequest::STATUS_ACCEPTED,
            QuoteRequest::STATUS_CLOSED,
        ], true)) {
            throw new LocalizedException(__('This quote request is already closed.'));
        }
    }

    /**
     * @param int $requestId
     * @return bool
     */
    private function hasAcceptedQuotation(int $requestId): bool
    {
        $collection = $this->quotationFactory->create()->getCollection();
        $collection->addFieldToFilter('request_id', $requestId)
            ->addFieldToFilter('status', Quotation::STATUS_ACCEPTED);

        return (int)$collection->getSize() > 0;
    }

    /**
     * @param QuoteRequest $request
     * @param Quotation $quotation
     * @return void
     */
    private function supersedePrevious(QuoteRequest $request, Quotation $quotation): void
    {
        foreach ($this->quotationRepository->getListByRequestId((int)$request->getId()) as $other) {
            if ((int)$other->getId() === (int)$quotation->getId()) {
                continue;
            }
            if ((string)$other->getData('status') === Quotation::STATUS_SENT && (int)$other->getData('is_current') === 1) {
                $other->setData('status', Quotation::STATUS_SUPERSEDED);
                $other->setData('is_current', 0);
                $this->quotationRepository->save($other);
                $this->statusLogger->quotationTransition(
                    $other,
                    Quotation::STATUS_SENT,
                    Quotation::STATUS_SUPERSEDED,
                    StatusHistory::ACTOR_ADMIN,
                    null,
                    'system',
                    'A newer quotation version was sent'
                );
            }
        }
    }

    /**
     * @param \Magento\Framework\DB\Adapter\AdapterInterface $connection
     * @param int $requestId
     * @return int
     */
    private function nextVersion($connection, int $requestId): int
    {
        $max = (int)$connection->fetchOne(
            $connection->select()
                ->from($connection->getTableName('company_quote_request_quotation'), ['max_version' => 'MAX(version)'])
                ->where('request_id = ?', $requestId)
        );

        return $max + 1;
    }

    /**
     * @param Quotation $quotation
     * @param array<int, array<string, mixed>> $items
     * @return void
     */
    private function replaceItems(Quotation $quotation, array $items): void
    {
        $existing = $this->quotationItemFactory->create()->getCollection()
            ->addFieldToFilter('quotation_id', (int)$quotation->getId());
        foreach ($existing as $row) {
            $row->delete();
        }

        $position = 0;
        foreach ($items as $row) {
            $item = $this->quotationItemFactory->create();
            $item->setData(array_merge($row, [
                'quotation_id' => (int)$quotation->getId(),
                'sort_order' => $position++,
            ]));
            $item->save();
        }
    }

    /**
     * Calculate all financial values as integer VND amounts.
     *
     * @param array<int, array<string, mixed>> $items
     * @param array<string, mixed> $data
     * @return array{0: array<string, string>, 1: array<int, array<string, mixed>>}
     * @throws LocalizedException
     */
    private function calculate(array $items, array $data): array
    {
        $subtotal = 0;
        $discountTotal = 0;
        $itemTax = 0;
        $normalized = [];

        foreach ($items as $raw) {
            $name = trim((string)($raw['name'] ?? ''));
            if ($name === '') {
                throw new LocalizedException(__('Every quotation item needs a name.'));
            }

            $qty = (float)($raw['qty'] ?? 0);
            $unitPrice = Money::toInt($raw['unit_price'] ?? 0);
            $discount = Money::toInt($raw['discount_amount'] ?? 0);
            $taxRate = (float)($raw['tax_rate'] ?? 0);

            if ($qty <= 0) {
                throw new LocalizedException(__('Quantity must be greater than zero.'));
            }
            if ($unitPrice < 0 || $discount < 0 || $taxRate < 0) {
                throw new LocalizedException(__('Quotation amounts cannot be negative.'));
            }

            $base = Money::multiply($unitPrice, $qty);
            $discount = min($discount, $base);
            $taxable = $base - $discount;
            $tax = Money::percent($taxable, $taxRate);

            $subtotal += $base;
            $discountTotal += $discount;
            $itemTax += $tax;

            $normalized[] = [
                'request_item_id' => !empty($raw['request_item_id']) ? (int)$raw['request_item_id'] : null,
                'name' => $name,
                'sku' => trim((string)($raw['sku'] ?? '')) ?: null,
                'description' => trim((string)($raw['description'] ?? '')) ?: null,
                'qty' => Money::toDb((int)round($qty)),
                'unit_price' => Money::toDb($unitPrice),
                'discount_amount' => Money::toDb($discount),
                'tax_rate' => number_format($taxRate, 4, '.', ''),
                'tax_amount' => Money::toDb($tax),
                'row_total' => Money::toDb($taxable + $tax),
            ];
        }

        $shipping = Money::toInt($data['shipping_fee'] ?? 0);
        $installation = Money::toInt($data['installation_fee'] ?? 0);
        $feeTaxRate = (float)($data['tax_rate'] ?? 0);
        $feeTax = Money::percent($shipping + $installation, $feeTaxRate);

        if ($shipping < 0 || $installation < 0 || $feeTaxRate < 0) {
            throw new LocalizedException(__('Fees cannot be negative.'));
        }

        $taxAmount = $itemTax + $feeTax;
        $grandTotal = $subtotal - $discountTotal + $taxAmount + $shipping + $installation;

        $totals = [
            'subtotal' => Money::toDb($subtotal),
            'discount_amount' => Money::toDb($discountTotal),
            'tax_rate' => number_format($feeTaxRate, 4, '.', ''),
            'tax_amount' => Money::toDb($taxAmount),
            'shipping_fee' => Money::toDb($shipping),
            'installation_fee' => Money::toDb($installation),
            'grand_total' => Money::toDb($grandTotal),
            'payment_terms' => (string)($data['payment_terms'] ?? ''),
            'warranty_terms' => (string)($data['warranty_terms'] ?? ''),
            'included_services' => (string)($data['included_services'] ?? ''),
            'excluded_services' => (string)($data['excluded_services'] ?? ''),
            'valid_until' => (string)($data['valid_until'] ?? '') ?: date(
                'Y-m-d',
                strtotime('+' . $this->config->getQuoteValidDays() . ' days')
            ),
        ];

        return [$totals, $normalized];
    }

    /**
     * @return string
     */
    private function generateQuotationNumber(): string
    {
        return 'QT-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    /**
     * @param string $type
     * @param QuoteRequest $request
     * @param Quotation $quotation
     * @return void
     */
    private function sendDecisionEmail(string $type, QuoteRequest $request, Quotation $quotation): void
    {
        try {
            $error = $this->emailSender->send($type, $request, $quotation);
        } catch (\Throwable $exception) {
            $this->logger->error('Quote request decision email failed: ' . $exception->getMessage());
            return;
        }

        if ($error !== '') {
            $this->statusLogger->audit(
                (int)$request->getId(),
                (int)$quotation->getId(),
                'email_failed',
                StatusHistory::ACTOR_SYSTEM,
                null,
                'email',
                null,
                $error
            );
        }
    }
}
