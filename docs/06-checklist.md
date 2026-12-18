# 06 — Acceptance checklist

Use this list after installing on a new machine. Every line is observable from the storefront or the
admin panel, without reading code.

## Storefront

- [ ] Homepage shows the configured hero image, eyebrow, title and both CTA buttons
- [ ] “Shop by room” tiles link to the room categories
- [ ] “New in the collection” shows products that have images
- [ ] SHOP mega menu opens on hover and on click, and closes when the pointer leaves
- [ ] Footer shows the four columns, social links and the configured copyright
- [ ] Category page shows products, toolbar, sorter, pager and the size filter
- [ ] Size filter narrows the list and keeps other filters usable
- [ ] Grid and list modes both render correctly; mobile always shows two-column cards
- [ ] Mobile: the Filter button opens a full-screen drawer and closes again, repeatedly
- [ ] Product page shows price, colour swatches, material selector and Add to Cart
- [ ] Cart shows subtotal, delivery options and free delivery above $200
- [ ] Checkout Shipping step shows the installation widget with date and time slots
- [ ] PayOS appears as a payment method and redirects to a QR page
- [ ] `/quoterequest` accepts a request with an attachment and confirms by email
- [ ] Guest quotation link opens the quotation with Accept and Reject
- [ ] CMS pages (shipping, returns, warranty, FAQ, terms) render with the theme typography
- [ ] A nonexistent URL shows the styled 404 page

## Admin

- [ ] Havenwood homepage configuration saves, including a WebP hero image
- [ ] Sales → Installation Bookings lists bookings and allows status changes
- [ ] Sales → payOS Transactions lists payment attempts and shows details
- [ ] Quote Management lists requests, allows a quotation to be created, sent and converted
- [ ] Emails appear in the configured transport for: booking update, quotation sent, quotation accepted
- [ ] `bin/magento cron:run` processes the three module jobs without errors
