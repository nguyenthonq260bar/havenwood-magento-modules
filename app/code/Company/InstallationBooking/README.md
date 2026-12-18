# Company_InstallationBooking

Module đặt lịch lắp đặt cho đơn hàng nội thất: khách chọn ngày/khung giờ trong checkout,
hệ thống tạo booking sau khi đặt hàng, admin xác nhận/hoàn tất và gửi email cập nhật.

## Chức năng

- Hiển thị block "Installation booking" trong bước shipping nếu giỏ hàng có item mang
  custom option `sku = INSTALL` (checkbox "Installation service").
- Lưu lựa chọn tạm vào `company_installation_quote_data` trước khi đặt hàng.
- Chặn submit nếu dữ liệu lắp đặt không hợp lệ (ngày quá khứ, không đúng working days/time slots).
- Tạo booking sau khi order thành công; huỷ booking khi order bị huỷ.
- Admin grid: xem, đổi trạng thái, ghi log lịch sử, gửi email.

## Bảng DB

| Bảng | Vai trò |
|---|---|
| `company_installation_quote_data` | Lựa chọn tạm theo `quote_id` (ngày, slot, phone, note) |
| `company_installation_booking` | Booking chính thức theo `order_id` + địa chỉ + trạng thái |
| `company_installation_booking_history` | Log chuyển trạng thái (old/new, admin, reason) |

Trạng thái: `pending → confirmed → completed` (có thể `cancelled` từ pending/confirmed).

## Luồng

1. Khách thêm sản phẩm và tick custom option **Installation service** (option có `sku=INSTALL`).
2. Checkout gọi `GET /installationbooking/quote/config` → trả `hasInstallItem`, slots, min advance days.
3. Khách chọn ngày/giờ → `POST /installationbooking/quote/save`.
4. `Plugin/ShippingInformationManagementPlugin` kiểm tra lại trước khi đặt hàng.
5. `Observer/CreateBookingAfterOrder` tạo booking sau `sales_model_service_quote_submit_success`.
6. Admin: **Sales → Installation Bookings** (`/admin/installationbooking/booking/index`).
7. Đổi trạng thái qua `installationbooking/booking/status` → ghi history + gửi email.

## Cấu hình

`Stores → Configuration → Sales → Installation Booking`
(`installation_booking/general/*`)

| Key | Mặc định |
|---|---|
| `enabled` | 1 |
| `time_slots` | 08:00-10:00, 10:00-12:00, 13:00-15:00, 15:00-17:00 |
| `min_advance_days` | 2 |
| `working_days` | 1,2,3,4,5,6 |
| `install_option_sku` | INSTALL |
| `require_install_option` | 0 |
| `email_template` | `installation_booking_email_booking_update` |
| `email_identity` | sales |

## Cron / Email

- `company_installation_booking_reconcile` — 02:00 hằng ngày (`Cron/ReconcileBookings`).
- Email HTML: `view/frontend/email/booking_update.html`; kiểm tra Mailpit `http://localhost:8025`.

## Test nhanh

```bash
# 1. Kiểm tra option INSTALL tồn tại
docker compose exec -T mysql sh -c 'mysql -u root -p"$MYSQL_ROOT_PASSWORD" magento -e \
 "SELECT option_id, product_id, sku FROM catalog_product_option WHERE sku=\"INSTALL\";"'

# 2. Trên storefront: thêm sản phẩm có option INSTALL → checkout → block lịch xuất hiện
# 3. Đặt hàng, kiểm tra booking
docker compose exec -T mysql sh -c 'mysql -u root -p"$MYSQL_ROOT_PASSWORD" magento -e \
 "SELECT booking_id, order_increment_id, installation_date, time_slot, status FROM company_installation_booking ORDER BY booking_id DESC LIMIT 3;"'
```

## Hiện trạng dữ liệu (demo)

- 12 custom option `sku=INSTALL` đã gắn trên sản phẩm.
- 9 booking (7 `pending`, 2 `confirmed`), 12 dòng history.
- `company_installation_quote_data` = 0 (dữ liệu tạm bị xoá sau khi tạo order/luồng test).
- Email: template đã khai báo, **chưa test gửi thật** qua Mailpit.

## Ghi chú

- Không sửa `view/frontend/web/js/view/installation-booking.js`; điều kiện hiển thị phụ thuộc
  custom option INSTALL trong cart.
- Module không phụ thuộc theme; template order hiển thị ở cả guest và customer account.
