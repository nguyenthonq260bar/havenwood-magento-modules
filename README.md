# Havenwood — Custom Magento 2 Modules & Storefront Theme

This package contains the custom work built for the Havenwood furniture storefront: five Magento
modules under the `Company` namespace and the child theme `Company/Modern`.

Everything here was written on top of **Magento 2.4.9 Community Edition** without patching the
vendor. The store sells living room, bedroom, dining room, office and outdoor furniture for the
Vietnamese market, with delivery by postcode and weight, installation booking, online bank
transfer, quotations for large orders, and a storefront theme built to match a modern furniture
brand rather than the default Luma look.

```
app/
├── code/Company/
│   ├── DimensionFilter/        size filtering for category pages
│   ├── HomeContent/            homepage, mega menu and footer, driven by configuration
│   ├── InstallationBooking/    installation scheduling at checkout
│   ├── PayOS/                  bank-transfer payment gateway (payOS)
│   └── QuoteRequest/           quotation workflow, from request to order
└── design/frontend/Company/
    └── Modern/                 storefront theme (child of Luma)
docs/                           requirements, installation, module setup, payOS, troubleshooting, checklist
```

## Requirements

- Magento 2.4.9 CE, PHP 8.5, MySQL 8.4
- OpenSearch 3 (catalog search) and RabbitMQ 4.3 (async operations)
- Theme parent `Magento/luma`
- Cron running every minute (`bin/magento cron:run`)

## Installation

Copy the two directories into the Magento root, enable the modules, then run the standard
deployment steps:

```bash
bin/magento module:enable Company_DimensionFilter Company_HomeContent \
  Company_InstallationBooking Company_PayOS Company_QuoteRequest
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento setup:static-content:deploy -f en_US --theme Company/Modern --theme Magento/backend
bin/magento cache:flush
```

Select the theme in **Content → Design → Configuration** (`Company/Modern`), then configure the
modules under **Stores → Configuration** as described below.

---

# 1. Modules at a glance

| Module | Purpose | Admin entry point | Storefront |
|---|---|---|---|
| `Company_DimensionFilter` | Lets shoppers narrow a category by maximum width, depth and height | No configuration needed | “Filter by Size” block in the category sidebar |
| `Company_HomeContent` | Makes the homepage, mega menu and footer configurable instead of hardcoded | Stores → Configuration → Havenwood → Havenwood Homepage | Hero, room tiles, new arrivals, services, quote callout, SHOP mega menu, four-column footer |
| `Company_InstallationBooking` | Booking of an installation visit during checkout, with status workflow and emails | Sales → Installation Bookings; Stores → Configuration → Sales → Installation Booking | Date and time-slot picker in the Shipping step, booking summary on the order page |
| `Company_PayOS` | Bank-transfer payment through payOS: payment link, QR, signed webhook, reconciliation | Sales → payOS Transactions; Stores → Configuration → Sales → Payment Methods → PayOS | PayOS payment method at checkout and a return page after payment |
| `Company_QuoteRequest` | Quotation workflow for large or custom orders | Quote Management (Quote Requests, Quotations, Configuration) | `/quoterequest` form, “Request a quote” link on product pages, guest quotation page |

---

# 2. Company_DimensionFilter

Category filtering in Magento only covers catalogue attributes, so width, depth and height — stored
as product attributes — could not be combined with the layered navigation out of the box. This
module plugs the three limits into the layer collection and renders its own block in the sidebar,
which means a shopper can keep filters such as category, price, colour and size active at the same
time.

```mermaid
flowchart LR
    A[Shopper enters max width / depth / height] --> B[Query string max_width, max_depth, max_height]
    B --> C[LayerPlugin adds attribute conditions to the layer collection]
    C --> D[Product list shows only matching items]
    C --> E[Other filters stay active]
```

**How it works**

- `Plugin/LayerPlugin.php` reads the three request parameters and appends `<=` conditions to the
  product collection used by the layered navigation.
- `Plugin/FilterListPlugin.php` registers the block so it appears together with the native filters.
- `view/frontend/layout/catalog_category_view.xml` places the block in `sidebar.main`, so even the
  deepest category level keeps a left column.
- `view/frontend/templates/dimension-filter.phtml` renders the three inputs plus Apply and Clear.

**Verification** — open a category with `?max_width=120` and the grid keeps only products whose
width is 120 cm or less; price and colour filters remain available.

---

# 3. Company_HomeContent

