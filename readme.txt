=== StoreCockpit – All-in-One Store Manager for WooCommerce ===
Contributors: themexplosion, arafatjamil01, mominkhan08
Tags: woocommerce, order management, inventory, invoice, bangladesh
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Run your WooCommerce store from one mobile-friendly panel: orders, products, stock, invoices, fake-order blocking, delivery charges and analytics.

== Description ==

StoreCockpit puts the daily work of a small WooCommerce store in one panel that works well on a phone. It is built for stores that sell cash on delivery and ship by courier, with Bengali and English screens, but every feature works for any WooCommerce store.

Everything is a module you can switch on or off. A switched-off module loads no code and does nothing.

**Dashboard and orders**

* Today's sales and orders (with yesterday for comparison), pending orders, low stock, and a list of what needs attention.
* Order list with status filters and search by name, phone or order number.
* Order details with tap-to-call, status change, order notes and the cash to collect on delivery.

**Products and stock**

* Search products by name or SKU and change price, sale price, stock and visibility right in the list, including the variations of products you already have.
* Add and edit products: pictures and a gallery, categories, brands, and move to the trash.
* Low-stock and out-of-stock lists with one-tap plus and minus buttons, and a threshold you set.

**Receipts**

* A4 invoice and packing slip as a print view, with your store name, address and logo. Bengali text prints correctly.
* Print buttons on the order screen and in the WooCommerce order list. Themes can override the templates.

**Fake order protection**

* A blocklist for phone numbers, IP addresses and email addresses, with a clear message for blocked customers.
* An optional limit on orders per phone number and IP address within a time window (off by default).
* One tap on the order screen to block or unblock a customer.
* Works with the classic checkout and the Checkout block.

**Checkout**

* A shorter checkout form: hide fields you do not need and reorder the rest (classic checkout).
* Bangladeshi mobile number check for customers whose country is Bangladesh; numbers are saved as 01XXXXXXXXX.

**Delivery and couriers**

* Delivery charge by district or area (for example inside and outside Dhaka) as a WooCommerce shipping method, with an optional free-delivery amount.
* Delivery zones with their own charges, managed in the panel.
* Send an order to Steadfast Courier, Pathao Courier or RedX from the order screen with one tap (connect the account once under Delivery), and check the parcel's delivery status (Steadfast can also report it automatically). Courier booking is built for Bangladesh, so it is shown to stores based in Bangladesh (other stores can switch it on under Delivery). Save the tracking number of any other courier by hand. Other couriers can be added by plugins through a documented interface.

**Analytics**

* WooCommerce's own Analytics figures in one place: Overview, Revenue, Products, Categories, Coupons, Taxes and Customers, for today, the last 7 or 30 days, this month or any dates you pick, compared with the period before or the same period last year.
* Charts you can switch between lines and bars, tables you can sort, hide columns of, page through and download as CSV.
* Payment methods for the period, and a CSV file of its orders.

**StoreCockpit Pro**

The Pro edition adds bulk edit, product import and export, variable products, stock history and thermal receipts, and is where stronger fake-order checks will come. The free edition is complete on its own and has no time limit.

**Works like an app**

* Add the panel to your phone's home screen. Only the plugin's own files are cached; order and product data are never stored offline.


== Screenshots ==

1. Analytics overview: sales, refunds, orders and customers for the last 30 days, compared with the 30 days before, with a chart you can switch between lines and bars.
2. Analytics revenue: the same figures day by day in a table you can sort, hide columns of, page through and download as CSV.
3. The product list: change price, stock and visibility right in the list.
4. The Modules screen: switch features on or off; the Pro modules are shown locked.
5. The panel on a phone.

== Installation ==

1. Install and activate WooCommerce (version 8.2 or newer).
2. Upload the `storecockpit` folder to `/wp-content/plugins/`, or install it from the Plugins screen, and activate it. (If you also install StoreCockpit Pro, switch both on: Pro does the work and the free plugin pauses itself.)
3. Open **StoreCockpit** in the admin menu. On the **Modules** screen switch on what you need.

On a phone, open the same page and use your browser's "Add to Home Screen".

== Frequently Asked Questions ==

= What is the difference between StoreCockpit and StoreCockpit Pro? =

The free plugin is complete on its own and has no time limit. Pro adds bulk edit, product import and export, variable products, stock history and thermal receipts, and is where stronger fake-order checks will come. Pro is a separate plugin; you can keep both installed and switched on, and while Pro is on, the free plugin pauses itself and Pro does the work.

= Does Analytics need anything special? =

It shows WooCommerce's own Analytics figures, so WooCommerce Analytics must be switched on (it is by default) and its data must be imported. If it has not been imported yet, the screen says so and links to WooCommerce.

= Does it work with HPOS (High-Performance Order Storage)? =

Yes. Orders and products are only read and changed through WooCommerce's own functions.

= Does it work with the Checkout block? =

The blocklist, order limit and phone check work with both checkouts. Hiding and reordering fields works on the classic checkout.

= Does it slow down my store? =

