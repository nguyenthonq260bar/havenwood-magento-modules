<?php
/**
 * Quotation (versioned quotation of a quote request).
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model;

use Company\QuoteRequest\Model\ResourceModel\Quotation as QuotationResource;
use Magento\Framework\Model\AbstractModel;

class Quotation extends AbstractModel
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_SENT = 'sent';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_SUPERSEDED = 'superseded';

    public const EMAIL_PENDING = 'pending';
    public const EMAIL_SENT = 'sent';
    public const EMAIL_FAILED = 'failed';

    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(QuotationResource::class);
    }

    /**
     * @return string
     */
    public function getStatusLabel(): string
    {
        return self::getStatusLabels()[$this->getData('status')] ?? (string)$this->getData('status');
    }

    /**
     * Sent quotations are immutable.
     *
     * @return bool
     */
    public function isEditable(): bool
    {
        return $this->getData('status') === self::STATUS_DRAFT;
    }

    /**
     * @return array<string, string>
     */
    public static function getStatusLabels(): array
    {
        return [
            self::STATUS_DRAFT => (string)__('Draft'),
            self::STATUS_SENT => (string)__('Sent'),
            self::STATUS_ACCEPTED => (string)__('Accepted'),
            self::STATUS_REJECTED => (string)__('Rejected'),
            self::STATUS_EXPIRED => (string)__('Expired'),
            self::STATUS_SUPERSEDED => (string)__('Superseded'),
        ];
    }
}