The default CMS homepage cannot express a furniture landing page (hero image, room navigation,
hand-picked products, service strip, quotation callout) without hardcoding markup. This module
moves that content into configuration and exposes four blocks the theme renders.

```mermaid
flowchart TD
    A[Stores - Configuration - Havenwood - Havenwood Homepage] --> B[hero: image, eyebrow, title, text, two CTAs]
    A --> C[sections: rooms, featured, services, quote callout on/off]
    A --> D[quote callout: title, text, button label and URL]
    A --> E[social links: Facebook, Instagram, TikTok, YouTube, Zalo, X]
    B --> F[Block Home - getHeroImageUrl]
    C --> G[Block Home - getFeaturedProducts 8 newest, with image]
    E --> H[Block Footer - getSocialLinks]
    A --> I[Block Nav - category tree for the SHOP mega menu]
    F --> J[theme templates home/hero.phtml]
    G --> K[theme templates home/featured.phtml]
    I --> L[theme templates shell/nav.phtml]
    H --> M[theme templates shell/footer.phtml]
```

**Admin configuration** — Stores → Configuration → Havenwood → Havenwood Homepage:

| Group | Fields | Effect |
|---|---|---|
| Hero | image (jpg/png/webp), eyebrow, title, text, CTA 1 and 2 | Content of the homepage hero |
| Sections | rooms, featured, services, quote callout (Yes/No) | Show or hide each homepage block |
| Quote callout | title, text, button label, button URL | Dark callout that leads to the quotation form |
| Social links | Facebook, Instagram, TikTok, YouTube, Zalo, X | Rendered in the footer, empty fields are skipped |

**Blocks**

- `Block/Home.php` — hero image URL, configuration reader, `getFeaturedProducts(8)` (newest
  enabled products that have an image, test SKUs excluded).
- `Block/Nav.php` — one-level category tree for the mega menu.
- `Block/Footer.php` — link groups (Company, Customer Care, Terms & Policies), copyright from
  configuration, social links.
- `Block/Price.php` — currency symbol and formatting for the price slider.

The theme's `Magento_Theme/layout/default.xml` builds the header and footer from these blocks, so
menu, footer and homepage stay in sync with configuration instead of duplicated markup.

---

# 4. Company_InstallationBooking

Furniture often needs assembly, and a delivery promise is not enough: the customer has to choose a
day and a time window, and the operations team has to confirm it. This module collects that choice
during checkout, creates a booking once the order exists, and gives the team a status workflow.

```mermaid
sequenceDiagram
    participant C as Customer
    participant M as Magento checkout
    participant B as InstallationBooking
    participant A as Admin
    C->>M: adds item, opens Shipping step
    M->>B: quote config (slots, working days, lead time)
    C->>M: picks date, slot, phone, note
    M->>B: saves quote data
    C->>M: places order
    M->>B: observer create booking after order
    B->>C: confirmation email
    A->>B: sets Confirmed then Completed
    B->>C: status update email
```

**Admin**

- **Sales → Installation Bookings** — grid with order number, customer, date, slot and status
  (Pending, Confirmed, Completed, Cancelled), detail view with address and notes, status changes
  recorded in history.
- **Stores → Configuration → Sales → Installation Booking**

| Field | Demo value | Meaning |
|---|---|---|
| Enable Booking | Yes | Turns the feature on or off |
| Require Installation Product Option | No | When No, the widget is offered for every cart |
| Time Slots | 08:00–10:00, 10:00–12:00, 13:00–15:00, 15:00–17:00 | Selectable windows |
| Minimum Advance Days | 2 | Earliest bookable day |
| Working Days | 1–6 | Monday to Saturday |
| Installation Option SKU | `INSTALL` | Custom option that marks an item as installable |
| Email Template / Sender | status update template / sales | Customer notification |

**Data and automation**

- Tables `company_installation_quote_data`, `company_installation_booking`,
  `company_installation_booking_history`.
- Cron `company_installation_booking_reconcile` runs daily at 02:00 and creates bookings that are
  missing for already placed orders.

**Storefront** — the Shipping step shows the booking widget, the order confirmation and the customer
or guest order page show the appointment, and cancelling an order cancels its booking.

---

# 5. Company_PayOS

