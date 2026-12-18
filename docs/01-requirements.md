# 01 — Requirements

Everything below must be true before the modules can behave the way they do on the original
installation.

## 1. Platform

| Component | Requirement |
|---|---|
| Magento | 2.4.9 Community Edition (2.4.7+ should work, not tested) |
| PHP | 8.5 (8.3 minimum for Magento 2.4.9) |
| Database | MySQL 8.4 |
| Search engine | OpenSearch 2.x or 3.x (tested with 3.0.0) |
| Message queue | RabbitMQ (async operations, bulk actions) |
| Cache / session | File cache is enough; the package does not depend on Redis |
| Web server | nginx or Apache with Magento standard rewrite rules |
| Cron | Magento cron running every minute |
| Theme | Child theme of `Magento/luma` (`Company/Modern`) |

```mermaid
flowchart LR
    A[nginx] --> B[PHP-FPM 8.5]
    B --> C[MySQL 8.4]
    B --> D[OpenSearch]
    B --> E[RabbitMQ]
    B --> F[File cache and sessions]
    G[Cron every minute] --> B
```

## 2. PHP extensions

Magento's own list is required (`bcmath`, `ctype`, `curl`, `dom`, `gd`, `hash`, `iconv`, `intl`,
`json`, `libxml`, `mbstring`, `openssl`, `pdo_mysql`, `simplexml`, `soap`, `sockets`, `sodium`,
`tokenizer`, `xmlwriter`, `xsl`, `zip`, `zlib`).

The modules add no extension of their own. They do rely on:

- `sodium` — password and encrypted configuration values (Magento 2.4 default)
- `intl` — number and currency formatting for prices and the price slider
- `gd` — image resizing for product cards and the hero image

Recommended limits: `memory_limit` 2 GB for CLI, 1.5 GB for PHP-FPM; `max_execution_time` 1800 for
CLI deployments.

## 3. Magento configuration prerequisites

| Setting | Why |
|---|---|
| Cron running every minute | payOS reconciliation every 10 minutes, installation reconciliation daily, quotation expiry every 15 minutes |
| Queue consumers running | Bulk actions and async operations; the demo uses `amqp` with RabbitMQ |
| Search engine configured and indexed | Category pages, colour swatches and size filter return nothing without an index |
| Base currency | USD in the demo; payOS converts the order total to VND using `vnd_rate` |
| Theme `Company/Modern` assigned | All storefront templates and styles come from this theme |
| CMS home page | A CMS page assigned as the store home page, because the homepage is rendered by the theme |

```bash
# health check on the target machine
bin/magento cron:run
bin/magento indexer:status
bin/magento config:show web/unsecure/base_url
bin/magento config:show design/theme/theme_id
```

## 4. Data prerequisites

Two modules read product data that Magento does not create by default.

### 4.1 Dimension attributes (DimensionFilter)

The size filter needs three product attributes with these exact codes:

| Attribute code | Type | Used as |
|---|---|---|
| `width_cm` | decimal | maximum width |
| `depth_cm` | decimal | maximum depth |
| `height_cm` | decimal | maximum height |

The module ships a data patch (`EnableDimensionFilterable`) that marks them as filterable, but it
cannot create them. If the attributes do not exist, the filter block renders with empty results.
Either import the catalogue that defines them or create them in
**Stores → Attributes → Product → Add New Attribute**, then run:

```bash
bin/magento indexer:reindex catalog_product_attribute catalogsearch_fulltext
```

### 4.2 Installation option (InstallationBooking)

The booking widget requires a product custom option whose **SKU is `INSTALL`**
(on the product page: **Customizable Options → Add Option → SKU = INSTALL**, checkbox or fixed price).
The SKU is configurable under the module settings; the default is `INSTALL`.

With `Require Installation Product Option = No` the widget is shown for every cart, which is the
setting used for the demo. With `Yes`, only carts containing that option show the widget.

### 4.3 Quotation placeholders (QuoteRequest)

The quotation-to-order conversion creates two placeholder order lines whose SKUs come from
configuration: `QR-CUSTOM-LINE` for a custom item and `QR-INSTALLATION` for installation. These SKUs
do not need to exist in the catalogue; keep them unique so they never collide with real products.

The carrier **Quote Delivery** (`quotedelivery`) is registered by the module and appears at checkout
once the module is enabled. The payment method used for converted orders is `checkmo` by default —
make sure that method is enabled, or change the configuration value.

## 5. Access and URLs

| Requirement | Detail |
|---|---|
| Public HTTPS URL | Needed by payOS webhook and by the guest quotation link |
| Webhook route | `https://<your-domain>/payos/webhook` must be reachable from the internet |
| Admin access | To configure modules and to run the quote and booking workflows |
| File permissions | `var/`, `generated/`, `pub/static/`, `pub/media/` writable by the web user |
