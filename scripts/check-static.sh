#!/usr/bin/env bash
# Checks a Tome Static export for stylesheets and scripts that are really
# redirect pages. Drupal answers an aggregate URL whose hash doesn't match
# the current files with a redirect, and Tome saves that page as the file:
# this happens when pages were rendered from caches older than the CSS or
# JavaScript, so the site looks unstyled with no error anywhere.
#
# Usage: scripts/check-static.sh [dir]   (default: html)
set -euo pipefail

dir="${1:-html}"
bad="$(find "$dir" -type f \( -name '*.css' -o -name '*.js' \) -exec grep -l 'Redirecting to' {} + || true)"
if [ -n "$bad" ]; then
  echo "These files in the export are redirect pages, not CSS or JavaScript:"
  echo "$bad"
  echo "Clear Drupal's caches (drush cr) and export again."
  exit 1
fi
echo "Static export: every stylesheet and script is real."
