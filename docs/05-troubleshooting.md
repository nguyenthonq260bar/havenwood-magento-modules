# 05 — Troubleshooting

## Feature is missing on the storefront

| Symptom | Check |
|---|---|
| Homepage shows no hero image | `havenwood_home/hero/image` is set and `pub/media/havenwood/home/` is readable |
| Homepage blocks are missing | Section toggles under *Sections* are enabled and the CMS page is assigned as home page |
| Mega menu is empty | Categories exist, are active and included in the menu; `Company_HomeContent` is enabled |
| Footer link groups are empty | `Company_HomeContent` enabled and the theme is `Company/Modern` |
| “Filter by Size” shows but never filters | `width_cm`, `depth_cm`, `height_cm` attributes exist and are filterable; reindex `catalog_product_attribute` |
| Category page has no products after installation | Search engine configured and `catalogsearch_fulltext` reindexed |
| Colour swatches are empty | Swatch attributes have options with values, and the swatch attribute is set to filterable |
| Installation widget does not appear at checkout | Module enabled, cart not empty, and either `require_install_option = No` or the cart contains the `INSTALL` option |
| No booking created after placing an order | Cron running; check `company_installation_booking_reconcile` in `cron_schedule` |
| Quotation form returns an error | Attachment limits (`max_attachments`, size, extensions) and writable `pub/media` |
| Quotation email does not arrive | Sender identity `sales` configured; mail transport working |
| “Request a quote” link missing on product page | `catalog_product_view.xml` layout present in the theme/module and cache flushed |

## Styling looks like default Magento

- The theme is not assigned to the store view.
- Static content was deployed without `--theme Company/Modern`.
- Less changes are cached: rebuild static content and flush the cache.
- Admin panel lost its styling after an upgrade: deploy `Magento/backend` as well.

## Payment problems

See [04-payos.md](04-payos.md) section 7.

## Scheduled jobs do not run

```bash
bin/magento cron:run --group=default
bin/magento cron:run --group=index
```

Then inspect `cron_schedule` for `error` or `missed` entries. Without cron, payOS reconciliation,
quotation expiry and installation reconciliation stay idle.

## Configuration was changed but the site did not change

```bash
bin/magento cache:flush
```

If the change was in PHP code (blocks, helpers, plugins), restart PHP-FPM so OPcache is refreshed;
`opcache.revalidate_freq` delays the change by up to a minute otherwise.

## Where the logs are

| Log | Content |
|---|---|
| `var/log/system.log` | payOS reconciliation summaries, webhook results, general notices |
| `var/log/exception.log` | Exceptions with stack traces |
| `var/report` | Report files referenced by the storefront error page |
| `var/log/payment.log` | Payment debug output when enabled |
