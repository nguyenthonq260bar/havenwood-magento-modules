<?php
/**
 * Ẩn 3 filter decimal (width_cm / depth_cm / height_cm) khỏi layered navigation.
 *
 * Lý do: Magento hiển thị label của Decimal filter bằng priceCurrency ("₫100 - ₫200"),
 * sai đơn vị cm. Module dùng form riêng, nên các filter này không cần xuất hiện.
 * 3 attribute vẫn phải is_filterable = 1 để search engine sinh range filter.
 */
declare(strict_types=1);

namespace Company\DimensionFilter\Plugin;

use Magento\Catalog\Model\Layer;
use Magento\Catalog\Model\Layer\FilterList;

class FilterListPlugin
{
    private const HIDDEN_ATTRIBUTES = ['width_cm', 'depth_cm', 'height_cm'];

    /**
     * @param FilterList $subject
     * @param array $filters
     * @return array
     */
    public function afterGetFilters(FilterList $subject, array $filters): array
    {
        return array_values(array_filter(
            $filters,
            static function ($filter) {
                if (!method_exists($filter, 'getAttributeModel')) {
                    return true;
                }
                try {
                    $attribute = $filter->getAttributeModel();
                } catch (\Throwable $e) {
                    // Category/Price filter không có attribute model -> giữ nguyên
                    return true;
                }

                return !($attribute && in_array($attribute->getAttributeCode(), self::HIDDEN_ATTRIBUTES, true));
            }
        ));
    }
}
