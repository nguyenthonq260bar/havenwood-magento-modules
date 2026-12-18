<?php
/**
 * Module DimensionFilter yêu cầu 3 attribute kích thước phải filterable:
 * search engine chỉ sinh range filter (width_cm_filter...) và index giá trị
 * dimension khi attribute có is_filterable = 1.
 *
 * Patch này bật giúp, để module không phụ thuộc vào việc cấu hình tay.
 * Filter native vẫn bị FilterListPlugin ẩn khỏi layered navigation nên
 * khách hàng không thấy label kiểu "₫100 - ₫200".
 */
declare(strict_types=1);

namespace Company\DimensionFilter\Setup\Patch\Data;

use Magento\Catalog\Setup\CategorySetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

class EnableDimensionFilterable implements DataPatchInterface
{
    private const ATTRIBUTES = ['width_cm', 'depth_cm', 'height_cm'];

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly CategorySetupFactory $categorySetupFactory
    ) {
    }

    public function apply(): self
    {
        $this->moduleDataSetup->getConnection()->startSetup();

        $setup = $this->categorySetupFactory->create(['setup' => $this->moduleDataSetup]);
        $entityTypeId = (int)$setup->getEntityTypeId('catalog_product');

        foreach (self::ATTRIBUTES as $attributeCode) {
            if (!$setup->getAttributeId($entityTypeId, $attributeCode)) {
                // Attribute chưa tồn tại (DB mới, import chưa chạy) -> bỏ qua.
                continue;
            }
            $setup->updateAttribute($entityTypeId, $attributeCode, 'is_filterable', 1);
            $setup->updateAttribute($entityTypeId, $attributeCode, 'is_filterable_in_search', 0);
        }

        $this->moduleDataSetup->getConnection()->endSetup();

        return $this;
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }
}
