<?php

/**
 * @file
 * Paragraphs spike: reports on the paragraphs in the current site.
 *
 * Run with: drush php:script scripts/spike/paragraphs/check.php
 *
 * Prints one line per check, starting PASS, FAIL or INFO, for run.sh to
 * count. Checks:
 * - Every paragraph's parent_type/parent_id points at a block that exists
 *   and references that paragraph in its current revision.
 * - behavior_settings is still a serialized array, and the first item keeps
 *   its behaviour setting.
 * - Anonymous users can view every paragraph in use.
 */

declare(strict_types=1);

use Drupal\Core\Session\AnonymousUserSession;

$etm = \Drupal::entityTypeManager();
$paragraphs = $etm->getStorage('paragraph')->loadMultiple();
$blocks = $etm->getStorage('block_content')->loadMultiple();
$anonymous = new AnonymousUserSession();

printf("INFO  %d paragraph(s), %d block(s)\n", count($paragraphs), count($blocks));

// Which paragraph IDs each block's current revision uses.
$used = [];
foreach ($blocks as $block) {
  if ($block->hasField('field_items')) {
    foreach ($block->get('field_items') as $item) {
      $used[$item->target_id] = $block;
    }
  }
}

foreach ($paragraphs as $paragraph) {
  $label = sprintf('paragraph %d (%s)', $paragraph->id(), $paragraph->get('field_heading')->value);
  $parent = $paragraph->getParentEntity();
  $host = $used[$paragraph->id()] ?? NULL;
  if ($host === NULL) {
    printf("FAIL  %s is not used by any block (orphan)\n", $label);
    continue;
  }
  if ($parent === NULL || $parent->getEntityTypeId() !== 'block_content' || $parent->id() !== $host->id()) {
    printf("FAIL  %s: parent is %s:%s, but block %d uses it\n", $label, $paragraph->get('parent_type')->value, $paragraph->get('parent_id')->value, $host->id());
  }
  else {
    printf("PASS  %s: parent is block %d, which uses it\n", $label, $host->id());
  }
  $raw = $paragraph->get('behavior_settings')->value;
  if (!is_array(@unserialize((string) $raw, ['allowed_classes' => FALSE]))) {
    printf("FAIL  %s: behavior_settings is not a serialized array: %s\n", $label, var_export($raw, TRUE));
  }
  elseif (!str_contains((string) $paragraph->get('field_heading')->value, 'TWO') && $paragraph->getBehaviorSetting('spike', 'open') !== 1) {
    printf("FAIL  %s: behaviour setting lost\n", $label);
  }
  else {
    printf("PASS  %s: behavior_settings intact\n", $label);
  }
  if ($paragraph->access('view', $anonymous)) {
    printf("PASS  %s: anonymous can view\n", $label);
  }
  else {
    printf("FAIL  %s: anonymous can't view\n", $label);
  }
}
