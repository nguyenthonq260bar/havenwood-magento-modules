# Company/Modern

Parent: `Magento/luma` (giữ Luma cho checkout/account, theme sở hữu shell + home + nav).

## Phạm vi thực tế

- Shell: `Magento_Theme/templates/shell/{header,footer,util-bar,nav,search}.phtml`.
- Home sections: `Magento_Theme/templates/home/{hero,rooms,featured,services,cta}.phtml`.
- Layered navigation: `Magento_LayeredNavigation/templates/layer/filter.phtml` (+ price slider JS).
- Product card: `Magento_Catalog/templates/product/list.phtml` và `list/items.phtml` (badge New/Sale/Best seller).
- Palette/typography: `web/css/source/_tokens.less`, `_base.less`, `_theme.less`.
- Header/footer/nav/badge: `web/css/source/_shell.less`.
- Home sections: `web/css/source/_home.less`.
- Checkout/cart/account: dùng Luma, chỉ override màu qua `_theme.less`.

## Data blocks (module `Company_HomeContent`)

- `Block/Nav` — cây category cho mega menu (`is_active=1`, `include_in_menu=1`, tới cấp 3).
- `Block/Home` — `getRooms()`, `getFeaturedProducts()` cho home templates.
- `Block/Footer` — `getSocialLinks()` (thay ObjectManager).
- `Block/Price` — currency symbol cho price slider (block `hw.price`).

## Build

```bash
rm -rf src/var/view_preprocessed src/pub/static/frontend/Company/Modern
docker compose exec -T php php bin/magento setup:static-content:deploy -f --theme Company/Modern en_US
docker compose exec -T php php bin/magento cache:flush
```

## Kiểm tra

- Desktop: hover "Shop" → mega menu 4 cột; click category → panel vẫn mở (checkbox).
- Mobile ≤1024: "Shop" mở panel accordion; panel không bị `display:none !important`.
- Category: badge New (xanh), Sale (coral), Best seller (charcoal) ở góc card; có ở related/upsell.
- Filter: price slider kéo được, Apply đổi URL `?price=min-max`.
