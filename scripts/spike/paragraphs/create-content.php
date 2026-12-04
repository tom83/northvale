<?php

/**
 * @file
 * Paragraphs spike: an accordion block made of paragraphs, used inline.
 *
 * Run with: drush php:script scripts/spike/paragraphs/create-content.php
 *
 * Creates:
 * - An "accordion_item" paragraph type (heading + body). The first item has
 *   a behaviour setting, which Paragraphs stores serialized.
 * - An "accordion" block type whose items field references those paragraphs.
 * - A landing page with per-node Layout Builder overrides, whose layout
 *   holds a non-reusable accordion block with two items.
 */

declare(strict_types=1);

use Drupal\block_content\Entity\BlockContent;
use Drupal\block_content\Entity\BlockContentType;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\layout_builder\Plugin\SectionStorage\OverridesSectionStorage;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;

$marker = getenv('SPIKE_MARKER') ?: 'SPIKE-PARAGRAPH';
$displays = \Drupal::service('entity_display.repository');

/**
 * Adds a field to a bundle and shows it on the default view display.
 */
$add_field = static function (string $entity_type, string $bundle, string $name, string $type, array $storage = [], array $field = [], array $display = []) use ($displays): void {
  if (!FieldStorageConfig::loadByName($entity_type, $name)) {
    FieldStorageConfig::create([
      'field_name' => $name,
      'entity_type' => $entity_type,
      'type' => $type,
    ] + $storage)->save();
  }
  if (!FieldConfig::loadByName($entity_type, $bundle, $name)) {
    FieldConfig::create([
      'field_name' => $name,
      'entity_type' => $entity_type,
      'bundle' => $bundle,
      'label' => ucfirst(str_replace(['field_', '_'], ['', ' '], $name)),
    ] + $field)->save();
  }
  $displays->getViewDisplay($entity_type, $bundle, 'default')
    ->setComponent($name, ['label' => 'hidden'] + $display)
    ->save();
};

// Paragraph type: one accordion item.
if (!ParagraphsType::load('accordion_item')) {
  ParagraphsType::create(['id' => 'accordion_item', 'label' => 'Accordion item'])->save();
}
$add_field('paragraph', 'accordion_item', 'field_heading', 'string');
$add_field('paragraph', 'accordion_item', 'field_body', 'text_long');

// Block type: an accordion, made of accordion items.
if (!BlockContentType::load('accordion')) {
  BlockContentType::create(['id' => 'accordion', 'label' => 'Accordion', 'revision' => TRUE])->save();
}
$add_field('block_content', 'accordion', 'field_items', 'entity_reference_revisions',
  ['settings' => ['target_type' => 'paragraph'], 'cardinality' => -1],
  ['settings' => ['handler' => 'default:paragraph', 'handler_settings' => ['target_bundles' => ['accordion_item' => 'accordion_item']]]],
  ['type' => 'entity_reference_revisions_entity_view'],
);

// Landing pages with per-node Layout Builder overrides.
if (!NodeType::load('landing_page')) {
  NodeType::create(['type' => 'landing_page', 'name' => 'Landing page'])->save();
}
$displays->getViewDisplay('node', 'landing_page', 'default')
  ->enableLayoutBuilder()
  ->setOverridable()
  ->save();

$items = [];
foreach (['ONE', 'TWO'] as $n) {
  $items[] = Paragraph::create([
    'type' => 'accordion_item',
    'field_heading' => "$marker-HEADING-$n",
    'field_body' => ['value' => "$marker-BODY-$n", 'format' => 'plain_text'],
  ]);
}
// A behaviour setting, stored serialized, to test Tome's handling of it.
$items[0]->setBehaviorSettings('spike', ['open' => 1]);
$block = BlockContent::create([
  'type' => 'accordion',
  'info' => 'Spike accordion',
  'reusable' => FALSE,
  'field_items' => $items,
]);
$component = new SectionComponent(\Drupal::service('uuid')->generate(), 'content', [
  'id' => 'inline_block:accordion',
  'label' => 'Spike accordion',
  'label_display' => '0',
  'provider' => 'layout_builder',
  'view_mode' => 'full',
  'block_serialized' => serialize($block),
  'context_mapping' => [],
]);

// Save the node first, as the UI does (see the Phase 0 spike).
$page = Node::create([
  'type' => 'landing_page',
  'title' => 'Paragraphs spike page',
  'status' => 1,
  'uid' => 1,
  'path' => ['alias' => '/paragraphs-spike'],
]);
$page->save();
$page->get(OverridesSectionStorage::FIELD_NAME)->appendSection(new Section('layout_onecol', [], [$component]));
$page->save();

echo "Created landing page {$page->id()} with a two-item accordion (marker '$marker').\n";