A switched-off module loads nothing. Admin files load only on the StoreCockpit page, and the front end of your store is untouched unless you switch on a module that changes it (Checkout, Delivery).

= Which languages does the panel speak? =

English and Bengali are always available. Translations for Spanish, French, German, Brazilian Portuguese, Hindi, Indonesian, Turkish and Simplified Chinese are included too; a site admin adds them under Language → "Add or remove languages". Each person picks their own panel language, and it changes without reloading the page. The rest of wp-admin and your storefront keep the site language. Any other WordPress language can be added as well; its StoreCockpit text shows in English until a storecockpit-{locale}.mo file is added to wp-content/languages/plugins.

= What happens to my data if I delete the plugin? =

Nothing is deleted by default. In the General settings you can choose to remove StoreCockpit's own data (its settings and the blocklist) when the plugin is deleted. Your orders, products and customers are never touched.

== Privacy ==

StoreCockpit does not load scripts, fonts or images from other sites and does not track visitors. It contacts an outside service only when you connect a courier (see External services).

It stores this on your own site:

* The blocklist you create (phone numbers, IP addresses or email addresses and your reason).
* While the fake-order module is active, the phone number (in a standard form) and the visitor's IP address are saved with each new order as order meta, so repeat orders can be counted. Please mention this in your store's privacy policy.
* Courier name and tracking number you enter for an order, and, if you connect a courier, its keys (Steadfast API key and secret key, Pathao client ID, client secret and tokens, RedX token), stored in the options table of your own site.
* Its settings.

== External services ==

**Steadfast Courier** (optional; nothing is sent until you save your Steadfast keys under Delivery). It books parcels and tells you their delivery status.

* When: when you save the keys (a balance request), when you press "Check balance", when you send an order to Steadfast Courier, and when you check a parcel's status.
* What is sent: your API key and secret key (as request headers); for a parcel, the order number (as the invoice code), the customer's name, mobile number and delivery address, the amount to collect and the delivery note. Nothing else.
* Where: Steadfast Courier's merchant API at portal.packzy.com, run by Steadfast Courier Ltd (https://steadfast.com.bd/). Terms of service: https://steadfast.com.bd/terms-and-condition - Privacy policy: https://steadfast.com.bd/privacy
* Coming back: if you set the web address and token shown under Delivery as the webhook in your Steadfast account, Steadfast sends the consignment number and the new status to your site when a parcel changes state. Requests without the token are refused.

**Pathao Courier** (optional; nothing is sent until you connect Pathao under Delivery). It books parcels and tells you their delivery status.

* When: when you connect (a login request, then a request for your Pathao stores), whenever the saved login has to be renewed, when you send an order to Pathao, and when you check a parcel's status.
* What is sent: your client ID, client secret, e-mail and password once, to log in (the password is not saved; only the access and refresh tokens Pathao returns are kept); then the access token as a request header; for a parcel, the order number, the customer's name, mobile number and delivery address, the item names and count, the weight, the amount to collect and the delivery note. Nothing else.
* Where: Pathao Courier's merchant API at api-hermes.pathao.com (or courier-api-sandbox.pathao.com when you tick test mode), run by Pathao Ltd (https://pathao.com/). Terms of service: https://pathao.com/terms/ - Privacy policy: https://pathao.com/privacy/

**RedX** (optional; nothing is sent until you save your RedX token under Delivery). It books parcels and tells you their tracking status.

* When: when you save the token (a test request), when you send an order to RedX, and when you check a parcel's status.
* What is sent: your API access token (as a request header); for a parcel, the customer's name, mobile number and delivery address, the order number (as the invoice ID), the amount to collect, the order value, the weight and the delivery note. Nothing else.
* Where: RedX's open API at openapi.redx.com.bd, run by REDX (https://redx.com.bd/). Terms and conditions: https://redx.com.bd/terms-n-conditions/ - Privacy policy: https://redx.com.bd/privacy-policy/

== Source code ==

The panel's JavaScript in `assets/bundle/` is compiled (minified) from readable sources. The sources are included in this plugin, in `src/` and `modules/*/src/`, and are also public at https://github.com/momin-a-khan/storecockpit-free (branch `main`). The panel is React, on the React that WordPress ships.

To build it yourself: install Node.js 18 or newer, then run `npm install` and `npm run build` in the plugin folder. The webpack setup is in `webpack.config.js` and the packages are listed in `package.json` and `package-lock.json`. The CSS in `assets/css/` and the service worker in `assets/pwa/` are not compiled.

== Changelog ==

= 1.0.0 =
* First release: a mobile-friendly panel for orders, products, stock, receipts, delivery, fake-order protection and analytics.
* Analytics (Overview, Revenue, Products, Categories, Coupons, Taxes, Customers) with compare, charts, sortable tables and CSV.
* Delivery zones, product add and edit, categories and brands in the panel.
* Language switch without reloading, light and dark themes, notifications, and translations for 9 languages.

== Upgrade Notice ==

= 1.0.0 =
First release.
