<?php
/**
 * Business logic for installation bookings.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Model;

use Company\InstallationBooking\Api\BookingRepositoryInterface;
use Company\InstallationBooking\Model\Email\Sender;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use Magento\Sales\Api\Data\OrderAddressInterface;
use Magento\Sales\Api\Data\OrderInterface;

class BookingManager
{
    /**
     * @param BookingRepositoryInterface $bookingRepository
     * @param BookingFactory $bookingFactory
     * @param BookingStateMachine $stateMachine
     * @param HistoryWriter $historyWriter
     * @param QuoteDataRepository $quoteDataRepository
     * @param Eligibility $eligibility
     * @param Config $config
     * @param Validator $validator
     * @param Sender $emailSender
     */
    public function __construct(
        private readonly BookingRepositoryInterface $bookingRepository,
        private readonly BookingFactory $bookingFactory,
        private readonly BookingStateMachine $stateMachine,
        private readonly HistoryWriter $historyWriter,
        private readonly QuoteDataRepository $quoteDataRepository,
        private readonly Eligibility $eligibility,
        private readonly Config $config,
        private readonly Validator $validator,
        private readonly Sender $emailSender
    ) {
    }

    /**
     * Create the booking right after the order was placed.
     *
     * @param Quote $quote
     * @param OrderInterface $order
     * @return Booking|null
     */
    public function createFromQuote(Quote $quote, OrderInterface $order): ?Booking
    {
        $orderId = (int)$order->getEntityId();
        if ($orderId <= 0 || !$this->config->isEnabled((int)$quote->getStoreId())) {
            return null;
        }

        if (!$this->eligibility->isAvailableForQuote($quote)) {
            $this->quoteDataRepository->deleteForQuote((int)$quote->getId());
            return null;
        }

        $existing = $this->bookingRepository->getByOrderId($orderId);
        if ($existing) {
            return $existing;
        }

        $quoteData = $this->quoteDataRepository->getByQuoteId((int)$quote->getId());
        $hasSelection = $quoteData
            && ((string)$quoteData->getData('installation_date') !== '' || (string)$quoteData->getData('time_slot') !== '');

        // Dịch vụ tuỳ chọn: khách không đặt lịch thì không tạo booking.
        if (!$hasSelection && !$this->config->isInstallOptionRequired()) {
            return null;
        }

        $booking = $this->bookingFactory->create();
        $booking->setData([
            'order_id' => $orderId,
            'order_increment_id' => (string)$order->getIncrementId(),
            'customer_id' => $order->getCustomerIsGuest() ? null : ((int)$order->getCustomerId() ?: null),
            'customer_email' => (string)$order->getCustomerEmail(),
            'customer_name' => trim($order->getCustomerFirstname() . ' ' . $order->getCustomerLastname()),
            'installation_date' => $quoteData?->getData('installation_date') ?: null,
            'time_slot' => $quoteData?->getData('time_slot') ?: null,
            'installation_address' => $this->formatAddress(
                $order->getShippingAddress() ?: $order->getBillingAddress()
            ),
            'contact_phone' => $quoteData?->getData('contact_phone') ?: (string)$order->getShippingAddress()?->getTelephone(),
            'note' => $quoteData?->getData('note') ?: null,
            'status' => Booking::STATUS_PENDING,
        ]);

        try {
            $this->bookingRepository->save($booking);
        } catch (\Throwable $exception) {
            // Race: request/callback khác vừa tạo booking (order_id UNIQUE).
            $concurrent = $this->bookingRepository->getByOrderId($orderId);
            if ($concurrent) {
                return $concurrent;
            }

            throw $exception;
        }

        $this->historyWriter->log(
            (int)$booking->getId(),
            'created',
            null,
            Booking::STATUS_PENDING,
            'Booking created after order placement'
        );
        $this->quoteDataRepository->deleteForQuote((int)$quote->getId());

        return $booking;
    }

    /**
     * @param int $bookingId
     * @param string $toStatus
     * @param string|null $reason
     * @param int|null $adminUserId
     * @param bool $notify
     * @return Booking
     * @throws LocalizedException
     */
    public function changeStatus(
        int $bookingId,
        string $toStatus,
        ?string $reason = null,
        ?int $adminUserId = null,
        bool $notify = true
    ): Booking {
        $booking = $this->bookingRepository->getById($bookingId);
        $fromStatus = (string)$booking->getData('status');

        $this->stateMachine->assertCanTransit($fromStatus, $toStatus);

        $booking->setData('status', $toStatus);
        $this->bookingRepository->save($booking);
        $this->historyWriter->log($bookingId, 'status_changed', $fromStatus, $toStatus, $reason, $adminUserId);

        if ($notify) {
            $this->emailSender->sendStatusUpdate($booking, $fromStatus, $toStatus);
        }

        return $booking;
    }

    /**
     * @param int $bookingId
     * @param string $date
     * @param string $slot
     * @param string|null $reason
     * @param int|null $adminUserId
     * @param bool $notify
     * @return Booking
     * @throws LocalizedException
     */
    public function reschedule(
        int $bookingId,
        string $date,
        string $slot,
        ?string $reason = null,
        ?int $adminUserId = null,
        bool $notify = true
    ): Booking {
        $booking = $this->bookingRepository->getById($bookingId);
        $status = (string)$booking->getData('status');

        if (in_array($status, [Booking::STATUS_CANCELLED, Booking::STATUS_COMPLETED], true)) {
            throw new LocalizedException(__('A %1 booking cannot be rescheduled.', $status));
        }

        $this->validator->validateDateAndSlot($date, $slot);

        $oldValue = $this->encodeSchedule($booking);
        $booking->setData('installation_date', $date);
        $booking->setData('time_slot', $slot);
        $this->bookingRepository->save($booking);

        $this->historyWriter->log(
            $bookingId,
            'rescheduled',
            $oldValue,
            $this->encodeSchedule($booking),
            $reason,
            $adminUserId
        );

        if ($notify) {
            $this->emailSender->sendStatusUpdate($booking, $status, $status);
        }

        return $booking;
    }

    /**
     * Update the admin editable fields (phone, customer note, admin note).
     *
     * @param int $bookingId
     * @param string|null $phone
     * @param string|null $note
     * @param string|null $adminNote
     * @param int|null $adminUserId
     * @return Booking
     */
    public function updateDetails(
        int $bookingId,
        ?string $phone,
        ?string $note,
        ?string $adminNote,
        ?int $adminUserId = null
    ): Booking {
        $booking = $this->bookingRepository->getById($bookingId);
        $booking->setData('contact_phone', $phone ?: null);
        $booking->setData('note', $note ?: null);
        $booking->setData('admin_note', $adminNote ?: null);
        $this->bookingRepository->save($booking);

        $this->historyWriter->log(
            $bookingId,
            'details_updated',
            null,
            null,
            'Admin updated contact phone / notes',
            $adminUserId
        );

        return $booking;
    }

    /**
     * Sync booking status when the Magento order is cancelled.
     *
     * @param int $orderId
     * @param string $reason
     * @return void
     */
    public function cancelByOrder(int $orderId, string $reason): void
    {
        $booking = $this->bookingRepository->getByOrderId($orderId);
        if (!$booking) {
            return;
        }

        $status = (string)$booking->getData('status');
        if (in_array($status, [Booking::STATUS_CANCELLED, Booking::STATUS_COMPLETED], true)) {
            return;
        }

        $this->changeStatus((int)$booking->getId(), Booking::STATUS_CANCELLED, $reason);
    }

    /**
     * @param Booking $booking
     * @return string
     */
    private function encodeSchedule(Booking $booking): string
    {
        return (string)json_encode([
            'installation_date' => (string)$booking->getData('installation_date'),
            'time_slot' => (string)$booking->getData('time_slot'),
        ]);
    }

    /**
     * @param OrderAddressInterface|null $address
     * @return string|null
     */
    private function formatAddress(?OrderAddressInterface $address): ?string
    {
        if (!$address) {
            return null;
        }

        $lines = [];
        $name = trim((string)$address->getFirstname() . ' ' . (string)$address->getLastname());
        if ($name !== '') {
            $lines[] = $name;
        }

        $street = $address->getStreet();
        if (is_array($street)) {
            foreach ($street as $streetLine) {
                $streetLine = trim((string)$streetLine);
                if ($streetLine !== '') {
                    $lines[] = $streetLine;
                }
            }
        } elseif (trim((string)$street) !== '') {
            $lines[] = trim((string)$street);
        }

        $cityLine = trim(implode(', ', array_filter([
            (string)$address->getCity(),
            (string)$address->getRegion(),
            (string)$address->getPostcode(),
        ])));
        if ($cityLine !== '') {
            $lines[] = $cityLine;
        }

        if ((string)$address->getCountryId() !== '') {
            $lines[] = (string)$address->getCountryId();
        }

        return $lines ? implode("\n", $lines) : null;
    }
}
