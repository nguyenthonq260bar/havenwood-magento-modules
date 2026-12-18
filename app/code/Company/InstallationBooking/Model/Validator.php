<?php
/**
 * Server side validation of the requested installation date/slot/phone.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;

class Validator
{
    /**
     * @param Config $config
     * @param TimezoneInterface $timezone
     */
    public function __construct(
        private readonly Config $config,
        private readonly TimezoneInterface $timezone
    ) {
    }

    /**
     * @param int|null $storeId
     * @return string
     */
    public function getMinDate(?int $storeId = null): string
    {
        $today = $this->timezone->date();
        $minDate = (clone $today)->modify('+' . $this->config->getMinAdvanceDays($storeId) . ' days');

        return $minDate->format('Y-m-d');
    }

    /**
     * @param string $date
     * @param string $slot
     * @param int|null $storeId
     * @return void
     * @throws LocalizedException
     */
    public function validateDateAndSlot(string $date, string $slot, ?int $storeId = null): void
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date) {
            throw new LocalizedException(__('Please choose a valid installation date.'));
        }

        $minDate = $this->getMinDate($storeId);
        if ($date < $minDate) {
            throw new LocalizedException(
                __('The installation date must be on or after %1.', $minDate)
            );
        }

        $workingDays = $this->config->getWorkingDays($storeId);
        if ($workingDays && !in_array((int)$parsed->format('N'), $workingDays, true)) {
            throw new LocalizedException(__('Installation is not available on the selected date.'));
        }

        if (in_array($date, $this->config->getHolidays($storeId), true)) {
            throw new LocalizedException(__('Installation is not available on the selected date.'));
        }

        if (!in_array($slot, $this->config->getTimeSlots($storeId), true)) {
            throw new LocalizedException(__('Please choose a valid installation time slot.'));
        }
    }

    /**
     * Dịch vụ lắp đặt là tuỳ chọn: nếu khách không nhập gì thì bỏ qua,
     * nhưng đã nhập thì phải đầy đủ và hợp lệ. Ở chế độ bắt buộc
     * (require_install_option = Yes) thì bắt buộc phải có lịch.
     *
     * @param string $date
     * @param string $slot
     * @param string $phone
     * @param bool $required
     * @param int|null $storeId
     * @return void
     * @throws LocalizedException
     */
    public function validateSelection(
        string $date,
        string $slot,
        string $phone,
        bool $required,
        ?int $storeId = null
    ): void {
        if ($date === '' && $slot === '') {
            if ($required) {
                throw new LocalizedException(
                    __('Please choose an installation date and time slot before continuing.')
                );
            }

            return;
        }

        if ($date === '' || $slot === '') {
            throw new LocalizedException(
                __('Please choose both an installation date and a time slot.')
            );
        }

        $this->validateDateAndSlot($date, $slot, $storeId);
        $this->validatePhone($phone);
    }

    /**
     * @param string $phone
     * @return void
     * @throws LocalizedException
     */
    public function validatePhone(string $phone): void
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) < 8 || strlen($digits) > 15) {
            throw new LocalizedException(__('Please enter a valid contact phone number.'));
        }
    }
}
