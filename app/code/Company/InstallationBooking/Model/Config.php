<?php
/**
 * Module configuration reader.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Config
{
    private const XML_PATH_ENABLED = 'installation_booking/general/enabled';
    private const XML_PATH_TIME_SLOTS = 'installation_booking/general/time_slots';
    private const XML_PATH_MIN_ADVANCE_DAYS = 'installation_booking/general/min_advance_days';
    private const XML_PATH_WORKING_DAYS = 'installation_booking/general/working_days';
    private const XML_PATH_HOLIDAYS = 'installation_booking/general/holidays';
    private const XML_PATH_INSTALL_OPTION_SKU = 'installation_booking/general/install_option_sku';
    private const XML_PATH_REQUIRE_INSTALL_OPTION = 'installation_booking/general/require_install_option';
    private const XML_PATH_EMAIL_TEMPLATE = 'installation_booking/general/email_template';
    private const XML_PATH_EMAIL_IDENTITY = 'installation_booking/general/email_identity';

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * @param int|null $storeId
     * @return bool
     */
    public function isEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_ENABLED, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * @param int|null $storeId
     * @return string[]
     */
    public function getTimeSlots(?int $storeId = null): array
    {
        $raw = (string)$this->scopeConfig->getValue(self::XML_PATH_TIME_SLOTS, ScopeInterface::SCOPE_STORE, $storeId);

        return $this->normalizeList($raw);
    }

    /**
     * @param int|null $storeId
     * @return int
     */
    public function getMinAdvanceDays(?int $storeId = null): int
    {
        $days = (int)$this->scopeConfig->getValue(
            self::XML_PATH_MIN_ADVANCE_DAYS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return max(0, $days);
    }

    /**
     * ISO-8601 weekday numbers (1 = Monday ... 7 = Sunday).
     *
     * @param int|null $storeId
     * @return int[]
     */
    public function getWorkingDays(?int $storeId = null): array
    {
        $raw = (string)$this->scopeConfig->getValue(self::XML_PATH_WORKING_DAYS, ScopeInterface::SCOPE_STORE, $storeId);

        return array_values(array_filter(
            array_map('intval', $this->normalizeList($raw)),
            static fn (int $day): bool => $day >= 1 && $day <= 7
        ));
    }

    /**
     * @param int|null $storeId
     * @return string[]
     */
    public function getHolidays(?int $storeId = null): array
    {
        $raw = (string)$this->scopeConfig->getValue(self::XML_PATH_HOLIDAYS, ScopeInterface::SCOPE_STORE, $storeId);

        return $this->normalizeList($raw);
    }

    /**
     * Chỉ cho đặt lịch khi giỏ có product option INSTALL hay không.
     *
     * @return bool
     */
    public function isInstallOptionRequired(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_REQUIRE_INSTALL_OPTION);
    }

    /**
     * @return string
     */
    public function getInstallOptionSku(): string
    {
        $sku = trim((string)$this->scopeConfig->getValue(self::XML_PATH_INSTALL_OPTION_SKU));

        return $sku !== '' ? $sku : 'INSTALL';
    }

    /**
     * @param int|null $storeId
     * @return string
     */
    public function getEmailTemplate(?int $storeId = null): string
    {
        return (string)$this->scopeConfig->getValue(
            self::XML_PATH_EMAIL_TEMPLATE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * @param int|null $storeId
     * @return string
     */
    public function getEmailIdentity(?int $storeId = null): string
    {
        $identity = (string)$this->scopeConfig->getValue(
            self::XML_PATH_EMAIL_IDENTITY,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return $identity !== '' ? $identity : 'sales';
    }

    /**
     * Split newline/comma separated config value into a clean list.
     *
     * @param string $raw
     * @return string[]
     */
    private function normalizeList(string $raw): array
    {
        $parts = preg_split('/[\r\n,]+/', $raw) ?: [];

        return array_values(array_unique(array_filter(
            array_map('trim', $parts),
            static fn (string $value): bool => $value !== ''
        )));
    }
}
