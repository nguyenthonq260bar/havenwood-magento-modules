<?php
/**
 * Saves admin edits (reschedule and/or contact details).
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Controller\Adminhtml\Booking;

use Company\InstallationBooking\Api\BookingRepositoryInterface;
use Company\InstallationBooking\Model\BookingManager;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Company_InstallationBooking::booking_manage';

    /**
     * @param Context $context
     * @param BookingRepositoryInterface $bookingRepository
     * @param BookingManager $bookingManager
     * @param AuthSession $authSession
     */
    public function __construct(
        Context $context,
        private readonly BookingRepositoryInterface $bookingRepository,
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

        if (!$bookingId || !$this->getRequest()->isPost()) {
            $this->messageManager->addErrorMessage(__('Invalid installation booking.'));
            return $redirect->setPath('*/*/index');
        }

        $date = trim((string)$this->getRequest()->getParam('installation_date', ''));
        $slot = trim((string)$this->getRequest()->getParam('time_slot', ''));
        $phone = trim((string)$this->getRequest()->getParam('contact_phone', ''));
        $note = trim((string)$this->getRequest()->getParam('note', ''));
        $adminNote = trim((string)$this->getRequest()->getParam('admin_note', ''));
        $reason = trim((string)$this->getRequest()->getParam('reason', ''));

        try {
            $booking = $this->bookingRepository->getById($bookingId);
            $currentDate = (string)$booking->getData('installation_date');
            $currentSlot = (string)$booking->getData('time_slot');

            if ($date !== '' && $slot !== '' && ($date !== $currentDate || $slot !== $currentSlot)) {
                $this->bookingManager->reschedule(
                    $bookingId,
                    $date,
                    $slot,
                    $reason !== '' ? $reason : null,
                    $this->getAdminUserId()
                );
            }

            $this->bookingManager->updateDetails(
                $bookingId,
                $phone,
                $note,
                $adminNote,
                $this->getAdminUserId()
            );

            $this->messageManager->addSuccessMessage(__('The installation booking has been updated.'));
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
