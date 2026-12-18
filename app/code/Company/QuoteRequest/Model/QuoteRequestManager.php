<?php
/**
 * Quote request lifecycle operations.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model;

use Company\QuoteRequest\Api\QuoteRequestRepositoryInterface;
use Company\QuoteRequest\Model\Email\Sender;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class QuoteRequestManager
{
    /**
     * @param QuoteRequestRepositoryInterface $requestRepository
     * @param QuoteRequestFactory $requestFactory
     * @param QuoteRequestItemFactory $itemFactory
     * @param QuoteRequestAssignmentFactory $assignmentFactory
     * @param QuoteRequestNoteFactory $noteFactory
     * @param QuoteRequestAttachmentFactory $attachmentFactory
     * @param AttachmentStorage $attachmentStorage
     * @param TokenService $tokenService
     * @param RequestStateMachine $stateMachine
     * @param StatusLogger $statusLogger
     * @param Sender $emailSender
     * @param Config $config
     * @param StoreManagerInterface $storeManager
     * @param ScopeConfigInterface $scopeConfig
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly QuoteRequestRepositoryInterface $requestRepository,
        private readonly QuoteRequestFactory $requestFactory,
        private readonly QuoteRequestItemFactory $itemFactory,
        private readonly QuoteRequestAssignmentFactory $assignmentFactory,
        private readonly QuoteRequestNoteFactory $noteFactory,
        private readonly QuoteRequestAttachmentFactory $attachmentFactory,
        private readonly AttachmentStorage $attachmentStorage,
        private readonly TokenService $tokenService,
        private readonly RequestStateMachine $stateMachine,
        private readonly StatusLogger $statusLogger,
        private readonly Sender $emailSender,
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Create a new quote request with items and attachments.
     *
     * @param array<string, mixed> $data
     * @param array<int, array<string, mixed>> $items
     * @param array<int, array<string, mixed>> $files
     * @param int|null $customerId
     * @param int $storeId
     * @return array{request: QuoteRequest, token: string}
     * @throws LocalizedException
     */
    public function create(array $data, array $items, array $files, ?int $customerId, int $storeId): array
    {
        if ($items === []) {
            throw new LocalizedException(__('Please add at least one product to the request.'));
        }

        $request = $this->requestFactory->create();
        $request->setData([
            'request_number' => $this->generateRequestNumber(),
            'store_id' => $storeId,
            'customer_id' => $customerId,
            'is_guest' => $customerId === null ? 1 : 0,
            'customer_name' => (string)$data['customer_name'],
            'customer_email' => (string)$data['customer_email'],
            'customer_phone' => (string)$data['customer_phone'],
            'customer_note' => (string)$data['customer_note'],
            'status' => QuoteRequest::STATUS_NEW,
        ]);

        $token = $this->tokenService->issue($request, $storeId);
        $this->requestRepository->save($request);

        foreach ($items as $itemData) {
            $item = $this->itemFactory->create();
            $item->setData(array_merge($itemData, ['request_id' => (int)$request->getId()]));
            $item->save();
        }

        $attachmentRows = $this->attachmentStorage->saveAll($files, (int)$request->getId(), $storeId);
        foreach ($attachmentRows as $row) {
            $attachment = $this->attachmentFactory->create();
            $attachment->setData(array_merge($row, ['request_id' => (int)$request->getId()]));
            $attachment->save();
        }

        $this->statusLogger->audit(
            (int)$request->getId(),
            null,
            'request_created',
            StatusHistory::ACTOR_CUSTOMER,
            $customerId,
            (string)$data['customer_email'],
            null,
            (string)$request->getData('request_number')
        );

        $error = $this->emailSender->send(
            'request_received',
            $request,
            null,
            $this->buildAccessUrl($request, $token, $storeId)
        );
        if ($error !== '') {
            $this->statusLogger->audit(
                (int)$request->getId(),
                null,
                'email_failed',
                StatusHistory::ACTOR_SYSTEM,
                null,
                'email',
                null,
                $error
            );
        }

        return ['request' => $request, 'token' => $token];
    }

    /**
     * Change the request status (state machine enforced).
     *
     * @param int $requestId
     * @param string $toStatus
     * @param string $actorType
     * @param int|null $actorId
     * @param string|null $actorName
     * @param string|null $comment
     * @param string|null $ip
     * @return QuoteRequest
     * @throws LocalizedException
     */
    public function changeStatus(
        int $requestId,
        string $toStatus,
        string $actorType,
        ?int $actorId = null,
        ?string $actorName = null,
        ?string $comment = null,
        ?string $ip = null
    ): QuoteRequest {
        $request = $this->requestRepository->getById($requestId);
        $from = (string)$request->getData('status');
        $this->stateMachine->assertCanTransit($from, $toStatus);

        $request->setData('status', $toStatus);
        $this->requestRepository->save($request);
        $this->statusLogger->requestTransition($request, $from, $toStatus, $actorType, $actorId, $actorName, $comment, $ip);

        return $request;
    }

    /**
     * Assign (or unassign) the primary staff member.
     *
     * @param int $requestId
     * @param int|null $adminUserId
     * @param string|null $adminUserName
     * @param int|null $assignedBy
     * @param string|null $assignedByName
     * @return void
     * @throws LocalizedException
     */
    public function assign(
        int $requestId,
        ?int $adminUserId,
        ?string $adminUserName,
        ?int $assignedBy,
        ?string $assignedByName
    ): void {
        $request = $this->requestRepository->getById($requestId);
        $previous = (string)$request->getData('assigned_admin_user_id');

        $request->setData('assigned_admin_user_id', $adminUserId);
        $this->requestRepository->save($request);

        $collection = $this->assignmentFactory->create()->getCollection()
            ->addFieldToFilter('request_id', $requestId)
            ->setPageSize(1);
        $assignment = $collection->getFirstItem();
        if (!$assignment->getId()) {
            $assignment = $this->assignmentFactory->create();
        }

        if ($adminUserId === null) {
            if ($assignment->getId()) {
                $assignment->delete();
            }
        } else {
            /* setData(array) replaces the whole data array on AbstractModel, so the
               owning request_id must be part of the same call. */
            $assignment->setData([
                'request_id' => $requestId,
                'admin_user_id' => $adminUserId,
                'admin_user_name' => $adminUserName,
                'assigned_by_admin_user_id' => $assignedBy,
            ]);
            $assignment->save();
        }

        $this->statusLogger->audit(
            $requestId,
            null,
            'assignment_changed',
            StatusHistory::ACTOR_ADMIN,
            $assignedBy,
            $assignedByName,
            $previous,
            $adminUserId !== null ? (string)$adminUserId : null
        );
    }

    /**
     * Add an internal note (never exposed to customers).
     *
     * @param int $requestId
     * @param string $note
     * @param int|null $adminUserId
     * @param string|null $adminUserName
     * @return void
     * @throws LocalizedException
     */
    public function addNote(int $requestId, string $note, ?int $adminUserId, ?string $adminUserName): void
    {
        $note = trim($note);
        if ($note === '') {
            throw new LocalizedException(__('The internal note cannot be empty.'));
        }

        $this->requestRepository->getById($requestId);

        $model = $this->noteFactory->create();
        $model->setData([
            'request_id' => $requestId,
            'admin_user_id' => $adminUserId,
            'admin_user_name' => $adminUserName,
            'note' => $note,
        ]);
        $model->save();

        $this->statusLogger->audit(
            $requestId,
            null,
            'internal_note_added',
            StatusHistory::ACTOR_ADMIN,
            $adminUserId,
            $adminUserName
        );
    }

    /**
     * Store the revised (post-survey) specification of an item without
     * touching the original customer specification.
     *
     * @param int $itemId
     * @param array<string, mixed> $specification
     * @param int|null $adminUserId
     * @param string|null $adminUserName
     * @return void
     * @throws LocalizedException
     */
    public function reviseItem(int $itemId, array $specification, ?int $adminUserId, ?string $adminUserName): void
    {
        $item = $this->itemFactory->create()->load($itemId);
        if (!$item->getId()) {
            throw new LocalizedException(__('The request item does not exist.'));
        }

        $old = (string)$item->getData('spec_revised');
        $item->setData('spec_revised', json_encode($specification));
        $item->save();

        $this->statusLogger->audit(
            (int)$item->getData('request_id'),
            null,
            'specification_revised',
            StatusHistory::ACTOR_ADMIN,
            $adminUserId,
            $adminUserName,
            $old,
            (string)$item->getData('spec_revised')
        );
    }

    /**
     * Build the secure guest access URL for a plain token.
     *
     * @param QuoteRequest $request
     * @param string $token
     * @param int|null $storeId
     * @return string
     */
    public function buildAccessUrl(QuoteRequest $request, string $token, ?int $storeId = null): string
    {
        $storeId = $storeId ?? (int)$request->getData('store_id');

        try {
            $baseUrl = $this->storeManager->getStore($storeId)->getBaseUrl(UrlInterface::URL_TYPE_LINK);
        } catch (\Throwable $exception) {
            $baseUrl = (string)$this->scopeConfig->getValue('web/unsecure/base_url');
        }

        return rtrim($baseUrl, '/') . '/quoterequest/guest/view/token/' . rawurlencode($token);
    }

    /**
     * @return string
     */
    private function generateRequestNumber(): string
    {
        return 'QR-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }
}
