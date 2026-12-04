<?php

/**
 * @file
 * Paragraphs spike: edits the accordion as the Layout Builder UI would.
 *
 * Run with: drush php:script scripts/spike/paragraphs/edit-content.php
 *
 * Changes the first item's heading and saves the page as a new revision, so
 * Layout Builder saves a new block revision and Paragraphs new item
 * revisions.
 */

declare(strict_types=1);

use Drupal\layout_builder\Plugin\SectionStorage\OverridesSectionStorage;

$marker = getenv('SPIKE_MARKER') ?: 'SPIKE-PARAGRAPH';
$nodes = \Drupal::entityTypeManager()->getStorage('node')->loadByProperties(['title' => 'Paragraphs spike page']);
$page = reset($nodes);
$layout = $page->get(OverridesSectionStorage::FIELD_NAME);
$component = NULL;
foreach ($layout->getSections() as $section) {
  foreach ($section->getComponents() as $candidate) {
    if (str_starts_with($candidate->getPluginId(), 'inline_block:')) {
      $component = $candidate;
    }
  }
}
$configuration = $component->get('configuration');
$block = \Drupal::entityTypeManager()->getStorage('block_content')->loadRevision($configuration['block_revision_id']);
$block->get('field_items')->entity->set('field_heading', "$marker-HEADING-EDITED");
$configuration['block_serialized'] = serialize($block);
$component->setConfiguration($configuration);
$page->setNewRevision();
$page->save();
echo "Edited the accordion on page {$page->id()}.\n";
