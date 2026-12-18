<?php
declare(strict_types=1);

namespace Company\HomeContent\Block;

use Company\HomeContent\Helper\Data;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Store\Model\StoreManagerInterface;

class Home extends Template
{
    private Data $helper;
    private CategoryCollectionFactory $categoryCollectionFactory;
    private ProductCollectionFactory $productCollectionFactory;
    private ImageHelper $imageHelper;
    private PriceCurrencyInterface $priceCurrency;
    private StoreManagerInterface $storeManager;

    public function __construct(
        Context $context,
        Data $helper,
        CategoryCollectionFactory $categoryCollectionFactory,
        ProductCollectionFactory $productCollectionFactory,
        ImageHelper $imageHelper,
        PriceCurrencyInterface $priceCurrency,
        StoreManagerInterface $storeManager,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->helper = $helper;
        $this->categoryCollectionFactory = $categoryCollectionFactory;
        $this->productCollectionFactory = $productCollectionFactory;
        $this->imageHelper = $imageHelper;
        $this->priceCurrency = $priceCurrency;
        $this->storeManager = $storeManager;
    }

    public function getHomeConfig(string $path, $default = ''): string
    {
        $value = $this->helper->getConfig($path);

        return $value === null || $value === '' ? (string)$default : (string)$value;
    }

    public function isSectionEnabled(string $section): bool
    {
        return (bool)$this->getHomeConfig('sections/' . $section, '1');
    }

    public function getHeroImageUrl(): string
    {
        return $this->helper->getHeroImageUrl();
    }

    public function getSocialLinks(): array
    {
        return $this->helper->getSocialLinks();
    }

    /**
     * Room tiles: category cấp 2 dưới root, active + include_in_menu.
     *
     * @return array<int, array{name:string,url:string,text:string}>
     */
    public function getRooms(): array
    {
        $store = $this->storeManager->getStore();
        $rootId = (int)$store->getRootCategoryId();
        if ($rootId <= 0) {
            return [];
        }

        $collection = $this->categoryCollectionFactory->create()
            ->setStoreId((int)$store->getId())
            ->addAttributeToSelect(['name', 'url_key', 'description'])
            ->addAttributeToFilter('is_active', 1)
            ->addAttributeToFilter('include_in_menu', 1)
            ->addAttributeToFilter('parent_id', $rootId)
            ->setOrder('position', 'ASC');

        $rooms = [];
        foreach ($collection as $category) {
            $url = trim((string)$category->getUrl());
            if ($url === '') {
                continue;
            }
            $text = trim(strip_tags((string)$category->getDescription()));
            if ($text !== '') {
                $text = mb_substr($text, 0, 86) . (mb_strlen($text) > 86 ? '…' : '');
            }
            $rooms[] = [
                'name' => (string)$category->getName(),
                'url' => $url,
                'text' => $text,
            ];
        }

        return $rooms;
    }

    /**
     * Newest visible products (bỏ SKU test/quote).
     *
     * @return array<int, array{name:string,url:string,image:string,price:string,initial:string}>
     */
    public function getFeaturedProducts(int $limit = 8): array
    {
        $store = $this->storeManager->getStore();
        $collection = $this->productCollectionFactory->create()
            ->setStoreId((int)$store->getId())
            ->addStoreFilter((int)$store->getId())
            ->addAttributeToSelect(['name', 'price', 'image', 'small_image'])
            ->addAttributeToFilter('status', Status::STATUS_ENABLED)
            ->addAttributeToFilter('visibility', ['in' => [Visibility::VISIBILITY_IN_CATALOG, Visibility::VISIBILITY_BOTH]])
            ->addAttributeToFilter('sku', ['nlike' => 'TEST-%'])
            ->addAttributeToFilter('sku', ['nlike' => 'QR-%'])
            ->addAttributeToFilter('sku', ['nlike' => 'PAYOS%'])
            ->setOrder('created_at', 'DESC')
            ->setPageSize(max(1, $limit));

        $products = [];
        foreach ($collection as $product) {
            $name = (string)$product->getName();
            $imageUrl = (string)$this->imageHelper
                ->init($product, 'product_page_image_medium')
                ->getUrl();
            $hasImage = $imageUrl !== '' && strpos($imageUrl, 'placeholder') === false;

            $price = 0.0;
            try {
                $price = (float)$product->getPriceInfo()->getPrice('final_price')->getAmount()->getValue();
            } catch (\Throwable $e) {
                $price = (float)$product->getPrice();
            }

            $products[] = [
                'name' => $name,
                'url' => (string)$product->getProductUrl(),
                'image' => $hasImage ? $imageUrl : '',
                'price' => $this->priceCurrency->format($price, false, 0),
                'initial' => mb_strtoupper(mb_substr($name, 0, 1)),
            ];
        }

        return $products;
    }
}
