=== Escalonix – Quantity Discounts for WooCommerce ===
Contributors: hvalero2001
Tags: woocommerce, quantity discount, tiered pricing, bulk discount, volume discount
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.6.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Visual tiered quantity discounts: percentage, amount or fixed unit price per product, tier cards, live struck-through price and cart nudges.

== Description ==

Reward bigger orders with quantity tiers set on each product: buy 3 and save 10 %, buy 10 and save 15 %.

* Tiers per product (simple and variable), as many as you need.
* Tier types: percentage off, amount off each unit, or fixed price per unit. Percentage tiers follow price changes automatically.
* Product page layouts: cards, options or table, with the current tier highlighted. Click a tier to set that quantity.
* Live product price: the regular price is struck through and the tier price and discount are shown as the quantity changes.
* "Add N more" hints on the product page and nudges in the classic cart and the Cart block.
* Struck-through original price in the classic cart and a savings summary in the Cart block.
* Shop badge on products with quantity discounts, and a "Quantity" column in the Products list.
* Campaigns: named discounts for the whole store, some categories (with subcategories) or some products, with exceptions. The same discount from the first unit (for example the whole store at −50 %) or quantity tiers, counted per product or mixing products of the campaign. Start and end dates, pause, duplicate.
* "Buy N, pay M" offers (3 for 2, 2 for 1…): they repeat, the cheapest units are free, and they can mix different products of the campaign.
* Who gets each campaign: everyone, logged-in customers or some user roles (wholesale prices, guests only…).
* When a product has several discounts, the customer always pays the lowest price; discounts are never added up.
* Its own "Quantity pricing" menu with Campaigns, Products with tiers and Settings.
* Each order line records the tier applied and the amount saved (order screen, emails, My Account).
* Main and accent colors, corner radius, unit name and all texts can be changed per store, with a live preview on the settings page.
* Variations can be counted together or separately.
* Compatible with HPOS and the Cart and Checkout blocks. No external requests and no tracking.

Translation ready: translations are managed on translate.wordpress.org.

== Installation ==

1. Upload the plugin zip in Plugins > Add New > Upload Plugin, or the folder to /wp-content/plugins/. WooCommerce must be active.
2. Activate it.
3. Settings: WooCommerce > Settings > Products > Quantity pricing.
4. Edit a product, open Product data > Quantity pricing and add tiers.

Use only one quantity-pricing plugin at a time.

== Frequently Asked Questions ==

= Does it work with the Cart and Checkout blocks? =

Yes. Prices are set before totals are calculated, which the Store API also uses.

= What happens to my tiers if I delete the plugin? =

Settings are removed; tiers saved on products are kept in case you reinstall. Define ESCALONIX_REMOVE_ALL_DATA as true in wp-config.php to remove them too.

== Screenshots ==

1. Tier cards on the product page: the current tier is highlighted and the product price is struck through.
2. Options layout on a phone.
3. Table layout.
4. Cart nudge and struck-through price in the cart.
5. Settings with the live preview.
6. Tiers on a product: percentage, amount off or fixed price per unit.
7. "Quantity tiers" column in the Products list.

== Changelog ==

= 0.6.1 =
* First release on WordPress.org. Directory banner and links use the new name. No changes to how the plugin works.

= 0.6.0 =
* New name: Escalonix. All internal names now use the "escalonix" prefix.
* Translations are no longer bundled; they come from translate.wordpress.org.
* The "WooCommerce is required" notice only appears on the Plugins screen.

= 0.5.3 =
* Campaigns can target everyone, logged-in customers or chosen user roles (including guests), for wholesale or members-only prices.

= 0.5.2 =
* New campaign type "Buy N, pay M" (3 for 2, 2 for 1…): repeats for every N units, the cheapest units are free, per product or mixing products. Shown on the product page, as a shop badge, with a cart hint and on the order line.

= 0.5.1 =
* Campaigns: discounts for the whole store, categories or products, with exceptions, dates, labels and mix-and-match counting. Percentage, amount or fixed price, all free.
* Best price wins when a product has several discounts.
* Store-wide or category discounts from the first unit show the struck-through price in the shop and on the product page.
* "Products with tiers" lists only products with their own tiers. The bulk form from 0.5.0 is replaced by campaigns.

= 0.5.0 =
* New "Quantity pricing" menu with an overview of products and their tiers, filters by category and tiers, and bulk actions: apply, copy from another product, or remove tiers.
* Orders show the quantity discount applied on each line, with the amount saved.

= 0.4.1 =
* Narrower "Quantity tiers" column in the Products list, so it does not squeeze other columns on stores with many plugin columns.

= 0.4.0 =
* Interface text is now in English and translation ready, with Spanish translations included (es_AR, es_UY, es_ES).
* Percentages follow the store language (10% in English, 10 % in Spanish).
* Fix: "Quantity tiers" column width in the Products list.

= 0.3.0 =
* Live preview on the settings page while you edit.
* Tested up to WordPress 7.2.

= 0.2.1 =
* Live prices follow the store's "trim zeros" setting.

= 0.2.0 =
* First release: tiers per product, cards/options/table layouts, live struck-through price, cart nudges, shop badge, Products column.

== Credits ==

Includes adapted GPL code from TierCart Quantity Discounts for WooCommerce 1.0.0 (MD5TO, GPLv2 or later): tier math, cart pricing, nudges and Cart block data. Layout ideas from Tiered Pricing Table for WooCommerce 8.5.1 (U2Code, GPLv2 or later). No Freemius, licensing code, commercial notices or trademarks from those products are included.
