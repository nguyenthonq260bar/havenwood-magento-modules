# Company_HomeContent

Module cung cấp dữ liệu + cấu hình cho homepage và shell của theme, tách logic khỏi template.

## Thành phần

| Thành phần | Vai trò |
|---|---|
| `Block/Nav` | Cây category cho mega menu: `is_active=1`, `include_in_menu=1`, tới cấp 3 |
| `Block/Home` | `getRooms()`, `getFeaturedProducts()` cho các section homepage |
| `Block/Footer` | `getSocialLinks()` thay cho ObjectManager trong template footer |
| `Block/Price` | Currency symbol/format cho price slider (block `hw.price`) |
| `Helper/Data` | Đọc config `havenwood_home/*`, hero image, social links |
| `etc/adminhtml/system.xml` | Trang cấu hình **Havenwood → Havenwood Homepage** |

## Cấu hình

`Stores → Configuration → Havenwood → Havenwood Homepage` (`havenwood_home/*`)

| Group | Field | Ý nghĩa |
|---|---|---|
| `hero` | `image`, `eyebrow`, `title`, `text`, `cta1_*`, `cta2_*` | Nội dung hero |
| `sections` | `rooms`, `featured`, `services`, `cta` | Bật/tắt section (Yes/No) |
| `cta` | `title`, `text`, `label`, `url` | Khối kêu gọi báo giá |
| `social` | `facebook`, `instagram`, `tiktok`, `youtube` | Link mạng xã hội ở footer |

## Dùng trong theme `Company/Modern`

- `Magento_Theme::shell/nav.phtml` ← `Block/Nav::getNavTree()`
- `Magento_Theme::home/rooms.phtml` ← `Block/Home::getRooms()`
- `Magento_Theme::home/featured.phtml` ← `Block/Home::getFeaturedProducts()`
- `Magento_Theme::shell/footer.phtml` ← `Block/Footer::getSocialLinks()`
- `Magento_LayeredNavigation::layer/filter.phtml` ← block `hw.price` (currency)

## Test

```bash
# 1. Đổi cấu hình hero trong Admin, flush cache
docker compose exec -T php php bin/magento cache:flush

# 2. Kiểm tra mega menu có category
curl -s http://localhost:8080/ | grep -o 'hw-nav__col-title' | wc -l

# 3. Kiểm tra section bật/tắt
# Tắt "Shop by room" trong Admin → section rooms không render trên homepage
```

## Ghi chú

- `Block/Nav` trả dữ liệu, không render HTML — template quyết định markup.
- `Block/Home::getFeaturedProducts()` loại SKU test/quote (`TEST-*`, `QR-*`, `PAYOS*`).
- Không có bảng DB riêng; toàn bộ dữ liệu lấy từ catalog + `core_config_data`.
