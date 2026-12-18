<?php
/**
 * Đọc cấu hình payment/payos/*.
 *
 * Credentials được lưu bằng backend Magento\Config\Model\Config\Backend\Encrypted,
 * ScopeConfig trả về chuỗi đã mã hoá -> lớp này chịu trách nhiệm decrypt.
 */
declare(strict_types=1);

namespace Company\PayOS\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;

class Config
{
    public const XML_PATH_ACTIVE = 'payment/payos/active';
    public const XML_PATH_TITLE = 'payment/payos/title';
    public const XML_PATH_CLIENT_ID = 'payment/payos/client_id';
    public const XML_PATH_API_KEY = 'payment/payos/api_key';
    public const XML_PATH_CHECKSUM_KEY = 'payment/payos/checksum_key';
    public const XML_PATH_VND_RATE = 'payment/payos/vnd_rate';

    public const XML_PATH_API_URL = 'payment/payos/api_url';
    public const XML_PATH_TIMEOUT = 'payment/payos/timeout';
    public const XML_PATH_CONNECT_TIMEOUT = 'payment/payos/connect_timeout';

    public const XML_PATH_RECONCILE_ENABLED = 'payment/payos/reconcile_enabled';
    public const XML_PATH_RECONCILE_BATCH_SIZE = 'payment/payos/reconcile_batch_size';
    public const XML_PATH_RECONCILE_MAX_ATTEMPTS = 'payment/payos/reconcile_max_attempts';
    public const XML_PATH_RECONCILE_MIN_AGE = 'payment/payos/reconcile_min_age_minutes';

    /**
     * Giá trị mặc định. Không có field trong system.xml (Step 1) nên có thể override
     * qua config path nếu sau này bổ sung field admin.
     */
    public const DEFAULT_API_URL = 'https://api-merchant.payos.vn';
    public const DEFAULT_TIMEOUT = 15;
    public const DEFAULT_CONNECT_TIMEOUT = 5;
    public const DEFAULT_RECONCILE_BATCH_SIZE = 25;
    public const DEFAULT_RECONCILE_MAX_ATTEMPTS = 10;
    public const DEFAULT_RECONCILE_MIN_AGE = 2;

    private ScopeConfigInterface $scopeConfig;

    private EncryptorInterface $encryptor;

    public function __construct(ScopeConfigInterface $scopeConfig, EncryptorInterface $encryptor)
    {
        $this->scopeConfig = $scopeConfig;
        $this->encryptor = $encryptor;
    }

    public function isActive(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_ACTIVE, ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function getTitle(?int $storeId = null): string
    {
        return (string)$this->getValue(self::XML_PATH_TITLE, $storeId);
    }

    /**
     * Đủ 3 credentials (client id/api key/checksum key) mới được coi là cấu hình xong.
     */
    public function isConfigured(?int $storeId = null): bool
    {
        foreach ([self::XML_PATH_CLIENT_ID, self::XML_PATH_API_KEY, self::XML_PATH_CHECKSUM_KEY] as $path) {
            if (trim($this->getDecryptedValue($path, $storeId)) === '') {
                return false;
            }
        }

        return true;
    }

    public function getClientId(?int $storeId = null): string
    {
        return $this->getDecryptedValue(self::XML_PATH_CLIENT_ID, $storeId);
    }

    public function getApiKey(?int $storeId = null): string
    {
        return $this->getDecryptedValue(self::XML_PATH_API_KEY, $storeId);
    }

    public function getChecksumKey(?int $storeId = null): string
    {
        return $this->getDecryptedValue(self::XML_PATH_CHECKSUM_KEY, $storeId);
    }

    /**
     * Số VND cho 1 đơn vị tiền tệ của order (VD 1 USD = 25000 VND).
     * 0 = chưa cấu hình; chỉ dùng khi order currency khác VND.
     */
    public function getVndRate(?int $storeId = null): float
    {
        return (float)$this->getValue(self::XML_PATH_VND_RATE, $storeId);
    }

    public function getApiBaseUrl(?int $storeId = null): string
    {
        $value = (string)$this->getValue(self::XML_PATH_API_URL, $storeId);
        return $value !== '' ? rtrim($value, '/') : self::DEFAULT_API_URL;
    }

    public function isReconcileEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_RECONCILE_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function getReconcileBatchSize(?int $storeId = null): int
    {
        $value = (int)$this->getValue(self::XML_PATH_RECONCILE_BATCH_SIZE, $storeId);

        return $value > 0 ? $value : self::DEFAULT_RECONCILE_BATCH_SIZE;
    }

    public function getReconcileMaxAttempts(?int $storeId = null): int
    {
        $value = (int)$this->getValue(self::XML_PATH_RECONCILE_MAX_ATTEMPTS, $storeId);

        return $value > 0 ? $value : self::DEFAULT_RECONCILE_MAX_ATTEMPTS;
    }

    public function getReconcileMinAgeMinutes(?int $storeId = null): int
    {
        $value = (int)$this->getValue(self::XML_PATH_RECONCILE_MIN_AGE, $storeId);

        return $value >= 0 ? $value : self::DEFAULT_RECONCILE_MIN_AGE;
    }

    public function getTimeout(?int $storeId = null): int
    {
        $value = (int)$this->getValue(self::XML_PATH_TIMEOUT, $storeId);
        return $value > 0 ? $value : self::DEFAULT_TIMEOUT;
    }

    public function getConnectTimeout(?int $storeId = null): int
    {
        $value = (int)$this->getValue(self::XML_PATH_CONNECT_TIMEOUT, $storeId);
        return $value > 0 ? $value : self::DEFAULT_CONNECT_TIMEOUT;
    }

    private function getValue(string $path, ?int $storeId): mixed
    {
        return $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * Decrypt nếu giá trị đúng định dạng encrypted của Magento (vd "0:3:..."),
     * còn lại trả nguyên bản (trường hợp set qua config:set/env, không qua backend model).
     */
    private function getDecryptedValue(string $path, ?int $storeId): string
    {
        $value = (string)$this->getValue($path, $storeId);
        if ($value === '') {
            return '';
        }

        if (preg_match('/^\d+:\d+:/', $value) !== 1) {
            return $value;
        }

        return (string)$this->encryptor->decrypt($value);
    }
}
