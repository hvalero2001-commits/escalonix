=== Precios por Cantidad – Quantity Discounts for WooCommerce ===
Contributors: hvalero2001
Tags: woocommerce, quantity discount, tiered pricing, bulk discount, volume discount
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.2.1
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
* Main and accent colors, corner radius, unit name and all texts can be changed per store.
* Variations can be counted together or separately.
* Compatible with HPOS and the Cart and Checkout blocks. No external requests and no tracking.

The user interface is currently in Spanish.

== Installation ==

1. Upload the plugin zip in Plugins > Add New > Upload Plugin, or the folder to /wp-content/plugins/. WooCommerce must be active.
2. Activate it.
3. Settings: WooCommerce > Settings > Products > Precios por cantidad.
4. Edit a product, open Product data > Precios por cantidad and add tiers.

Use only one quantity-pricing plugin at a time.

== Frequently Asked Questions ==

= Does it work with the Cart and Checkout blocks? =

Yes. Prices are set before totals are calculated, which the Store API also uses.

= What happens to my tiers if I delete the plugin? =

Settings are removed; tiers saved on products are kept in case you reinstall. Define PPC_REMOVE_ALL_DATA as true in wp-config.php to remove them too.

== Changelog ==

= 0.2.1 =
* Live prices follow the store's "trim zeros" setting.

= 0.2.0 =
* First release: tiers per product, cards/options/table layouts, live struck-through price, cart nudges, shop badge, Products column.

== Credits ==

Includes adapted GPL code from TierCart Quantity Discounts for WooCommerce (MD5TO) and layout ideas from Tiered Pricing Table for WooCommerce (U2Code).
