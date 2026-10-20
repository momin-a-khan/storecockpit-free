# StoreCockpit – All-in-One Store Manager for WooCommerce (free)

Run your WooCommerce store from one mobile-friendly panel: orders, products, stock, invoices, fake-order blocking, delivery charges and analytics. This is the free edition; it is complete on its own and has no time limit.

- Panel that works well on a phone (and on a computer), light and dark themes, 9 languages.
- Orders, products (add, edit, gallery, categories, brands), stock, A4 invoice and packing slip, delivery zones and charges.
- Steadfast Courier: connect your account once, then send an order to Steadfast with one tap and follow its delivery status (an outside service, used only when you connect it).
- Fake-order protection: a blocklist and an order limit per phone number.
- Analytics: Overview, Revenue, Products, Categories, Coupons, Taxes and Customers, compared with the period before or last year, with charts, sortable tables and CSV.
- The paid **StoreCockpit Pro** adds bulk edit, product import and export, variable products, stock history and thermal receipts. Pro is a separate plugin; install both and switch both on: Pro does the work and this plugin pauses itself.

## Install

Download this repository as a zip (or clone it into `wp-content/plugins/`), then activate **StoreCockpit** on the Plugins screen. WooCommerce 8.2 or newer is needed, and PHP 7.4 or newer.

## Build from source

The panel is written in React (on the React that WordPress ships). The compiled files are in `assets/bundle/`; the sources are in `src/` and `modules/*/src/`.

```
npm install
npm run build
```

## Files

This repository is generated from the main StoreCockpit source by `bin/publish-lite.sh`; it holds exactly what the free plugin ships. Please do not edit it by hand. License: GPL v2 or later.
