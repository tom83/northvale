# ADR 0004: Site search with Pagefind

- Status: Accepted
- Date: 2026-12-16

## Context

The public site is static HTML (ADR 0001), so Drupal's Search module and
Search API can't answer queries: there is no server. A council site still
needs search, because many visitors come looking for one service.

The options were a hosted search service (Algolia and similar), a JavaScript
library with the whole index in one file (Lunr, MiniSearch), or Pagefind.

## Decision

- Use **Pagefind**. It indexes the exported HTML after `drush tome:static`
  and writes the index to `html/pagefind/` in small pieces, so the browser
  downloads only the parts a query needs. It needs no service, account or
  API key, and costs nothing to run.
- `scripts/index-search.sh` runs Pagefind, with its version pinned, from
  `ddev build-static` and from CI after every export.
- `council_search` decides what is indexed: content pages only. On those it
  sets `search_index`, and the theme's page template marks `<main>` with
  `data-pagefind-body`, so the page title and content are indexed but not
  the header, menus or footer. Pages without the marker, such as listings,
  the search page and the front page (exported twice, at `/` and its alias),
  are left out. Each content page records its type ("News", "Service") for
  the results.
- The search page (`/search`) uses Pagefind's JavaScript API, not its ready-
  made interface, so the form and results use the theme's own patterns and
  pass the same axe checks as the rest of the site. The number of results is
  announced in a live region.
- The query is in the address (`/search?q=bins`), so a search can be shared
  and the header search box is a plain GET form that needs no JavaScript.
  This doesn't break the rule that listings filter by path, not query
  string: the static host ignores the query, and only the browser reads it.

## Consequences

- Search needs JavaScript. Without it, or when the index won't load, the
  search page says so and links to the A to Z (`/a-to-z`): a View of
  services, guides and places by first letter, which works without
  JavaScript. It is also in the footer of every page, and gives WCAG 2.4.5
  (Multiple Ways) a way to find pages that doesn't depend on JavaScript.
- Search works only on the static site. On the Drupal site (DDEV) the page
  loads but says search is not working, because there is no index there.
- The index is rebuilt with every export, so it is only as fresh as the last
  build: the nightly rebuild (Phase 6) keeps it current.
- Dependabot doesn't track the pinned Pagefind version in
  `scripts/index-search.sh`.