PayOS is a Vietnamese payment gateway for **bank transfer**: the customer does not enter a card,
they scan a VietQR code or transfer to the merchant bank account, and payOS notifies the shop when
the money arrives. The gateway itself is configured in the payOS dashboard at `my.payos.vn`, where
the merchant sets the receiving bank account, the account holder name and the display name that
appears in the transfer description; the payment method title shown to customers can be renamed at
any time in Magento under **Stores → Configuration → Sales → Payment Methods → PayOS**.

Because the confirmation arrives asynchronously from the gateway, the module is built around three
paths: redirect, webhook and reconciliation.

```mermaid
sequenceDiagram
    participant C as Customer
    participant S as Storefront
    participant P as payOS
    participant B as Bank
    C->>S: chooses PayOS, places order
    S->>P: create payment link (order code, amount in VND)
    P-->>S: checkout URL and VietQR
    S-->>C: redirect to payOS
    C->>B: scans QR or transfers the amount
    B-->>P: money received
    P->>S: webhook with signature
    S->>S: verify checksum, update order and transaction
    S-->>C: return page shows the final status
```

**Admin**

- **Stores → Configuration → Sales → Payment Methods → PayOS** — Active, Title, Order Status,
  Client ID, API Key, Checksum Key, VND rate, allowed countries, sort order, and reconciliation
  settings (enabled, batch size, attempts, minimum age).
- **Sales → payOS Transactions** — grid and detail view of every payment attempt, with payment link
  id, reference, amount, status and raw response.

**Behaviour**

- `Controller/Checkout/Redirect` creates the payment link and redirects the customer.
- `Controller/Webhook/Index` receives the gateway callback, verifies the checksum and handles the
  payload idempotently; the route is excluded from form-key validation and always answers 200.
- `Controller/Checkout/ReturnAction` renders the page the customer returns to; caching is disabled
  for it through `Plugin/PageCache`.
- `Cron/ReconcilePayments` runs every 10 minutes and re-checks transactions that are still pending,
  so a lost webhook does not leave an order unpaid.
- `Observer/OrderCancelAfter` cancels the payment link when the order is cancelled.
- Table `company_payos_transaction` stores the mapping between order and payment link.

**Note** — the webhook URL must be public and HTTPS, for example
`https://shop.example.com/payos/webhook`, registered once through the payOS `confirm-webhook` API
with the same Client ID, API Key and Checksum Key that are stored in Magento.

---

# 6. Company_QuoteRequest

Large orders, custom sizes and business projects rarely go through a cart. This module gives the
shop a proper quotation channel: the customer describes what is needed, the sales team prices it,
and the accepted quotation becomes a normal Magento order.

```mermaid
flowchart TD
    A[Customer at /quoterequest or product page link] --> B[Request: items, quantities, custom description, attachments]
    B --> C[Admin reviews, assigns, adds internal notes]
    C --> D[Quotation draft: line prices, shipping, installation, terms, validity]
    D --> E[Send to customer - email with secure link]
    E --> F{Customer decision}
    F -->|Accept| G[Order created with the quote items, payment and shipping method]
    F -->|Reject| H[Request closed]
    D --> I[Cron ExpireQuotations every 15 minutes]
    I --> J[Quotation marked Expired when validity passes]
    G --> K[Customer pays by COD, bank transfer or payOS]
```

**Admin**

- **Quote Management → Quote Requests** — list, filter by status, open a request, assign an owner,
  add notes, download attachments, create the quotation.
- **Quote Management → Quotations** — draft, send, view, and convert to an order.
- **Stores → Configuration → Quote Management → Request a Quote**

| Group | Fields | Demo value |
|---|---|---|
| General | enabled, quotation validity, guest link validity, attachment limits, payment and warranty terms | Yes, 15 days, 30 days, 5 files / 5 MB / jpg,png,webp,pdf |
| Order conversion | custom line SKU, installation SKU, payment method, shipping method, auto-link payOS | `QR-CUSTOM-LINE`, `QR-INSTALLATION`, checkmo, Quote Delivery |
| Email | sender identity and four templates | received, quotation sent, accepted, rejected |
| Carrier | Quote Delivery | Used when the quotation becomes an order |

**Data** — `company_quote_request`, `company_quote_request_item`, `_attachment`, `_note`,
`_assignment`, `_status_history`, `_quotation`, `_quotation_item`, `_audit_log`.

**Storefront** — the form at `/quoterequest` works for guests as well as customers, accepts
attachments and confirms by email; product pages carry a “Request a quote” link; the secure guest
link opens the quotation with **Accept** and **Reject** actions; the quotation document template can
be printed or saved as PDF from the browser.

