<?php
declare(strict_types=1);

namespace Company\HomeContent\Block;

use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Mega menu data source.
 *
 * Chỉ trả dữ liệu; template chịu trách nhiệm render.
 * Lọc is_active = 1 AND include_in_menu = 1, load tới cấp 3.
 */
class Nav extends Template
{
    private CategoryCollectionFactory $categoryCollectionFactory;
    private StoreManagerInterface $storeManager;

    public function __construct(
        Context $context,
        CategoryCollectionFactory $categoryCollectionFactory,
        StoreManagerInterface $storeManager,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->categoryCollectionFactory = $categoryCollectionFactory;
        $this->storeManager = $storeManager;
    }

    /**
     * @return array<int, array{name:string,url:string,children:array<int,array{name:string,url:string}>}>
     */
    public function getNavTree(): array
    {
        $store = $this->storeManager->getStore();
        $storeId = (int)$store->getId();
        $rootId = (int)$store->getRootCategoryId();
        if ($rootId <= 0) {
            return [];
        }

        $topCollection = $this->categoryCollectionFactory->create()
            ->setStoreId($storeId)
            ->addAttributeToSelect(['name', 'url_key'])
            ->addAttributeToFilter('is_active', 1)
            ->addAttributeToFilter('include_in_menu', 1)
            ->addAttributeToFilter('parent_id', $rootId)
            ->setOrder('position', 'ASC');

        $tree = [];
        $topIds = [];
        foreach ($topCollection as $category) {
            $url = trim((string)$category->getUrl());
            if ($url === '') {
                continue;
            }
            $id = (int)$category->getId();
            $topIds[] = $id;
            $tree[$id] = [
                'name' => (string)$category->getName(),
                'url' => $url,
                'children' => [],
            ];
        }

        if (!$topIds) {
            return [];
        }

        $childCollection = $this->categoryCollectionFactory->create()
            ->setStoreId($storeId)
            ->addAttributeToSelect(['name', 'url_key'])
            ->addAttributeToFilter('is_active', 1)
            ->addAttributeToFilter('include_in_menu', 1)
            ->addAttributeToFilter('parent_id', ['in' => $topIds])
            ->setOrder('position', 'ASC');

        foreach ($childCollection as $child) {
            $url = trim((string)$child->getUrl());
            if ($url === '') {
                continue;
            }
            $parentId = (int)$child->getParentId();
            if (isset($tree[$parentId])) {
                $tree[$parentId]['children'][] = [
                    'name' => (string)$child->getName(),
                    'url' => $url,
                ];
            }
        }

        return array_values($tree);
    }
}
