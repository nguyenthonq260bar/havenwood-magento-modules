<?php
/**
 * payOS payment method — Bước 1.
 *
 * Chỉ khai báo phương thức thanh toán bằng Magento native payment framework.
 * Chưa gọi API payOS, chưa tạo invoice, chưa capture, chưa redirect.
 */
declare(strict_types=1);

namespace Company\PayOS\Model\Method;

use Magento\Payment\Model\Method\AbstractMethod;
use Magento\Sales\Model\Order;

class Payos extends AbstractMethod
{
    /**
     * Method code, tương ứng config payment/payos/*.
     */
    protected $_code = 'payos';

    /**
     * Không phải offline method (sau này sẽ gọi API payOS).
     */
    protected $_isOffline = false;

    /**
     * Bước 1: chỉ dùng initialize() để set trạng thái đơn, không authorize/capture.
     */
    protected $_canAuthorize = true;
    protected $_canCapture = false;
    protected $_canCapturePartial = false;
    protected $_canRefund = false;
    protected $_canRefundInvoicePartial = false;
    protected $_canVoid = false;

    /**
     * Không cho chọn phương thức này trong admin.
     */
    protected $_canUseInternal = false;

    /**
     * Cho phép chọn ở storefront.
     */
    protected $_canUseCheckout = true;

    /**
     * Bắt buộc true để Order\Payment::place() gọi initialize()
     * thay vì gọi authorize/capture.
     */
    protected $_isInitializeNeeded = true;

    /**
     * Chỉ hiển thị phương thức khi đã cấu hình đủ credentials (client id/api key/checksum key).
     * Credentials lưu bằng backend Encrypted nên chỉ cần kiểm tra non-empty.
     */
    public function isAvailable(?\Magento\Quote\Api\Data\CartInterface $quote = null)
    {
        if (!parent::isAvailable($quote)) {
            return false;
        }

        foreach (['client_id', 'api_key', 'checksum_key'] as $field) {
            if (trim((string)$this->getConfigData($field)) === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Set order state/status = pending_payment khi đặt hàng.
     *
     * @param string $paymentAction
     * @param \Magento\Framework\DataObject $stateObject
     * @return $this
     */
    public function initialize($paymentAction, $stateObject)
    {
        $stateObject->setState(Order::STATE_PENDING_PAYMENT);
        $stateObject->setStatus(Order::STATE_PENDING_PAYMENT);
        $stateObject->setIsNotified(false);

        return $this;
    }
}