**Automation** — cron `company_quote_request_expire` runs every 15 minutes and moves quotations past
their validity date to Expired.

---

# 7. Theme `Company/Modern`

A child theme of Luma, 35 files, created to give the store a calmer, editorial look while keeping
every native Magento feature working.

| Area | What is inside |
|---|---|
| `theme.xml`, `registration.php` | Theme declaration, parent `Magento/luma` |
| `Magento_Theme/layout/default.xml` | Rebuilds the header and footer from custom blocks, adds mega menu, search, minicart and sign-out, loads Fraunces and Inter fonts |
| `Magento_Theme/layout/cms_index_index.xml` | Homepage layout |
| `Magento_Theme/templates/shell/` | `header.phtml`, `nav.phtml`, `footer.phtml`, `search.phtml`, `util-bar.phtml` |
| `Magento_Theme/templates/home/` | `hero.phtml`, `featured.phtml`, `rooms.phtml`, `services.phtml`, `cta.phtml` |
| `Magento_Catalog/templates/product/list*.phtml` | Product card, grid and list rendering, badges, swatches |
| `Magento_LayeredNavigation/templates/layer/` | Filter block, price slider, swatch options, mobile drawer |
| `Magento_Customer/templates/account/link/logout.phtml` | Sign-out link in the header |
| `web/css/source/` | `_tokens`, `_base`, `_shell`, `_home`, `_cms`, `_catalog`, `_checkout`, `_ui` |
| `web/js/` | `price-slider.js`, `filter-drawer.js` |

**Design decisions worth knowing**

- A single token file holds colours, spacing, typography and breakpoints, so the rest of the LESS
  reads as design decisions rather than magic numbers.
- Typography is 16px base with a display serif for headings, uppercase small labels for structure,
  and a 1440px content container aligned with the header.
- All primary actions share one button style; secondary actions are text links, so the interface has
  a single visual hierarchy across catalogue, product, cart and CMS pages.
- The mobile experience has its own behaviour: the mega menu becomes a scrollable row, the filter
  becomes a full-screen drawer that can be opened and closed repeatedly, and list mode still
  renders as two-column cards.
- CMS pages received their own typography scale so policy pages read like an editorial page instead
  of raw HTML.

---

# 8. Store settings the modules depend on

The modules do not ship store configuration, they read it. Three settings matter when the package is
installed elsewhere:

- **Base currency** — payOS receives the amount in VND, converted with
  `payment/payos/vnd_rate`; the demo runs on USD with a rate of 25 000.
- **Email identities** — installation booking and quotations send through `sales`
  (*Stores → Configuration → General → Store Email Addresses*), so that identity must be valid.
- **Payment method for converted quotations** — `checkmo` by default
  (`quote_request/order/payment_method`); any enabled offline method works.

Tax classes, delivery rates, promotions and customer groups are ordinary Magento configuration,
unrelated to the module code; this package neither provides nor requires any of them.

# 9. Documentation for a new installation

| Document | Content |
|---|---|
| [`docs/01-requirements.md`](docs/01-requirements.md) | Platform, PHP extensions, services, data prerequisites |
| [`docs/02-installation.md`](docs/02-installation.md) | Copy, enable, deploy, theme assignment, cron, reindex |
| [`docs/03-module-setup.md`](docs/03-module-setup.md) | Every configuration path with demo values |
| [`docs/04-payos.md`](docs/04-payos.md) | Credentials, webhook registration, testing |
| [`docs/05-troubleshooting.md`](docs/05-troubleshooting.md) | Symptom-to-cause table |
| [`docs/06-checklist.md`](docs/06-checklist.md) | Acceptance checklist |

# 10. Operational notes

- Cron must run every minute: PayOS reconciliation, installation reconciliation and quotation
  expiry all depend on it.
- After changing LESS or templates, rebuild static content and flush the cache; after changing PHP
  classes of blocks, helpers or plugins, restart PHP-FPM so OPcache picks up the new code.
- The payOS webhook must be reachable over HTTPS; the return page and the webhook route are
  excluded from cache and form-key validation respectively.
- The hero image and other uploaded images live under `pub/media` and are not part of this package.

---

# 11. Demo

| | |
|---|---|
| Storefront | https://havenwood.click/ |
| Admin panel | https://havenwood.click/admin/ |

Review access to the admin panel is provided separately by the project owner. No credentials are
stored in this repository.
