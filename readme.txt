=== TARGT Landed – Inventory Forecasting & Reorder Planning ===
Contributors: codemasterydevelopers
Tags: woocommerce, inventory, forecasting, stock, suppliers
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 0.3.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sales and stock analysis and demand forecasting for WooCommerce, built around supplier lead times and true landed cost.

== Description ==

TARGT Landed adds one menu (Landed) to your WooCommerce admin:

* **Sales** – revenue, orders, units and order value against a comparison period, revenue chart (bars or trend), a Today view, top products, recent orders.
* **Products** – ABC ranking, rising and declining products, dead stock and the cash tied up in it, margin on landed cost.
* **Stock** – stock value, out-of-stock and at-risk products, days of stock left against each supplier's lead time, order-by dates, estimated lost sales.
* **Suppliers** – lead time, order cycle, safety stock, currency, duty, freight and clearing, and exactly which products you buy from each.
* **Settings** – which order statuses count as sales, default lead time and safety stock, exchange rates for landed cost.

Every feature works for every product in your store. There are no limits, accounts or licence keys.

Built for stores that import: long lead times, landed cost in your own currency, and forecasts that ignore days a product was out of stock.

= TARGT Landed Pro =

TARGT Landed Pro is a separate, paid add-on that adds purchasing: reorder suggestions rounded to MOQ and carton size, purchase orders, a weekly digest email, a container fill planner, a cash-flow view of supplier payments and live exchange rates. You don't need it to use anything described above. See https://targtsales.com/landed/

The free plugin has a Landed Pro screen in the Landed menu, a "Get Pro" link on the Plugins screen and two short hints (on Stock and Settings) that describe the add-on. They link to the TARGT website, never limit a free feature, and disappear once Landed Pro is active.

= Data and privacy =

Landed reads the WooCommerce Analytics tables inside your own database and stores its results in its own tables. It makes no requests to outside services, sends no emails and collects no usage data.

= REST API =

The endpoint `/wp-json/landed/v1/summary` returns a sales and stock summary, for example for a mobile app or dashboard. It needs a user who can manage WooCommerce, authenticated with a WordPress Application Password or a logged-in cookie and nonce. `/wp-json/landed/v1/stock` lists products by stock status.

== Frequently Asked Questions ==

= My dashboards are empty =

Landed reads sales from WooCommerce Analytics. Import your historical orders once under WooCommerce → Analytics → Settings → Import historical data, then click Refresh in Landed.

= Is my data deleted when I remove the plugin? =

Only if you tick "Delete all Landed data when I delete the plugin" under Landed → Settings. Otherwise your suppliers and costs are kept so nothing is lost if you reinstall. WooCommerce orders, products and stock are never changed by deleting Landed.

== Installation ==

1. Install Landed from Plugins → Add New, or upload the `targt-landed` folder to `/wp-content/plugins/`.
2. Activate. Landed runs its first forecast within a minute.
3. If your dashboards are empty, import historical orders under WooCommerce → Analytics → Settings → Import historical data.
4. Add your suppliers under Landed → Suppliers and link products by category or on each product's Inventory tab.
5. Turn on "Manage stock" for products you want stock analysis on.

== How the forecast works ==

For every simple product and variation:

* Daily demand = 0.2 × last 7 days + 0.4 × last 30 days + 0.4 × last 90 days (days out of stock are excluded).
* Seasonality = last year's next 90 days ÷ last year's previous 90 days, between 0.5 and 2.0.
* A product is flagged when stock plus stock on order covers less than lead time + safety stock + the warning buffer.

== Changelog ==

= 0.3.3 =
* New Landed Pro screen in the Landed menu that lists what the paid add-on adds, with a link to plans and pricing.
* "Get Pro" link on the Plugins screen, and short Landed Pro hints on the Stock and Settings screens.
* All of these are hidden while Landed Pro is active. Every free feature works exactly as before, and the plugin still contacts no outside service.

= 0.3.2 =
* Security: every admin request that reads input now checks a nonce and the user's capability. The Sales chart style is saved through its own nonced action, and filters, search and paging links carry a nonce.
* Security: all database queries use $wpdb->prepare() with placeholders, including table names (%i) and order status lists.
* Notices after saving are kept server-side instead of being passed in the URL.
* Product and variation fields are saved only after WooCommerce's own nonce is verified.

= 0.3.1 =
* Renamed to TARGT Landed (slug and text domain `targt-landed`).
* Hardened sanitization of all submitted form data, including settings passed to add-ons.

= 0.3.0 =
* Landed is now fully free: every product is analysed, with no plan limits and no licence key.
* Purchasing, purchase orders, cash flow, live exchange rates and the weekly digest moved to the separate Landed Pro add-on. Your suppliers, costs and purchase orders are kept.
* Landed no longer contacts any outside server. Updates come from WordPress.org.
* Deleting the plugin also removes leftover cache entries from earlier versions.

= 0.2.7 =
* Settings: link to manage your account.

= 0.2.6 =
* Pro: new Cash flow screen. Every supplier payment (deposit, balance, freight/duty/clearing) week by week for sent and suggested orders, against your typical weekly sales.
* Pro: payment terms per supplier, and mark payments paid on each purchase order.

= 0.2.5 =
* Purchasing: step-by-step setup checklist until your first purchase order.
* Purchasing: clear messages when a supplier has no products linked, or nothing to order yet (with the next order date).

= 0.2.4 =
* Suppliers: tick exactly which products you buy from each supplier, with search, category filter and their price per product. New suppliers open straight on this list.

= 0.2.3 =
* Forecast: days a product was out of stock no longer drag its forecast down, so out-of-stock items are reordered in the right quantity.
* Forecast: sizes and colours of one product share one seasonal pattern; small sellers no longer swing on a handful of sales.
* New status "Runs out before delivery" when stock is on order but the shelf empties before it lands.
* Purchasing: explains seasonal adjustments and warns when a supplier's minimum order means many months of stock.
* Stock: sales shown per month; free plan says which products are included.
* Products: out-of-stock items no longer listed as "declining"; rising/declining ignores tiny sellers.
* Suppliers: warning when a supplier's currency has no exchange rate.
* Weekly digest and app compare like with like (full days, same time of day).
* Your data is kept when the plugin is deleted, unless you choose otherwise in Settings.

= 0.2.2 =
* Settings: shows when a cancelled plan ends (or a failed payment) instead of a renewal date.

= 0.2.1 =
* Sales: new Today view (hourly chart, today's orders, compared with yesterday at the same time).
* Sales: Bars / Trend switch – actuals as a line chart.

= 0.1.0 =
* First release.
