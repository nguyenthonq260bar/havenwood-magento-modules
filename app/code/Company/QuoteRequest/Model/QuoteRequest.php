<?php
/**
 * Quote request model.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model;

use Company\QuoteRequest\Model\ResourceModel\QuoteRequest as QuoteRequestResource;
use Magento\Framework\Model\AbstractModel;

class QuoteRequest extends AbstractModel
{
    public const STATUS_NEW = 'new';
    public const STATUS_IN_REVIEW = 'in_review';
    public const STATUS_QUOTED = 'quoted';
    public const STATUS_NEGOTIATING = 'negotiating';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_CLOSED = 'closed';
    public const STATUS_EXPIRED = 'expired';

    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(QuoteRequestResource::class);
    }

    /**
     * @return string
     */
    public function getStatusLabel(): string
    {
        return self::getStatusLabels()[$this->getData('status')] ?? (string)$this->getData('status');
    }

    /**
     * @return array<string, string>
     */
    public static function getStatusLabels(): array
    {
        return [
            self::STATUS_NEW => (string)__('New'),
            self::STATUS_IN_REVIEW => (string)__('In Review'),
            self::STATUS_QUOTED => (string)__('Quoted'),
            self::STATUS_NEGOTIATING => (string)__('Negotiating'),
            self::STATUS_ACCEPTED => (string)__('Accepted'),
            self::STATUS_CLOSED => (string)__('Closed'),
            self::STATUS_EXPIRED => (string)__('Expired'),
        ];
    }
}
