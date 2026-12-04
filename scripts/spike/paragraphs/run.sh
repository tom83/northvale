#!/usr/bin/env bash
#
# Paragraphs spike: do paragraphs inside Layout Builder inline blocks survive
# Tome's export, rebuild and static export? Run from the project root:
#
#   ddev exec bash scripts/spike/paragraphs/run.sh
#   bash scripts/spike/paragraphs/run.sh                 (CI / plain PHP)
#
# Uses its own SQLite database and Tome directories under ./.spike, so it
# doesn't touch the DDEV site, ./config or ./content.
#
# Checks:
#   1. After export -> wipe -> import, each paragraph's parent is the block
#      that uses it, its behaviour settings are intact, and anonymous users
#      can view it.
#   2. The accordion text is in the static output.
#   3. Editing the layout (new block and paragraph revisions) leaves no orphan
#      paragraphs in the export, and the static output shows the edit.
#   4. Deleting the page deletes its paragraphs, and a full export still works.

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd)"
cd "$ROOT"

DRUSH="${DRUSH:-vendor/bin/drush}"
URI="${SITE_URL:-https://northvale.example}"
SPIKE_DIR="$ROOT/.spike"
export NORTHVALE_SYNC_ROOT="../.spike"
export DRUPAL_SQLITE_PATH="$SPIKE_DIR/site.sqlite"
export SPIKE_MARKER="SPIKE-PARAGRAPH-4c1e"
HERE="$ROOT/scripts/spike/paragraphs"
HTML="$SPIKE_DIR/html"

FAILURES=0
step() { printf '\n==> %s\n' "$*"; }
pass() { printf '  PASS  %s\n' "$*"; }
fail() { printf '  FAIL  %s\n' "$*"; FAILURES=$((FAILURES + 1)); }
check_site() {
  local out
  out="$($DRUSH php:script "$HERE/check.php")"
  echo "$out" | sed 's/^/  /'
  FAILURES=$((FAILURES + $(echo "$out" | grep -c '^FAIL' || true)))
}
static_has() {
  if grep -rlq "$1" "$HTML"; then pass "Static output contains $1"; else fail "Static output is missing $1"; fi
}
static_lacks() {
  if grep -rlq "$1" "$HTML"; then fail "Static output still contains $1"; else pass "Static output no longer contains $1"; fi
}
paragraph_files() { find "$SPIKE_DIR/content" -name 'paragraph.*' | wc -l; }

step "Resetting $SPIKE_DIR"
rm -rf "$SPIKE_DIR"
mkdir -p "$SPIKE_DIR"/{config,content,files,html}

step "Installing a fresh site (minimal profile)"
$DRUSH site:install minimal -y --site-name="Northvale Council (paragraphs spike)" --account-name=admin
$DRUSH pm:install -y node views text block_content layout_builder layout_discovery path paragraphs tome council_tome
$DRUSH theme:install -y olivero
$DRUSH config:set -y system.theme default olivero
$DRUSH role:perm:add anonymous 'access content'

step "Creating spike content"
$DRUSH php:script "$HERE/create-content.php"

step "Exporting with Tome Sync"
$DRUSH tome:export -y
echo "  INFO  $(paragraph_files) paragraph file(s) exported"

step "Wiping the site and rebuilding it from the export"
$DRUSH site:install --existing-config -y --account-name=admin
$DRUSH tome:import -y

step "Check 1: parents and access after the rebuild"
check_site

step "Check 2: static output"
$DRUSH tome:static -y --uri="$URI" >/dev/null
static_has "$SPIKE_MARKER-HEADING-ONE"
static_has "$SPIKE_MARKER-BODY-TWO"

step "Check 3: editing the layout"
$DRUSH php:script "$HERE/edit-content.php"
rm -rf "$SPIKE_DIR/content" && mkdir -p "$SPIKE_DIR/content"
$DRUSH tome:export -y
count="$(paragraph_files)"
[ "$count" -eq 2 ] && pass "2 paragraph files after the edit" || fail "$count paragraph files after the edit (expected 2)"
check_site
rm -rf "$HTML" && mkdir -p "$HTML"
$DRUSH tome:static -y --uri="$URI" >/dev/null
static_has "$SPIKE_MARKER-HEADING-EDITED"
static_lacks "$SPIKE_MARKER-HEADING-ONE"

step "Check 4: deleting the page"
$DRUSH php:eval '$s = \Drupal::entityTypeManager()->getStorage("node"); $s->delete($s->loadMultiple());'
left="$($DRUSH php:eval 'echo count(\Drupal::entityTypeManager()->getStorage("paragraph")->loadMultiple());')"
[ "$left" -eq 0 ] && pass "Deleting the page deleted its paragraphs" || fail "$left paragraph(s) left after deleting the page"
if $DRUSH tome:export -y >/dev/null 2>&1; then pass "Full export works after the delete"; else fail "Full export fails after the delete"; fi

echo
if [ "$FAILURES" -eq 0 ]; then
  echo "Spike passed."
else
  echo "Spike found $FAILURES problem(s)."
  exit 1
fi
