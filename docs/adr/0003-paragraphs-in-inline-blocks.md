# ADR 0003: Use Paragraphs inside Layout Builder inline blocks

- Status: Accepted (spike passed with two `council_tome` fixes)
- Date: 2026-12-04

## Context

Phase 3 adds Layout Builder block types for landing pages. Some of them hold
repeating items with several fields each: accordion items (heading + body)
and, possibly, free-form cards. Core has no field type for that.

Options considered:

- **Paragraphs.** The usual approach on council sites; LocalGov Drupal uses it
  heavily, which matters for the Phase 8 comparison. One structure for every
  repeating component, and a familiar editing UI.
- **A custom field type** per repeating structure, in `council_core`. No extra
  entities for Tome to handle, but a new field type, widget and formatter for
  each kind of item.
- **Parallel multi-value fields** (headings in one, bodies in another). No
  code, but awkward for editors and easy to get out of step.

The risk with Paragraphs is the static build: paragraphs would sit inside
inline blocks, inside node layouts, and Tome had already lost per-node layouts
and inline blocks before `council_tome` (ADR 0001).

## Decision

Use **Paragraphs** for repeating items inside inline blocks, with the two
fixes below in `council_tome`.

## Spike (`scripts/spike/paragraphs/run.sh`)

Run on 2026-12-04 with Drupal 11.4.14, Tome 1.16.0, Paragraphs 1.23.0 and
Entity Reference Revisions 1.15.0. It uses its own SQLite database under
`.spike/`, so it doesn't touch the DDEV site.

It builds an "accordion" block type whose items are "accordion item"
paragraphs, puts one in a landing page's layout as an inline block, then:

| Check | Without fixes | With fixes |
|---|---|---|
| Export, wipe and rebuild: each paragraph's parent is the block that uses it | Pass | Pass |
| Anonymous users can view the paragraphs | Pass | Pass |
| Paragraph text is in the static output | Pass | Pass |
| Behaviour settings survive the round trip | **Fail**: export crashes | Pass |
| Editing the layout leaves no extra paragraphs, and the edit is in the static output | Pass | Pass |
| Deleting the page deletes its paragraphs | **Fail**: left for cron | Pass |

What already works:

- Tome's `EntityReferenceRevisionItemNormalizer` exports paragraph references
  by UUID and resolves the current revision on import, so the revision-ID
  problem from ADR 0001 doesn't recur.
- Import order: paragraphs are referenced by an entity reference field, which
  Tome does track, so they import before their block. `council_tome` already
  makes the block import before the page.
- Parent IDs: paragraphs store their parent's numeric ID, which changes on a
  rebuild. Tome leaves the parent fields out of the export on purpose, and
  Entity Reference Revisions sets them when the block is imported.
  `ParagraphSyncTest` checks this with IDs that really do change (the spike's
  rebuild happens to keep the same IDs).

## Fix 1: Tome's URI normalizer claimed every string

Drupal 11's serializer picks a normalizer through `getSupportedTypes()`, and
no longer reads the `$supportedInterfaceOrClass` property Tome 1.16 sets.
Tome's `UriNormalizer` doesn't override `getSupportedTypes()`, so it inherits
`PrimitiveDataNormalizer`'s, and handles **every** primitive value, not only
URIs. That breaks properties stored serialized, like Paragraphs'
`behavior_settings`:

- **Export**: it calls `strpos()` on the unserialized value. With any
  behaviour setting saved, that's a non-empty array, and `tome:export` fails
  with a `TypeError`.
- **Import**: because it claims the value, core never re-serializes it, so the
  array is saved as the string `Array`. Every paragraph's behaviour settings
  are lost on rebuild.

`council_tome` swaps in a subclass that declares
`UriInterface` as its only supported type
(`Normalizer\UriNormalizer`, via `CouncilTomeServiceProvider`). Entity URIs
such as `entity:node/1` are still exported by UUID.

Most of Tome's normalizers have the same root cause (ADR 0001 found it in
`PathAliasNormalizer`). The path and entity reference normalizers check what
they are given before doing anything, so they are only over-broad, not
harmful. Worth reporting upstream.

## Fix 2: paragraphs of deleted pages waited for cron

Deleting a host entity doesn't delete its paragraphs: Entity Reference
Revisions queues them for its orphan purger, which runs on cron. Until then
they stay in `content/` with a parent that no longer exists. `council_tome`
already deletes a page's inline blocks straight away (ADR 0001); its
`hook_entity_delete()` now also runs the orphan purger queue, as cron would.
The purger only deletes paragraphs no revision of their parent still uses.

## Consequences

- `ParagraphSyncTest` (kernel) covers both fixes (its tests for them fail
  without them) and the parent ID reset.
- When Tome is upgraded, re-run the kernel tests and both spikes. If Tome adds
  `getSupportedTypes()` upstream, the URI normalizer subclass can go.
- Removing an item from an accordion leaves that paragraph referenced only by
  older block revisions. It is still exported, but never rendered. Harmless;
  Paragraphs' own orphan clean-up handles it if it ever matters.
- Paragraphs' behaviour plugins are now safe to use with Tome.
