# Enrove Folios

Create, manage, and publish beautiful digital literature directly within WordPress — ebooks, newsletters, product catalogs, portfolios, proposals, and more. Enrove Folios provides custom themes, access permissions, dynamic previews, and a dedicated folio builder interface powered by the Block Editor.

A "Folio" is a general-purpose multi-page document container; the theme you pick determines whether it reads as an ebook, newsletter, portfolio, proposal, landing page, or another format.

- **Plugin URI:** https://enrove.studioen.us/
- **Author:** [StudioEN](https://studioen.us/)
- **Requires:** PHP 7.1+, WordPress 5.9+

## Features

- Custom post types for Folios and Folio Pages, organized with a flat Collection Tags taxonomy
- A dedicated Folio editor and Add New Folio flow, with Quick Edit support from the All Folios list
- Multiple built-in themes (Folio Starter, Enrove eBook, Enrove Newsletter, Enrove Magazine, Enrove Proposal), each with cover/page/setup templates
- Folios on an installed WordPress block theme, with their own name, logo, menu and styles, while the site keeps its theme (WordPress 6.6+)
- A Customize tab with a live preview of the folio, saved only when you press Save
- Any Google Fonts family, or an uploaded typeface, served from the site itself
- Folios saved as PDF through the browser's print window (folio themes only)
- Folio duplication, password-protected folios, custom logo and typeface support
- Configurable Folio URL routing/permalinks
- Collects nothing: no analytics, no telemetry, no phone-home (Settings → Privacy states what the plugin does and does not send)

## Requirements

- WordPress 5.9 or later (6.6 or later for folios on a WordPress theme)
- PHP 7.1 or later

## Development

Frontend assets are built with [Vite](https://vitejs.dev/) and [Tailwind CSS 4](https://tailwindcss.com/).

```bash
npm install
npm run dev    # watch mode
npm run build  # production build
```

Admin UI is scoped under `body.enrove` and built with Tailwind utility classes and jQuery. See `assets/js/enrove-main.js` for the shared JS entry point.

## Imagery (Pexels)

Theme covers and the shared placeholder pool used by sample content are curated
**once, at build time** from [Pexels](https://www.pexels.com). The plugin makes no
Pexels API calls when a folio is rendered or an admin page is loaded.

The photos are **not in this repository or in the WordPress.org package**: the Pexels
licence forbids redistributing unaltered copies, which the GPL requires. Only
`credits.json` is committed, and the JPEGs are gitignored. A site, including one
running a fresh checkout, fetches its own copy from `images.pexels.com` when an
administrator presses **Download Photos** on Settings → Imagery. That download
needs no API key: it uses the `src_url` the curator records for each photo in
`credits.json`. See `Enrove\Pexels\Library` for where photos resolve from.

### Supplying the API key

Get a free key at <https://www.pexels.com/api/>. It is read from the first of these
that is set:

| # | Source | Notes |
|---|---|---|
| 1 | `ENROVE_PEXELS_API_KEY` constant in `wp-config.php` | Recommended for production/staging |
| 2 | `PEXELS_API_KEY` environment variable | Handy for CI or one-off runs |
| 3 | `.pexels-key` file in the plugin root (single line) | Recommended for local dev — gitignored |
| 4 | Settings → Imagery → Pexels API Key | Stored in the `enrove_pexels_api_key` option with autoload off |

```php
// wp-config.php
define('ENROVE_PEXELS_API_KEY', 'your-key-here');
```

```bash
# or, for local development
printf %s "your-key-here" > .pexels-key
```

Never commit the key. The plugin never prints or renders it — the settings screen and
the CLI only ever show the source and a masked value such as `••••••••1234`.

### Running the curation script

```bash
php bin/curate-pexels.php --help          # usage
php bin/curate-pexels.php --dry-run       # resolve everything, download nothing
php bin/curate-pexels.php                 # curate every slot
php bin/curate-pexels.php --theme=enrove-proposal
php bin/curate-pexels.php --covers-only
php bin/curate-pexels.php --slots=ph-workspace,ph-reading --force
php bin/curate-pexels.php --wp=/path/to/wordpress
```

The script bootstraps WordPress itself (locating `wp-load.php` automatically, or via
`--wp=`), is safely re-runnable — existing files are skipped unless `--force` is passed —
and exits non-zero if any slot fails. Downloaded files land in
`themes/<theme>/assets/images/theme-cover.jpg` and `assets/images/pexels/`, with
attribution recorded in `assets/images/pexels/credits.json`.

### Attribution

The Pexels licence requires a prominent link to Pexels and credit to the photographer
wherever an image is used. Settings → Imagery lists every curated image with its
photographer, the photographer's Pexels profile, and the photo page, alongside the
required "Photos provided by Pexels" link. Do not remove these.

## Project Structure

| Path | Purpose |
|---|---|
| `enrove-folios.php` | Plugin bootstrap |
| `includes/` | Core plugin wiring (CPTs, taxonomy, hooks) |
| `pages/` | Admin page templates (All Folios, Folio editor, Settings, Themes, etc.) |
| `list-tables/` | WP_List_Table implementations for the admin list views |
| `themes/` | Self-contained folio themes (`cover.php`, `page.php`, `setup.php`, `theme.css` per theme) |
| `wp-themes/` | Folios on a WordPress block theme: choosing, switching to and styling it |
| `modules/` | Feature modules |
| `menu/` | Admin menu registration |
| `fields/` | Custom meta field helpers |
| `assets/` | Compiled/source JS and CSS |
| `utils/` | Shared PHP utilities |
| `pexels/` | Pexels API client, key resolution, curator, and credits |
| `bin/` | Developer CLI scripts (theme contract checker, Pexels curator) |

## Theme development

Folio themes are self-contained packages under `themes/`. **[themes/README.md](themes/README.md) is the
authoritative spec** — read it before writing or editing one.

```bash
php bin/check-theme-contract.php                        # every theme
php bin/check-theme-contract.php --theme=enrove-ebook   # one theme
php bin/check-theme-contract.php --dir=/path/to/theme   # a package you are about to zip
php bin/check-theme-contract.php --strict               # non-zero exit on warnings, for CI
```

The checker reads CSS as text and tokenises PHP rather than executing it, so it runs on a bare checkout
with no WordPress installed.

> **Lint theme PHP before it reaches a server.** Themes are loaded while the plugin file is still being
> included, so a broken theme file can white-screen the whole site — wp-admin included, which is where
> you would have gone to remove it. The contract checker tokenises and will not catch a syntax error the
> compiler rejects, so run `php -l` as well, and install packaged themes through *Enrove → Themes* rather
> than unzipping into `wp-content/enrove-themes/` by hand. [themes/README.md §13](themes/README.md#13-known-warts)
> sets out exactly which failures are recoverable and which are not.

## Testing

There is no PHP unit-test suite. Two things are automated:

```bash
php bin/check-theme-contract.php --strict       # theme conformance
php bin/check-theme-contract-selftest.php       # the checker's own test suite
```

`folio-embed-regression-checklist.md` documents the **manual** regression checklist for folio-page embed
rendering (Spotify, YouTube, X/Twitter) — run it whenever folio page or theme rendering changes.

## Support

Questions and bug reports: <enrove@studioen.us>. For a security problem, see [SECURITY.md](SECURITY.md).

## Changelog

See [CHANGELOG.md](CHANGELOG.md) for release history.

## License

GPLv2 or later — see [LICENSE](LICENSE). Third-party components are listed in [readme.txt](readme.txt).
