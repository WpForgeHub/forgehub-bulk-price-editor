=== ForgeHub Bulk Price Editor ===
Contributors: wpforgehub
Tags: woocommerce, bulk price editor, stock editor, sale price, hpos
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Bulk edit WooCommerce regular prices, sale prices, and stock levels in one table with dry-run preview. HPOS compatible, zero bloat.

== Description ==

**ForgeHub Bulk Price Editor** lets WooCommerce store owners filter products by category, stock status, or product type and bulk update regular prices, sale prices, and stock quantities from a single fast table—complete with a zero-risk **Dry-Run Change Preview** before touching the database.

Built natively on WooCommerce CRUD APIs with full High-Performance Order Storage (HPOS) compatibility and zero external dependencies.

### Key Features (Free Version)
* **Single-Table Product Filter**: Filter by product category, stock status (`In Stock`, `Out of Stock`, `On Backorder`), product type, or keyword search.
* **Flexible Regular & Sale Price Rules**: Increase or decrease by percentage or fixed amount, set a fixed price, set sale price as a percentage off regular price, or clear sale prices in bulk.
* **Bulk Stock Quantity & Status Updates**: Set, increase, or decrease stock counts and update stock status across selected products in one click.
* **Dry-Run Change Preview**: Inspect exact Old -> New price and stock diffs before committing a single change to your store.
* **Built-In Safety Guards & HPOS Ready**: Prevent negative prices, automatically clear invalid sale prices above regular price, and flush WooCommerce product transients cleanly.

### Pro Features (Separate Commercial Plugin)
Need variation-level editing, rollback safety, or automated sales? The separate commercial Pro edition is available at [WPForgeHub](https://wpforgehub.com/product/bulk-price-editor/) and is not bundled in this free plugin:
* **Variable Product Variation Bulk Editing**: Expand variable products to bulk update individual variations and auto-sync parent price ranges.
* **One-Click Rollback Snapshot**: Automatically snapshots previous prices and stock before every bulk edit so you can undo mistakes in one click.
* **Scheduled Campaign Pricing (WP-Cron)**: Schedule future sale start dates and automatic end-date reverts via native WP-Cron.
* **Psychological Price Rounding Rules**: Automatically round calculated prices to `.99`, `.95`, `.90`, nearest `.50`, or whole numbers.

== Installation ==

1. Upload the `forgehub-bulk-price-editor` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the **Plugins** menu.
3. Navigate to **Settings > Bulk Price Editor**, filter products, click **Preview Changes (Dry-Run)**, and apply your updates.

== Frequently Asked Questions ==

= Is this plugin compatible with WooCommerce HPOS? =
Yes. ForgeHub Bulk Price Editor declares full `custom_order_tables` compatibility and updates products strictly through WooCommerce CRUD methods.

= Does Dry-Run Preview modify any database values? =
No. Dry-Run Preview calculates exact before-and-after diffs in memory and displays them in a review table without saving anything until you click **Apply Changes to Selected**.

= What happens if a decrease rule would make a price negative? =
With the default safety guard enabled, prices are floored at `0.00` and sale prices greater than or equal to the regular price are automatically cleared.

= Does it send store data to any external server? =
Never. All queries and price calculations execute 100% locally inside your WordPress installation.

== Screenshots ==

1. ForgeHub Bulk Price Editor admin workspace with category/stock/type filters, bulk price and stock rules, dry-run diff preview, and product table.

== Changelog ==

= 1.0.0 =
* Initial stable release with category/stock/type filters, bulk regular price, sale price, and stock editor, dry-run change preview, HPOS compatibility, and Pro variation editing, one-click rollback snapshots, WP-Cron scheduled campaigns, and psychological price rounding.
