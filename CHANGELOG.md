# Changelog

All notable changes to this plugin are recorded here. Format based on [Keep a Changelog](https://keepachangelog.com/); versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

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

[Unreleased]: https://github.com/hvalero2001-commits/precios-por-cantidad/compare/v0.4.1...HEAD
[0.4.1]: https://github.com/hvalero2001-commits/precios-por-cantidad/compare/v0.4.0...v0.4.1
[0.4.0]: https://github.com/hvalero2001-commits/precios-por-cantidad/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/hvalero2001-commits/precios-por-cantidad/compare/v0.2.1...v0.3.0
[0.2.1]: https://github.com/hvalero2001-commits/precios-por-cantidad/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/hvalero2001-commits/precios-por-cantidad/releases/tag/v0.2.0
