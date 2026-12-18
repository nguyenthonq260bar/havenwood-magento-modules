<?php
/**
 * Stores a new quote request.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Controller\Index;

use Company\QuoteRequest\Model\Config;
use Company\QuoteRequest\Model\QuoteRequestManager;
use Company\QuoteRequest\Model\QuoteRequest as QuoteRequestModel;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class Submit extends Action implements HttpPostActionInterface
{
    /**
     * @param Context $context
     * @param QuoteRequestManager $requestManager
     * @param Config $config
     * @param CustomerSession $customerSession
     * @param StoreManagerInterface $storeManager
     * @param LoggerInterface $logger
     */
    public function __construct(
        Context $context,
        private readonly QuoteRequestManager $requestManager,
        private readonly Config $config,
        private readonly CustomerSession $customerSession,
        private readonly StoreManagerInterface $storeManager,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        $redirect = $this->resultRedirectFactory->create();
        $storeId = (int)$this->storeManager->getStore()->getId();

        if (!$this->config->isEnabled($storeId)) {
            $this->messageManager->addErrorMessage(__('Request a Quote is currently unavailable.'));

            return $redirect->setPath('quoterequest');
        }

        if (!$this->getRequest()->isPost()) {
            return $redirect->setPath('quoterequest');
        }

        /* Honeypot: bots fill every field. */
        if (trim((string)$this->getRequest()->getParam('company_website', '')) !== '') {
            $this->messageManager->addSuccessMessage(__('Thank you. We will contact you shortly.'));

            return $redirect->setPath('quoterequest/index/success');
        }

        try {
            $data = $this->collectCustomerData();
            $items = $this->collectItems();
            $files = $this->normalizeFiles((array)$this->getRequest()->getFiles());

            $result = $this->requestManager->create(
                $data,
                $items,
                $files,
                $this->customerSession->isLoggedIn() ? (int)$this->customerSession->getCustomerId() : null,
                $storeId
            );

            $this->customerSession->setData('quote_request_success', [
                'request_number' => (string)$result['request']->getData('request_number'),
                'token' => $result['token'],
            ]);

            return $redirect->setPath('quoterequest/index/success');
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (\Throwable $exception) {
            $this->logger->error('Quote request submission failed: ' . $exception->getMessage(), [
                'exception' => $exception,
            ]);
            $this->messageManager->addErrorMessage(
                __('We could not submit your request. Please try again later.')
            );
        }

        return $redirect->setPath('quoterequest');
    }

    /**
     * @return array<string, mixed>
     * @throws LocalizedException
     */
    private function collectCustomerData(): array
    {
        $name = trim((string)$this->getRequest()->getParam('customer_name', ''));
        $email = trim((string)$this->getRequest()->getParam('customer_email', ''));
        $phone = trim((string)$this->getRequest()->getParam('customer_phone', ''));
        $note = trim((string)$this->getRequest()->getParam('customer_note', ''));

        if ($name === '') {
            throw new LocalizedException(__('Please enter your name.'));
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new LocalizedException(__('Please enter a valid email address.'));
        }
        if ($phone !== '' && preg_match('/^[0-9+().\-\s]{6,32}$/', $phone) !== 1) {
            throw new LocalizedException(__('Please enter a valid phone number.'));
        }

        return [
            'customer_name' => mb_substr($name, 0, 255),
            'customer_email' => mb_substr($email, 0, 255),
            'customer_phone' => mb_substr($phone, 0, 32),
            'customer_note' => $note,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     * @throws LocalizedException
     */
    private function collectItems(): array
    {
        $raw = (string)$this->getRequest()->getParam('items_json', '');
        $decoded = json_decode($raw, true);

        if (!is_array($decoded) || $decoded === []) {
            throw new LocalizedException(__('Please add at least one product to the request.'));
        }

        $items = [];
        foreach (array_slice($decoded, 0, 20) as $row) {
            if (!is_array($row)) {
                continue;
            }

            $productId = !empty($row['product_id']) ? (int)$row['product_id'] : null;
            $customName = trim((string)($row['custom_name'] ?? ''));
            $productName = trim((string)($row['product_name'] ?? ''));

            if ($productId === null && $customName === '') {
                throw new LocalizedException(__('Please describe the custom product you need.'));
            }

            $qty = (float)($row['qty'] ?? 0);
            if ($qty <= 0) {
                throw new LocalizedException(__('Quantity must be greater than zero.'));
            }

            $items[] = [
                'product_id' => $productId,
                'product_sku' => $productId === null ? null : mb_substr((string)($row['sku'] ?? ''), 0, 64),
                'product_name' => mb_substr(
                    $productId === null ? $customName : ($productName !== '' ? $productName : $customName),
                    0,
                    255
                ),
                'is_custom' => $productId === null ? 1 : 0,
                'description' => $this->cleanText($row['description'] ?? ''),
                'width' => $this->positiveNumber($row['width'] ?? null),
                'height' => $this->positiveNumber($row['height'] ?? null),
                'depth' => $this->positiveNumber($row['depth'] ?? null),
                'dimension_unit' => $this->normalizeUnit($row['dimension_unit'] ?? 'cm'),
                'material' => mb_substr(trim((string)($row['material'] ?? '')), 0, 128),
                'color' => mb_substr(trim((string)($row['color'] ?? '')), 0, 128),
                'qty' => number_format($qty, 4, '.', ''),
            ];
        }

        if ($items === []) {
            throw new LocalizedException(__('Please add at least one product to the request.'));
        }

        return $items;
    }

    /**
     * @param mixed $unit
     * @return string
     */
    private function normalizeUnit($unit): string
    {
        return in_array((string)$unit, ['cm', 'mm', 'm'], true) ? (string)$unit : 'cm';
    }

    /**
     * @param mixed $value
     * @return string|null
     */
    private function positiveNumber($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $number = (float)$value;

        return $number > 0 ? number_format($number, 4, '.', '') : null;
    }

    /**
     * @param mixed $value
     * @return string
     */
    private function cleanText($value): string
    {
        return trim(strip_tags((string)$value));
    }

    /**
     * Normalize $_FILES style arrays into a list of single files.
     *
     * @param array<string, mixed> $files
     * @return array<int, array<string, mixed>>
     */
    private function normalizeFiles(array $files): array
    {
        $entry = $files['attachments'] ?? null;
        if (!is_array($entry) || $entry === []) {
            return [];
        }

        /* Magento Request::getFiles() returns a list of single files. */
        if (!array_key_exists('name', $entry)) {
            $result = [];
            foreach ($entry as $file) {
                if (is_array($file) && array_key_exists('name', $file)) {
                    $result[] = $file;
                }
            }

            return $result;
        }

        /* Raw $_FILES column format: name[], type[], tmp_name[], ... */
        if (is_array($entry['name'])) {
            $result = [];
            foreach (array_keys($entry['name']) as $index) {
                $result[] = [
                    'name' => $entry['name'][$index] ?? '',
                    'type' => $entry['type'][$index] ?? '',
                    'tmp_name' => $entry['tmp_name'][$index] ?? '',
                    'error' => $entry['error'][$index] ?? UPLOAD_ERR_NO_FILE,
                    'size' => $entry['size'][$index] ?? 0,
                ];
            }

            return $result;
        }

        return [$entry];
    }
}
