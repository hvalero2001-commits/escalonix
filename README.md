# Escalonix — Quantity Discounts for WooCommerce

Visual tiered quantity discounts for WooCommerce. Set tiers per product — **percentage off**, **amount off each unit** or a **fixed unit price** — and show them as **tier cards**, **options** or a **table**. The product price updates live (original price struck through) as the shopper changes the quantity, and the cart tells them how many more units they need for the next tier.

## Features

- Tiers per product (simple and variable products), as many as you need.
- Three tier types: percentage off, amount off each unit, fixed price per unit. Percentage tiers follow price changes automatically.
- Three layouts on the product page: cards, options, table — the tier for the chosen quantity is highlighted.
- Click a tier to set that quantity.
- Live product price: regular price struck through + tier price and discount badge.
- "Add N more and save X %" hint on the product page and nudge in the cart (classic cart and Cart block).
- Struck-through original price in the classic cart and savings summary in the Cart block.
- Shop badge on products with quantity discounts ("Up to 20 % off by quantity").
- "Quantity" column in the Products list.
- Per-store look: main and accent colors, corner radius, unit name and every text are editable.
- Variations can be counted together (2 S + 1 M = 3) or separately.
- HPOS and Cart/Checkout blocks compatible. No external requests, no tracking.

## Repository layout

- `plugin/` — the plugin itself (what goes into the release zip).
- `CHANGELOG.md` — every change, by version.
- `.wordpress-org/` — WordPress.org listing assets (banner, icon, screenshots). Sources in `diseno/`.
- `.github/workflows/` — deploys each published GitHub release to WordPress.org.
- `banco/` — local test site with [WordPress Playground](https://wordpress.github.io/wordpress-playground/) + WooCommerce and sample products. See `banco/LEEME.md`.

## Install

Download the zip from [Releases](https://github.com/hvalero2001-commits/precios-por-cantidad/releases) and upload it in **Plugins → Add New → Upload Plugin**. Requires WooCommerce.

Settings: **WooCommerce → Settings → Products → Quantity pricing**. Tiers: **Product data → Quantity pricing** on each product.

Translation ready. The Spanish translations (es_AR, es_UY, es_ES) are in `traducciones/`, outside the plugin zip, to be imported into translate.wordpress.org. To update them, edit the `.po` files and run `python3 tools/po2mo.py`.

Formerly "Precios por Cantidad" (up to 0.5.3). To move a store from 0.5.x, see `tools/migracion/`.

## Credits

Based on GPL code from **TierCart Quantity Discounts for WooCommerce** (MD5TO) and on layout ideas from **Tiered Pricing Table for WooCommerce** (U2Code). See `CREDITS.md`.

## License

GPLv2 or later. See `LICENSE`.
