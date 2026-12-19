# Northvale Council

[![Open in GitHub Codespaces](https://github.com/codespaces/badge.svg)](https://codespaces.new/tom83/northvale?quickstart=1)

A white-label UK local council website built with **Drupal 11** and **Layout
Builder**, and published as flat HTML with **Tome**, so hosting is free.

Northvale is a fictional council. This project shows the architecture, content
modelling, editor experience and custom PHP you'd expect in a real council
build, without using any client's code or content.

> Status: Phase 6, static workarounds. Search runs in the browser: Pagefind
> indexes the exported HTML, and `council_search` provides the search page
> and the header search box (see [ADR 0004](docs/adr/0004-search-with-pagefind.md)).
> Without JavaScript, search points to the A to Z (`/a-to-z`).
> Forms built in Webform post to a Cloudflare Pages Function
> (`functions/api/forms`) that checks the answers and keeps nothing (see
> [ADR 0005](docs/adr/0005-forms-on-the-static-site.md)): Report a pothole is
> the first.
> A missing page shows "Page not found", which the export also saves as
> `404.html` for the static host to serve.
> Phase 5 built the public theme, `northvale`, in
> `web/themes/custom/northvale`: design tokens, GOV.UK-style patterns, plain
> CSS and single-directory components for the landing page blocks. CI checks
> every page of the static site with axe and samples it with Lighthouse. Phase
> 4 added demo content (`council_demo`), opening hours with an "open now"
> status and a bin collection day lookup (`council_bins`), all working on the
> static site. The site is three recipes: the content model
> (`recipes/council_content_model`), Layout Builder for landing pages
> (`recipes/council_layout_builder`) and the theme (`recipes/council_theme`).

## How it works

```
Local (DDEV)                 GitHub Actions                    Static host
Drupal 11 + Layout Builder   composer install                  Cloudflare Pages
Tome Sync writes             scripts/rebuild.sh (SQLite)  ─►   (free tier)
config/ content/ files/ ─►   drush tome:static → html/
```

- `config/`, `content/` and `files/` are the source of truth and are committed.
- The database is disposable. `ddev rebuild` (`scripts/rebuild.sh`) rebuilds it
  from git.
- Decisions are recorded in [docs/adr](docs/adr).

## Getting started

Needs WSL2 and [DDEV](https://ddev.com) (on Windows, put the project inside
the WSL filesystem, e.g. `~/projects/northvale`, not under `/mnt/c`). You can
also use the **Open in GitHub Codespaces** button above to get a ready-made
environment.

```bash
ddev start
ddev composer install
ddev rebuild                 # build the database from config/ + content/
ddev drush uli               # one-time admin login link
```

Run `ddev rebuild` again whenever you want a clean database that matches git.

Content and config are exported automatically when you save them in the UI.
To export everything at once, run `ddev drush tome:export -y`.

## Demo content

Northvale's pages, news, events and images are in `content/` and `files/`
like any other content, so `ddev rebuild` brings them back. They were made
from the CSV files in `council_demo/data` with core Migrate, and dates are
relative to the day of the import, so news is recent and events are coming
up. To make them again on a site without them:

```bash
ddev drush en council_demo -y
ddev drush migrate:import --tag=council_demo
ddev drush council:demo-pages          # the homepage and other landing pages
```

The demo is fictional: no postcodes, phone numbers from Ofcom's drama range
(01632 960xxx) and `.example` email addresses. Images are drawn by
`scripts/demo/make-images.php`.

Bin collections moved around Christmas 2026 are in the site's
`council_bins.settings` config. Publishers change them each year at
Configuration > Content authoring > Bin collections.

## Commands

| Command | What it does |
|---|---|
| `ddev apply-recipe [dir]` | Apply a recipe (default: `recipes/council_content_model`), then export the whole site with Tome |
| `ddev rebuild` | Rebuild the database from the Tome export (**wipes the local DB**) |
| `ddev qa` | PHPCS (Drupal standards) + PHPStan (level 6) + PHPUnit + JavaScript tests (`node --test`) |
| `ddev qa lint` / `analyse` / `test` / `test:js` | Run just one of those |
| `ddev build-static [uri]` | Export the site to `./html`, build its search index (Pagefind), and check every stylesheet and script in it is real |
| `ddev static` | Serve `./html` with its form endpoint, as Cloudflare Pages will, at https://northvale.ddev.site:8788 |
| `ddev a11y` | Accessibility checks on `./html`: axe (WCAG 2.2 AA) on every page and in use, then Lighthouse CI on one page of each kind |
| `ddev a11y axe` / `lighthouse` | Run just one of those |
| `ddev drush council:refresh-demo-dates` | Move demo events that have ended forward, keeping their weekday and time |
| `ddev spike` | Phase 0 Tome checks in `./.spike` (**wipes the local DB**) |

## Layout

```
config/                     Drupal config (Tome Sync)
content/                    Content as JSON (Tome Sync)
files/                      Uploaded files (Tome Sync)
web/modules/custom/         Custom modules (council_core, ...)
web/themes/custom/northvale The public theme
recipes/                    The content model, Layout Builder, forms and theme recipes
tests/accessibility/        axe and Lighthouse CI checks of the static site
web/sites/default/settings.php
scripts/spike/              Phase 0 risk checks
functions/                  Cloudflare Pages Functions: the form endpoint
edge/                       The form endpoint's checks, with their tests
docs/adr/                   Architecture decision records
.github/workflows/          CI, static build, accessibility, spike
```
