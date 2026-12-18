# Company_DimensionFilter

Bộ lọc kích thước cho category: khách nhập kích thước tối đa (cm), module thêm điều kiện
`<=` vào product collection của layered navigation.

## Chức năng

- 3 tham số URL: `max_width`, `max_depth`, `max_height` (cm).
- Block hiển thị form trong sidebar category; giữ nguyên các filter/sort khác khi submit.
- Plugin áp điều kiện trước khi collection load, hoạt động với cả DB collection và
  OpenSearch fulltext collection.
- Ẩn filter decimal native (`width_cm`, `depth_cm`, `height_cm`) vì label bị format theo
  currency (hiển thị ₫ sai đơn vị).

## Thành phần

| File | Vai trò |
|---|---|
| `Plugin/LayerPlugin.php` | `afterGetProductCollection` → `addFieldToFilter($attr, ['from'=>0,'to'=>$max])` |
| `Plugin/FilterListPlugin.php` | Loại 3 attribute decimal khỏi danh sách filter native |
| `Block/DimensionFilter.php` | Cung cấp form action, giá trị hiện tại, param cần giữ; `getCacheLifetime()=null` |
| `Setup/Patch/Data/EnableDimensionFilterable.php` | Bật `filterable` cho 3 attribute (chạy sau khi attribute tồn tại) |
| `view/frontend/templates/dimension-filter.phtml` | Form 3 input + Apply/Clear |
| `view/frontend/layout/catalog_category_view.xml` | Gắn block vào `content` trước product list |

## Cấu hình

Không có config trong Admin. Mapping cố định:

| Param | Attribute |
|---|---|
| `max_width` | `width_cm` |
| `max_depth` | `depth_cm` |
| `max_height` | `height_cm` |

## Test

```bash
# living-room có 12 sản phẩm
curl -s "http://localhost:8080/living-room.html" | grep -c "product-item"
# thêm max_width=60 → còn 4
curl -s "http://localhost:8080/living-room.html?max_width=60" | grep -c "product-item"
```

Kỳ vọng: `12 → 4`. Đã test đúng.

## Ghi chú

- Block không cache vì phụ thuộc query string.
- Patch `EnableDimensionFilterable` phải chạy **sau** patch tạo attribute (thứ tự trong
  `setup:upgrade` đã đảm bảo).
- Label hiển thị tiếng Anh; nếu chuyển store view VI cần translate `i18n` (chưa có).
