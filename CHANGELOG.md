# Changelog

All notable changes to this plugin are recorded here. Format based on [Keep a Changelog](https://keepachangelog.com/); versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.6.1] - 2026-12-17
First release on WordPress.org (slug `escalonix`, approved 2026-12-17).
### Changed
- Directory banner with the Escalonix name; repository links point to `hvalero2001-commits/escalonix`. No functional changes.

## [0.6.0] - 2026-12-16
Changes requested by the WordPress.org review.
### Changed
- New name "Escalonix – Quantity Discounts for WooCommerce", slug and text domain `escalonix`, main file `escalonix.php`.
- The 3-letter `ppc` prefix is now `escalonix` everywhere: classes (`Escalonix_*`), constants (`ESCALONIX_*`), options, metas, post type (`escalonix_campaign`), hooks and filters, AJAX and admin-post actions, script and style handles, CSS classes and variables, JS globals. Store API namespace and shortcode: `escalonix`.
- The "requires WooCommerce" notice only shows on the Plugins screen, to users who can activate plugins.
### Removed
- Bundled `.po`/`.mo` files and the `lang_dir_for_domain` filter. Sources moved to `traducciones/`, to be imported into translate.wordpress.org.
### Added
- `tools/migracion/`: one-time helper plugin (not part of the release zip) that moves a store from 0.5.x: tiers, campaigns, settings, order line data and shortcodes, and installs the Spanish translations in `wp-content/languages/plugins`.

## [0.5.3] - 2026-12-13
### Added
- Campaign "Who gets it": everyone, logged-in customers, or chosen user roles (WordPress roles plus "Guests (not logged in)"). Stored as `who` (`all` / `logged` / `roles`) and `roles`; compiled into the cache and checked per visitor on the product page, shop, cart (classic and Store API) and order. The campaigns list shows the audience in "Applies to".
- `PPC_Campaigns::viewer_roles()` (memoized per user ID, because the Store API sets the user after the first calculation), `PPC_Campaigns::role_names()`, `PPC_Campaigns::reset_viewer()`.
- Note in the form: pages for logged-in users must not be page-cached (most caches already skip them).

## [0.5.2] - 2026-12-13
### Added
- Campaign discount type "Buy N, pay M" (`mode = bogo`, `bogo = { buy, pay }`, N > M ≥ 1, N ≤ 100). For every N units counted in the group, N−M units are free; the cheapest units of the group go free first (mixing products) and each line gets an averaged unit price. Repeats (6 units in a 3 for 2 → pay 4). Competes with other discounts per line under "best price wins".
- Product page: offer line ("3 for 2 · Buy 3, pay 2. The cheapest unit is free.") with the campaign label, alone or under the tiers. Shop badge "Label · 3 for 2" (next to the tiers badge if both apply).
- Cart nudge "Add X more of … and get Y free." (classic and block cart).
- Order line "Offer: Buy 3, pay 2 · 2 free units · Label · saved $X"; hidden meta adds `buy`, `pay`, `free`.
- Campaign form: third discount option with Buy / pay fields; "How quantities are counted" now applies to tiers and Buy N, pay M.
### Changed
- `PPC_Rules::resolve()` also returns `offers`. Candidates carry `bogo`. `PPC_Campaigns::bogo_of()`, `PPC_Campaigns::bogo_short()`.

## [0.5.1] - 2026-12-13
### Added
- Campaigns (private post type `ppc_campaign`, menu "Quantity pricing → Campaigns"): name, public label, on/paused, applies to the whole store / categories (optionally with subcategories) / products, excluded products and categories, discount from the first unit (% / amount / fixed price) or quantity tiers, counted per product or mixing products of the campaign, start and end date/time in the store time zone. List with status (Active, Scheduled, Ended, Paused, Draft), applies to, discount and dates; row actions Pause/Turn on and Duplicate (the copy starts paused). Ideas from ThemeHigh "Dynamic Pricing and Discount Rules" and Tiered Pricing Table global rules (both GPLv2+); own code.
- Active campaigns are compiled into the autoloaded option `ppc_campaigns_cache` (rebuilt on save, status change, trash, delete), so the storefront runs no extra queries.
- Discounts from the first unit show the struck-through price in the shop, on the product page and for variations (`woocommerce_get_price_html`); the stored product price is not changed. Shop badge shows "Label · −50 %".
- Product page shows the campaign label and, for mix-and-match campaigns, that products add up.
- Order line text includes the campaign label; key is "Discount" when it applies from the first unit. Hidden meta adds `label` and `source`.
- Filter `ppc_candidates`. `PPC_Rules::candidates()`, `PPC_Rules::raw_base()`. Uninstall with `PPC_REMOVE_ALL_DATA` also deletes campaigns.
### Changed
- Engine: each cart line evaluates every discount that reaches it (own tiers and campaigns), each counted in its own group, and keeps the lowest unit price. Discounts are never added up. Nudges only for groups in use.
- `PPC_Rules::resolve()` returns the effective tiers for display: at each quantity, the discount with the lowest price (may start at 1 unit).
- `PPC_Calculator::sanitize_tiers( $raw, $floor = 2 )`, `PPC_Admin::row( $i, $tier, $floor = 2 )`, `PPC_Admin::tiers_from_post( $floor = 2 )`: campaigns allow tiers from 1 unit.
- The admin menu is now the campaigns post type menu. "Products with tiers" lists only products with their own tiers (category filter, search, pagination).
### Removed
- The 0.5.0 bulk form (apply/copy/remove tiers on many products) and `assets/js/ppc-overview.js`: campaigns replace it and also reach products added later.

## [0.5.0] - 2026-12-13
### Added
- Own admin menu "Quantity pricing" (Overview + Settings). The Overview lists simple and variable products with their category, price and tiers, with filters (category incl. subcategories, with/without tiers, search) and pagination.
- Bulk actions from the Overview: apply tiers, copy the tiers of another product, or remove tiers, on the selected products or on every product in the filtered list. Nonce + `manage_woocommerce` + `edit_post` per product; Post/Redirect/Get with a result notice.
- Order lines record the tier applied: hidden meta `_ppc_tier` (min, type, value, base, price, saved) plus a visible "Quantity discount" line (e.g. "−10 % from 5 units · saved $714") shown in the order screen, emails, My Account and the thank-you page. Works with the classic and block checkout. Filter `ppc_order_item_text`.
### Changed
- `PPC_Admin::row()` is public and the tier form reading moved to `PPC_Admin::tiers_from_post()`, shared by the product tab and the bulk form.
- New helper `PPC_Calculator::plain_price()` (price as plain text without HTML entities).

## [0.4.1] - 2026-12-13
### Fixed
- "Quantity tiers" column in the Products list narrowed from 11em to 7em: on stores with many plugin columns the fixed width squeezed the other columns (seen on a live store with ~17 columns).

## [0.4.0] - 2026-12-13
### Changed
- Source strings are now in English (translation ready for translate.wordpress.org). Spanish translations included for es_AR, es_UY and es_ES (`plugin/languages/`), so Spanish stores look the same as before. Saved settings texts are kept as they are. Bundled translations load on demand through the `lang_dir_for_domain` filter (no `load_plugin_textdomain()`); a WordPress.org language pack takes priority. Requires WordPress 6.6+.
### Added
- WordPress.org listing assets (`.wordpress-org/`: banner, icon, screenshots) and a GitHub Actions workflow that deploys each published release to WordPress.org (disabled until the plugin is approved).
- `tools/po2mo.py` to compile translations.
### Fixed
- "Quantity tiers" column in the Products list had no width (text stacked letter by letter).
- Percentages follow the store language: `10%` in English, `10 %` (non-breaking space) in Spanish; the live hint uses the store's decimal separator. Filter `ppc_percent_separator`.

## [0.3.0] - 2026-12-13
### Added
- Live preview on the settings page: a product with its tiers, quantity selector, struck-through price, shop badge and cart nudge, redrawn with the same storefront code as you edit (nothing is saved until you click Save). Uses the first product with tiers (a simple one if available) or a sample product.
### Changed
- Plugin name in the header matches readme.txt; tested up to WordPress 7.2 (Plugin Check).
- Credits moved from `plugin/CREDITS.md` to the readme and the repository root (Plugin Check: no extra markdown files in the plugin).

## [0.2.1] - 2026-12-13
### Changed
- README.md, readme.txt (WordPress.org format), CREDITS.md and the plugin description are now in English. The admin and storefront UI stays in Spanish.
### Fixed
- Live prices on the product page follow the store's "trim zeros" setting (`$ 1.071` instead of `$ 1.071,00`).

## [0.2.0] - 2026-12-13
### Added
- Product price updates live with the quantity: regular price struck through, tier price and discount badge ("Precio del producto" setting, on by default). Works for simple and variable products.
- "Por cantidad" column in the Products list (e.g. "3 escalones · hasta −20 %").
- `uninstall.php`: removes settings on delete and keeps product tiers (define `PPC_REMOVE_ALL_DATA` to remove them too).
- GPLv2 `LICENSE`.

## [0.1.0] - 2026-12-12
### Added
- First version: tiers per product (percentage, amount off, fixed unit price), cards/options/table layouts, current tier highlight, click a tier to set the quantity, "add N more" hints, cart nudges (classic cart and Cart block), struck-through price in the classic cart, savings summary, shop badge, per-store colors and texts. HPOS and Cart/Checkout blocks compatible.

[Unreleased]: https://github.com/hvalero2001-commits/escalonix/compare/v0.5.3...HEAD
[0.5.3]: https://github.com/hvalero2001-commits/escalonix/compare/v0.5.2...v0.5.3
[0.5.2]: https://github.com/hvalero2001-commits/escalonix/compare/v0.5.1...v0.5.2
[0.5.1]: https://github.com/hvalero2001-commits/escalonix/compare/v0.5.0...v0.5.1
[0.5.0]: https://github.com/hvalero2001-commits/escalonix/compare/v0.4.1...v0.5.0
[0.4.1]: https://github.com/hvalero2001-commits/escalonix/compare/v0.4.0...v0.4.1
[0.4.0]: https://github.com/hvalero2001-commits/escalonix/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/hvalero2001-commits/escalonix/compare/v0.2.1...v0.3.0
[0.2.1]: https://github.com/hvalero2001-commits/escalonix/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/hvalero2001-commits/escalonix/releases/tag/v0.2.0
