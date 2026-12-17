#!/usr/bin/env bash
# Builds the Pagefind search index for a static export, in <dir>/pagefind.
# Pagefind reads the exported HTML, so this runs after "drush tome:static".
# Only pages with data-pagefind-body are indexed: content pages, marked by
# Council Search (see council_search/src/Hook/CouncilSearchHooks.php).
#
# Usage: scripts/index-search.sh [dir]   (default: html)
set -euo pipefail

# Pinned, so every build makes the same index. Dependabot doesn't see this:
# check https://github.com/Pagefind/pagefind/releases now and then.
PAGEFIND_VERSION=1.6.0

dir="${1:-html}"
# Field labels that are only for screen readers, such as "Image" before
# every image, would show up in the result excerpts.
npx --yes "pagefind@${PAGEFIND_VERSION}" --site "$dir" \
  --exclude-selectors '.field__label.visually-hidden'
if [ ! -f "$dir/pagefind/pagefind.js" ]; then
  echo "Pagefind did not write $dir/pagefind/pagefind.js."
  exit 1
fi
