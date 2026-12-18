<?php
/**
 * Quote request form block.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Block;

use Company\QuoteRequest\Model\Config;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Store\Model\StoreManagerInterface;

class Form extends Template
{
    /**
     * @param Context $context
     * @param ProductCollectionFactory $productCollectionFactory
     * @param EavConfig $eavConfig
     * @param Config $config
     * @param StoreManagerInterface $storeManager
     * @param CustomerSession $customerSession
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly ProductCollectionFactory $productCollectionFactory,
        private readonly EavConfig $eavConfig,
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly CustomerSession $customerSession,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->config->isEnabled((int)$this->storeManager->getStore()->getId());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getProductOptions(): array
    {
        $collection = $this->productCollectionFactory->create();
        $collection->addAttributeToSelect(['name', 'sku', 'price'])
            ->addAttributeToFilter('status', 1)
            ->addAttributeToFilter('visibility', ['in' => [2, 3, 4]])
            ->setStore($this->storeManager->getStore())
            ->setOrder('name', 'ASC')
            ->setPageSize(300);

        $options = [];
        foreach ($collection as $product) {
            $options[] = [
                'value' => (int)$product->getId(),
                'label' => (string)$product->getName() . ' (' . (string)$product->getSku() . ')',
            ];
        }

        return $options;
    }

    /**
     * Existing material options (if the attribute exists) for datalist suggestions.
     *
     * @return string[]
     */
    public function getMaterialOptions(): array
    {
        return $this->getAttributeOptionLabels('material');
    }

    /**
     * @return string[]
     */
    public function getColorOptions(): array
    {
        return $this->getAttributeOptionLabels('color');
    }

    /**
     * @return int
     */
    public function getMaxAttachments(): int
    {
        return $this->config->getMaxAttachments((int)$this->storeManager->getStore()->getId());
    }

    /**
     * @return int
     */
    public function getMaxAttachmentSizeMb(): int
    {
        return $this->config->getMaxAttachmentSizeMb((int)$this->storeManager->getStore()->getId());
    }

    /**
     * @return string
     */
    public function getAllowedExtensions(): string
    {
        return implode(', ', $this->config->getAllowedExtensions((int)$this->storeManager->getStore()->getId()));
    }

    /**
     * @return string
     */
    public function getCustomerName(): string
    {
        if (!$this->customerSession->isLoggedIn()) {
            return '';
        }

        $customer = $this->customerSession->getCustomer();

        return trim((string)$customer->getFirstname() . ' ' . (string)$customer->getLastname());
    }

    /**
     * @return string
     */
    public function getCustomerEmail(): string
    {
        return $this->customerSession->isLoggedIn()
            ? (string)$this->customerSession->getCustomer()->getEmail()
            : '';
    }

    /**
     * @return string
     */
    public function getCustomerPhone(): string
    {
        if (!$this->customerSession->isLoggedIn()) {
            return '';
        }

        $address = $this->customerSession->getCustomer()->getDefaultBillingAddress();

        return $address ? (string)$address->getTelephone() : '';
    }

    /**
     * @return string|null
     */
    public function getPrefilledProductId(): ?string
    {
        $productId = (string)$this->getRequest()->getParam('product_id', '');

        return $productId !== '' ? $productId : null;
    }

    /**
     * @param string $code
     * @return string[]
     */
    private function getAttributeOptionLabels(string $code): array
    {
        try {
            $attribute = $this->eavConfig->getAttribute('catalog_product', $code);
            if (!$attribute || !$attribute->getId()) {
                return [];
            }

            $labels = [];
            foreach ($attribute->getSource()->getAllOptions() as $option) {
                $label = trim((string)($option['label'] ?? ''));
                if ($label !== '' && isset($option['value']) && $option['value'] !== '') {
                    $labels[] = $label;
                }
            }

            return $labels;
        } catch (\Throwable $exception) {
            return [];
        }
    }
}
