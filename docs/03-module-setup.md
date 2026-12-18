# 03 — Module setup

Configuration paths below use Magento's convention `path` (as shown by `bin/magento config:show`),
together with the screen that owns the field. Values in the *Demo* column are what the reference
installation uses.

## 1. Company_DimensionFilter

No configuration. Requirements are the three product attributes described in
[01-requirements.md](01-requirements.md). The module enables filtering on them through a data patch
and hides the native numeric filters from the sidebar.

Verify with a category URL: `?max_width=120&max_depth=60&max_height=200`.

## 2. Company_HomeContent

**Stores → Configuration → Havenwood → Havenwood Homepage**

| Field | Path | Demo |
|---|---|---|
| Hero image | `havenwood_home/hero/image` | uploaded WebP |
| Eyebrow / title / text | `havenwood_home/hero/eyebrow`, `/title`, `/text` | Havenwood / Furniture for every room / … |
| Primary CTA label and URL | `havenwood_home/hero/cta1_label`, `/cta1_url` | Shop living room / `living-room.html` |
| Secondary CTA | `havenwood_home/hero/cta2_label`, `/cta2_url` | Request a quote / `request-quote` |
| Section toggles | `havenwood_home/sections/rooms`, `/featured`, `/services`, `/cta` | 1 |
| Quote callout | `havenwood_home/cta/title`, `/text`, `/label`, `/url` | Planning a whole room? / … |
| Social links | `havenwood_home/social/facebook`, `/instagram`, `/tiktok`, `/youtube`, `/zalo`, `/x` | official profile URLs, empty fields are hidden |

The homepage CMS page must be assigned in **Stores → Configuration → General → Web → Default Pages →
CMS Home Page**. The hero image field accepts JPG, PNG and WebP; the module extends the default
allowed list, which otherwise rejects WebP.

## 3. Company_InstallationBooking

**Stores → Configuration → Sales → Installation Booking**

| Field | Path | Demo |
|---|---|---|
| Enable booking | `installation_booking/general/enabled` | 1 |
| Require INSTALL option | `installation_booking/general/require_install_option` | 0 |
| Time slots (one per line) | `installation_booking/general/time_slots` | 08:00–10:00, 10:00–12:00, 13:00–15:00, 15:00–17:00 |
| Minimum advance days | `installation_booking/general/min_advance_days` | 2 |
| Working days | `installation_booking/general/working_days` | 1,2,3,4,5,6 |
| Holidays (one date per line) | `installation_booking/general/holidays` | empty |
| Install option SKU | `installation_booking/general/install_option_sku` | INSTALL |
| Email template / sender | `installation_booking/general/email_template`, `/email_identity` | status update template, `sales` |

Customer emails use the Magento sender identity `sales`, so **Stores → Configuration → General →
Store Email Addresses → Sales Representative** must be filled in.

## 4. Company_PayOS

**Stores → Configuration → Sales → Payment Methods → PayOS**

| Field | Path | Demo |
|---|---|---|
| Enabled | `payment/payos/active` | 1 |
| Title shown at checkout | `payment/payos/title` | Pay with payOS |
| Order status after payment | `payment/payos/order_status` | processing |
| Client ID / API Key / Checksum Key | `payment/payos/client_id`, `/api_key`, `/checksum_key` | from the payOS dashboard |
| VND rate | `payment/payos/vnd_rate` | 25 000 (used when the base currency is not VND) |
| Allowed countries | `payment/payos/allowspecific`, `/specificcountry` | all |
| Reconciliation | `payment/payos/reconcile_enabled`, `/reconcile_batch_size`, `/reconcile_max_attempts`, `/reconcile_min_age_minutes` | 1 / 25 / 10 / 2 |
| Sort order | `payment/payos/sort_order` | 20 |

Credentials are stored encrypted (`Encrypted` backend model). The full gateway workflow, including
webhook registration, is in [04-payos.md](04-payos.md).

## 5. Company_QuoteRequest

**Stores → Configuration → Quote Management → Request a Quote**
(the module adds its own configuration tab, *Quote Management*)

| Group | Fields | Demo |
|---|---|---|
| General | `quote_request/general/enabled`, `/quote_valid_days`, `/access_token_days` | 1 / 15 / 30 |
| General | `.../max_attachments`, `/max_attachment_size_mb`, `/allowed_extensions` | 5 / 5 / jpg,jpeg,png,webp,pdf |
| General | `.../payment_terms_default`, `/warranty_default` | printed on the quotation |
| Order conversion | `quote_request/order/custom_item_sku`, `/installation_sku` | QR-CUSTOM-LINE, QR-INSTALLATION |
| Order conversion | `quote_request/order/payment_method`, `/shipping_method`, `/payos_auto_link` | checkmo, quotedelivery_delivery, 1 |
| Email | `quote_request/email/email_sender_identity` and the five template fields | `sales` + module templates |

The module registers a shipping carrier **Quote Delivery** (`carriers/quotedelivery/*`). It is
enabled by default and only needs to be turned on if the store restricts carriers by country.

Email templates are installed with the module (`etc/email_templates.xml`); the sender identity is
`sales`, so **Stores → Configuration → General → Store Email Addresses → Sales Representative** must
be valid.

## 6. Store-level settings the modules rely on

| Area | Setting | Used by |
|---|---|---|
| Tax | VAT 10% for retail, 5% for wholesale group | Checkout totals, quotations |
| Delivery | Table rates by postcode and weight, free delivery above $200 | Checkout shipping step, booking fulfilment |
| Promotion | Coupon `FURN10`, 10% for carts above $500 | Cart, quotation conversion |
| Currency | USD base with `vnd_rate` for payOS | PayOS amount conversion |
| Contacts | Store name, phone, address, support and sales email identities | Footer, quotation document, emails |
