<?php
/**
 * Installation booking detail page.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Controller\Adminhtml\Booking;

use Company\InstallationBooking\Api\BookingRepositoryInterface;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Result\PageFactory;

class View extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Company_InstallationBooking::booking';

    /**
     * @param Context $context
     * @param PageFactory $resultPageFactory
     * @param BookingRepositoryInterface $bookingRepository
     */
    public function __construct(
        Context $context,
        private readonly PageFactory $resultPageFactory,
        private readonly BookingRepositoryInterface $bookingRepository
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        $bookingId = (int)$this->getRequest()->getParam('booking_id');

        try {
            $booking = $this->bookingRepository->getById($bookingId);
        } catch (NoSuchEntityException $exception) {
            $this->messageManager->addErrorMessage(__('This installation booking no longer exists.'));
            return $this->resultRedirectFactory->create()->setPath('*/*/index');
        }

        $resultPage = $this->resultPageFactory->create();
        $resultPage->setActiveMenu('Company_InstallationBooking::booking');
        $resultPage->getConfig()->getTitle()->prepend(
            __('Installation Booking #%1 (Order #%2)', $booking->getId(), $booking->getData('order_increment_id'))
        );

        return $resultPage;
    }
}
