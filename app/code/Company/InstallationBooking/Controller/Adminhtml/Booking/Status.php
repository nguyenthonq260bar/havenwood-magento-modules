<?php
/**
 * Confirms / cancels / completes a booking (state machine enforced).
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Controller\Adminhtml\Booking;

use Company\InstallationBooking\Model\Booking;
use Company\InstallationBooking\Model\BookingManager;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;

class Status extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Company_InstallationBooking::booking_manage';

    private const ACTION_MAP = [
        'confirm' => Booking::STATUS_CONFIRMED,
        'cancel' => Booking::STATUS_CANCELLED,
        'complete' => Booking::STATUS_COMPLETED,
    ];

    /**
     * @param Context $context
     * @param BookingManager $bookingManager
     * @param AuthSession $authSession
     */
    public function __construct(
        Context $context,
        private readonly BookingManager $bookingManager,
        private readonly AuthSession $authSession
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        $redirect = $this->resultRedirectFactory->create();
        $bookingId = (int)$this->getRequest()->getParam('booking_id');
        $action = (string)$this->getRequest()->getParam('action');
        $reason = trim((string)$this->getRequest()->getParam('reason', ''));

        if (!$bookingId || !$this->getRequest()->isPost() || !isset(self::ACTION_MAP[$action])) {
            $this->messageManager->addErrorMessage(__('Invalid installation booking action.'));
            return $redirect->setPath('*/*/index');
        }

        try {
            $this->bookingManager->changeStatus(
                $bookingId,
                self::ACTION_MAP[$action],
                $reason !== '' ? $reason : null,
                $this->getAdminUserId()
            );
            $this->messageManager->addSuccessMessage(__('The installation booking status has been updated.'));
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        }

        return $redirect->setPath('*/*/view', ['booking_id' => $bookingId]);
    }

    /**
     * @return int|null
     */
    private function getAdminUserId(): ?int
    {
        $user = $this->authSession->getUser();

        return $user && $user->getId() ? (int)$user->getId() : null;
    }
}
