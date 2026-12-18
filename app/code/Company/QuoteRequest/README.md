# Company_QuoteRequest

Module báo giá cho đơn nội thất lớn / đặt riêng: khách gửi yêu cầu, admin tạo quotation,
gửi cho khách, khách chấp nhận và chuyển thành đơn hàng.

## Chức năng

- Form yêu cầu báo giá (`/quoterequest`) + link "Need a custom size? Request a quote" trên PDP.
- Hỗ trợ khách vãng lai qua **access token** (hash lưu DB, hạn 30 ngày).
- Upload tài liệu đính kèm (giới hạn 5 file, 5 MB, jpg/png/webp/pdf).
- Admin quản lý request, phân công, ghi chú, tạo/sửa/gửi quotation, in PDF-like, convert order.
- Shipping method riêng `quotedelivery_delivery` chỉ xuất hiện ở checkout từ quotation.
- Email: nhận yêu cầu, gửi báo giá, chấp nhận, từ chối, payment link (payOS nếu bật).

## Bảng DB

| Bảng | Vai trò |
|---|---|
| `company_quote_request` | Yêu cầu (số request, token, trạng thái, order sau convert) |
| `company_quote_request_item` | Item yêu cầu (product, kích thước, chất liệu, số lượng) |
| `company_quote_request_attachment` | File đính kèm (đường dẫn, mime, sha256) |
| `company_quote_request_note` | Ghi chú nội bộ của admin |
| `company_quote_request_assignment` | Phân công admin xử lý |
| `company_quote_request_status_history` | Lịch sử trạng thái request + quotation |
| `company_quote_request_quotation` | Báo giá (version, tiền, điều khoản, hạn, email status) |
| `company_quote_request_quotation_item` | Dòng báo giá |
| `company_quote_request_audit_log` | Audit thao tác admin |

## State machine

**Request**: `new → in_review → quoted → negotiating → accepted` (hoặc `closed`, `expired`).

**Quotation**: `draft → sent → accepted | rejected | expired | superseded`
(sent là immutable, sửa bằng version mới).

## Routes

**Frontend** (`frontName=quoterequest`)

| URL | Việc |
|---|---|
| `/quoterequest` | Form gửi yêu cầu |
| `/quoterequest/index/submit` | POST lưu yêu cầu |
| `/quoterequest/index/success` | Trang cảm ơn |
| `/quoterequest/guest/view?token=...` | Xem yêu cầu (guest) |
| `/quoterequest/guest/quotation?token=...` | Xem quotation |
| `/quoterequest/guest/accept` / `reject` | Chấp nhận / từ chối |
| `/quoterequest/guest/attachment` | Tải file |

**Admin**: `/admin/quoterequest/request/index`, `/admin/quoterequest/quotation/index`
(ACL: `Company_QuoteRequest::quote` + các resource con).

## Cấu hình

`quote_request/general/*`: `enabled`, `quote_valid_days=15`, `access_token_days=30`,
`max_attachments=5`, `max_attachment_size_mb=5`, `allowed_extensions`.

`quote_request/order/*`: `custom_item_sku=QR-CUSTOM-LINE`, `installation_sku=QR-INSTALLATION`,
`payment_method=checkmo`, `payos_auto_link=1`, `shipping_method=quotedelivery_delivery`.

`quote_request/email/*`: identity `sales` + 5 template ID.

Carrier: `carriers/quotedelivery` (active=1, title "Quote Delivery").

## Cron / Email

- `company_quote_request_expire` — mỗi 15 phút (`Cron/ExpireQuotations`, có lock).
- Template: `request_received`, `quotation_sent`, `accepted`, `rejected`, `payment_link`.

## Test nhanh

```bash
# Gửi yêu cầu từ storefront, sau đó kiểm tra
docker compose exec -T mysql sh -c 'mysql -u root -p"$MYSQL_ROOT_PASSWORD" magento -e \
 "SELECT request_id, request_number, status, is_guest, created_at FROM company_quote_request ORDER BY request_id DESC LIMIT 3;"'

# Chạy cron (expire)
docker compose exec -T php php bin/magento cron:run
docker compose exec -T mysql sh -c 'mysql -u root -p"$MYSQL_ROOT_PASSWORD" magento -e \
 "SELECT quotation_id, status, valid_until FROM company_quote_request_quotation WHERE status=\"expired\";"'
```

## Hiện trạng dữ liệu (demo)

- 24 request (18 accepted, 4 expired, 1 negotiating, 1 new), 28 quotation, 25 item.
- Cron expire: 4 lần chạy `success`, 1 lần `missed` (chưa cấu hình cron host) — logic ổn.
- Luồng guest đầy đủ **chưa test end-to-end**; PayOS link **không sửa** (module PayOS đang tốt).

## Ghi chú

- Test unit có sẵn: `Test/Unit/...` (chạy bằng PHPUnit nếu cần).
- QuoteDelivery trả rate **chỉ** khi quote có data `quote_request_shipping_fee`, nên không ảnh hưởng checkout thường.
