<?php
/**
 * Admin quote request detail block.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Block\Adminhtml\Request;

use Company\QuoteRequest\Api\QuotationRepositoryInterface;
use Company\QuoteRequest\Model\Money;
use Company\QuoteRequest\Model\QuoteRequest;
use Company\QuoteRequest\Model\QuoteRequestAssignmentFactory;
use Company\QuoteRequest\Model\QuoteRequestAttachmentFactory;
use Company\QuoteRequest\Model\QuoteRequestItemFactory;
use Company\QuoteRequest\Model\QuoteRequestNoteFactory;
use Company\QuoteRequest\Model\Source\AdminUsers;
use Company\QuoteRequest\Model\StatusHistory;
use Company\QuoteRequest\Model\StatusHistoryFactory;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Data\Form\FormKey;

class View extends Template
{
    /**
     * @param Context $context
     * @param QuoteRequestItemFactory $itemFactory
     * @param QuoteRequestAttachmentFactory $attachmentFactory
     * @param QuoteRequestNoteFactory $noteFactory
     * @param StatusHistoryFactory $historyFactory
     * @param QuoteRequestAssignmentFactory $assignmentFactory
     * @param QuotationRepositoryInterface $quotationRepository
     * @param AdminUsers $adminUsersSource
     * @param FormKey $formKeyGenerator
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly QuoteRequestItemFactory $itemFactory,
        private readonly QuoteRequestAttachmentFactory $attachmentFactory,
        private readonly QuoteRequestNoteFactory $noteFactory,
        private readonly StatusHistoryFactory $historyFactory,
        private readonly QuoteRequestAssignmentFactory $assignmentFactory,
        private readonly QuotationRepositoryInterface $quotationRepository,
        private readonly AdminUsers $adminUsersSource,
        private readonly FormKey $formKeyGenerator,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @return QuoteRequest|null
     */
    public function getQuoteRequest(): ?QuoteRequest
    {
        $request = $this->getData('quote_request');

        return $request instanceof QuoteRequest ? $request : null;
    }

    /**
     * @return array<int, \Company\QuoteRequest\Model\QuoteRequestItem>
     */
    public function getItems(): array
    {
        $request = $this->getQuoteRequest();
        if (!$request) {
            return [];
        }

        return array_values($this->itemFactory->create()->getCollection()
            ->addFieldToFilter('request_id', (int)$request->getId())
            ->setOrder('item_id', 'ASC')
            ->getItems());
    }

    /**
     * @return array<int, \Company\QuoteRequest\Model\QuoteRequestAttachment>
     */
    public function getAttachments(): array
    {
        $request = $this->getQuoteRequest();
        if (!$request) {
            return [];
        }

        return array_values($this->attachmentFactory->create()->getCollection()
            ->addFieldToFilter('request_id', (int)$request->getId())
            ->getItems());
    }

    /**
     * @return array<int, \Company\QuoteRequest\Model\QuoteRequestNote>
     */
    public function getNotes(): array
    {
        $request = $this->getQuoteRequest();
        if (!$request) {
            return [];
        }

        return array_values($this->noteFactory->create()->getCollection()
            ->addFieldToFilter('request_id', (int)$request->getId())
            ->setOrder('created_at', 'DESC')
            ->getItems());
    }

    /**
     * @return array<int, \Company\QuoteRequest\Model\StatusHistory>
     */
    public function getHistory(): array
    {
        $request = $this->getQuoteRequest();
        if (!$request) {
            return [];
        }

        return array_values($this->historyFactory->create()->getCollection()
            ->addFieldToFilter('request_id', (int)$request->getId())
            ->setOrder('created_at', 'DESC')
            ->getItems());
    }

    /**
     * @return \Company\QuoteRequest\Model\QuoteRequestAssignment|null
     */
    public function getAssignment(): ?\Company\QuoteRequest\Model\QuoteRequestAssignment
    {
        $request = $this->getQuoteRequest();
        if (!$request) {
            return null;
        }

        $assignment = $this->assignmentFactory->create()->getCollection()
            ->addFieldToFilter('request_id', (int)$request->getId())
            ->setPageSize(1)
            ->getFirstItem();

        return $assignment->getId() ? $assignment : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAdminUserOptions(): array
    {
        return $this->adminUsersSource->toOptionArray();
    }

    /**
     * @return array<int, \Company\QuoteRequest\Model\Quotation>
     */
    public function getQuotations(): array
    {
        $request = $this->getQuoteRequest();

        return $request ? $this->quotationRepository->getListByRequestId((int)$request->getId()) : [];
    }

    /**
     * @return string
     */
    public function getFormKey(): string
    {
        return (string)$this->formKeyGenerator->getFormKey();
    }

    /**
     * @param mixed $amount
     * @return string
     */
    public function formatMoney($amount): string
    {
        return number_format(Money::fromDb($amount), 0, ',', '.') . ' ₫';
    }

    /**
     * @param int $attachmentId
     * @return string
     */
    public function getAttachmentUrl(int $attachmentId): string
    {
        return $this->getUrl('quoterequest/request/attachment', ['attachment_id' => $attachmentId]);
    }

    /**
     * @param int $requestId
     * @return string
     */
    public function getNewQuotationUrl(int $requestId): string
    {
        return $this->getUrl('quoterequest/quotation/new', ['request_id' => $requestId]);
    }

    /**
     * @param string $actorType
     * @return string
     */
    public function getActorLabel(string $actorType): string
    {
        return match ($actorType) {
            StatusHistory::ACTOR_ADMIN => (string)__('Admin'),
            StatusHistory::ACTOR_CUSTOMER => (string)__('Customer'),
            default => (string)__('System'),
        };
    }
}
