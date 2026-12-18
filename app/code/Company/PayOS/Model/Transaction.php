<?php
declare(strict_types=1);

namespace Company\PayOS\Model;

use Magento\Framework\Model\AbstractModel;

/**
 * payOS transaction (1 dòng / 1 lần tạo payment link).
 *
 * @method int getTransactionId()
 * @method int getOrderId()
 * @method string getOrderIncrementId()
 * @method int getOrderCode()
 * @method string|null getPaymentLinkId()
 * @method int getAmount()
 * @method string getCurrency()
 * @method string|null getCheckoutUrl()
 * @method string getStatus()
 * @method int getAttempt()
 * @method float|null getVndRate()
 * @method string getCreatedAt()
 * @method string getUpdatedAt()
 */
class Transaction extends AbstractModel
{
    /**
     * Trạng thái nội bộ:
     *  - PENDING/PROCESSING/PAID/CANCELLED: theo tài liệu payOS.
     *  - FAILED: API tạo link từ chối dứt điểm (chưa có link) — được phép tạo attempt mới.
     */
    public const STATUS_PENDING = 'PENDING';
    public const STATUS_PAID = 'PAID';
    public const STATUS_PROCESSING = 'PROCESSING';
    public const STATUS_CANCELLED = 'CANCELLED';
    public const STATUS_FAILED = 'FAILED';

    /**
     * @return void
     */
    protected function _construct()
    {
        $this->_init(ResourceModel\Transaction::class);
    }
}
