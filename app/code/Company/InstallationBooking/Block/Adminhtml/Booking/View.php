<?php
/**
 * Admin booking detail block.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Block\Adminhtml\Booking;

use Company\InstallationBooking\Api\BookingRepositoryInterface;
use Company\InstallationBooking\Model\Booking as BookingModel;
use Company\InstallationBooking\Model\Config;
use Company\InstallationBooking\Model\ResourceModel\History\CollectionFactory as HistoryCollectionFactory;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\View\Element\Template;

class View extends Template
{
    /**
     * @var BookingModel|null
     */
    private ?BookingModel $booking = null;

    /**
     * @param Template\Context $context
     * @param BookingRepositoryInterface $bookingRepository
     * @param HistoryCollectionFactory $historyCollectionFactory
     * @param Config $config
     * @param FormKey $formKey
     * @param array<string, mixed> $data
     */
    public function __construct(
        Template\Context $context,
        private readonly BookingRepositoryInterface $bookingRepository,
        private readonly HistoryCollectionFactory $historyCollectionFactory,
        private readonly Config $config,
        private readonly FormKey $formKey,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->_template = 'Company_InstallationBooking::booking/view.phtml';
    }

    /**
     * @return BookingModel
     */
    public function getBooking(): BookingModel
    {
        if ($this->booking === null) {
            $this->booking = $this->bookingRepository->getById(
                (int)$this->getRequest()->getParam('booking_id')
            );
        }

        return $this->booking;
    }

    /**
     * @return string
     */
    public function getFormKey(): string
    {
        return $this->formKey->getFormKey();
    }

    /**
     * @return string
     */
    public function getSaveUrl(): string
    {
        return $this->getUrl('installationbooking/booking/save');
    }

    /**
     * @return string
     */
    public function getStatusUrl(): string
    {
        return $this->getUrl('installationbooking/booking/status');
    }

    /**
     * @return string
     */
    public function getBackUrl(): string
    {
        return $this->getUrl('installationbooking/booking/index');
    }

    /**
     * @return string
     */
    public function getOrderUrl(): string
    {
        return $this->getUrl('sales/order/view', ['order_id' => (int)$this->getBooking()->getData('order_id')]);
    }

    /**
     * @return string[]
     */
    public function getTimeSlots(): array
    {
        return $this->config->getTimeSlots();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getHistory(): array
    {
        $collection = $this->historyCollectionFactory->create();
        $collection->addFieldToFilter('booking_id', (int)$this->getBooking()->getId())
            ->setOrder('history_id', 'DESC');

        $rows = [];
        foreach ($collection as $entry) {
            $rows[] = [
                'action' => (string)$entry->getData('action'),
                'old_value' => (string)$entry->getData('old_value'),
                'new_value' => (string)$entry->getData('new_value'),
                'reason' => (string)$entry->getData('reason'),
                'admin_user_id' => (string)$entry->getData('admin_user_id'),
                'created_at' => (string)$entry->getData('created_at'),
            ];
        }

        return $rows;
    }

    /**
     * @param string $status
     * @return bool
     */
    public function canConfirm(string $status): bool
    {
        return $status === BookingModel::STATUS_PENDING;
    }

    /**
     * @param string $status
     * @return bool
     */
    public function canComplete(string $status): bool
    {
        return $status === BookingModel::STATUS_CONFIRMED;
    }

    /**
     * @param string $status
     * @return bool
     */
    public function canCancel(string $status): bool
    {
        return in_array($status, [BookingModel::STATUS_PENDING, BookingModel::STATUS_CONFIRMED], true);
    }
}
