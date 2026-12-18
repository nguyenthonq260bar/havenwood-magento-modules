# 02 — Installation

The package contains five modules and one theme. Nothing in `vendor/` is modified, so a standard
Magento deployment is enough.

```mermaid
flowchart LR
    A[Copy files] --> B[Enable modules]
    B --> C[setup:upgrade]
    C --> D[di:compile]
    D --> E[static deploy]
    E --> F[Assign theme]
    F --> G[Configure modules]
    G --> H[Reindex and verify]
```

## 1. Copy the files

Place the module directories under `app/code/Company/` and the theme under
`app/design/frontend/Company/` of the Magento root:

```
app/code/Company/DimensionFilter
app/code/Company/HomeContent
app/code/Company/InstallationBooking
app/code/Company/PayOS
app/code/Company/QuoteRequest
app/design/frontend/Company/Modern
```

Set ownership and permissions to match the rest of the installation, for example:

```bash
chown -R <web-user>:<web-user> app/code/Company app/design/frontend/Company
```

## 2. Enable the modules

`Company_QuoteRequest` depends on `Company_PayOS`, so enabling the quotation module pulls the payment
module in automatically. Enable all five explicitly to keep the module list deterministic:

```bash
bin/magento module:enable \
  Company_DimensionFilter \
  Company_HomeContent \
  Company_InstallationBooking \
  Company_PayOS \
  Company_QuoteRequest
```

## 3. Run the deployment steps

```bash
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento setup:static-content:deploy -f en_US --theme Company/Modern --theme Magento/backend
bin/magento cache:flush
```

`Magento/backend` must be part of the static deployment. `setup:upgrade` clears `pub/static`, and a
frontend-only deployment afterwards leaves the admin panel without CSS and JavaScript.

If the installation runs in production mode, restart PHP-FPM after `di:compile` so OPcache loads the
new classes.

## 4. Create database objects

Database tables are declared in `etc/db_schema.xml` for each module and are created by
`setup:upgrade`. Nothing has to be imported manually.

| Module | Tables |
|---|---|
| InstallationBooking | `company_installation_quote_data`, `company_installation_booking`, `company_installation_booking_history` |
| PayOS | `company_payos_transaction` |
| QuoteRequest | `company_quote_request`, `company_quote_request_item`, `company_quote_request_attachment`, `company_quote_request_note`, `company_quote_request_assignment`, `company_quote_request_status_history`, `company_quote_request_quotation`, `company_quote_request_quotation_item`, `company_quote_request_audit_log` |

## 5. Assign the theme

**Content → Design → Configuration → (store view) → Design Theme → `Company/Modern` → Save**, then:

```bash
bin/magento cache:flush
```

The theme's `theme.xml` declares `Magento/luma` as parent, so Luma must be present (it is part of a
standard Magento installation).

## 6. Enable cron and consumers

The three scheduled jobs depend on Magento cron:

| Job | Schedule | Purpose |
|---|---|---|
| `company_payos_reconciliation` | every 10 minutes | Re-check pending payOS transactions |
| `company_quote_request_expire` | every 15 minutes | Move expired quotations to Expired |
| `company_installation_booking_reconcile` | daily 02:00 | Create missing bookings for placed orders |

```bash
# verify the schedule is registered
bin/magento cron:run --group=default
bin/magento queue:consumers:list
```

Start the consumers required by the installation (`async.operations.all` covers bulk operations).

## 7. Reindex

```bash
bin/magento indexer:reindex
```

Reindex is required after installation and after enabling the dimension attributes, otherwise the
category pages and the search results are empty.

## 8. Verification

```bash
bin/magento module:status Company_DimensionFilter Company_HomeContent \
  Company_InstallationBooking Company_PayOS Company_QuoteRequest
bin/magento setup:db:status
bin/magento config:show design/theme/theme_id --scope=stores --scope-code=default
```

Then open the storefront and walk through the checks in
[06-checklist.md](06-checklist.md).
