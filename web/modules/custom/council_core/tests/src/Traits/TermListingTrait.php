<?php

declare(strict_types=1);

namespace Drupal\Tests\council_core\Traits;

use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\node\Entity\NodeType;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\taxonomy\TermInterface;
use Drupal\Tests\field\Traits\EntityReferenceFieldCreationTrait;
use Drupal\views\Entity\View;

/**
 * Builds a node listing filtered by a term slug in the path.
 *
 * Kernel tests need: system, user, node, field, text, filter, taxonomy,
 * views, path, path_alias, token, pathauto and council_core.
 */
trait TermListingTrait {

  use EntityReferenceFieldCreationTrait;

  /**
   * Installs schema and creates the "topic" and "ward" vocabularies.
   *
   * News nodes get a field_topics field that references both.
   */
  protected function setUpTermListing(): void {
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('path_alias');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'node', 'taxonomy', 'pathauto']);

    Vocabulary::create(['vid' => 'topic', 'name' => 'Topic'])->save();
    Vocabulary::create(['vid' => 'ward', 'name' => 'Ward'])->save();
    NodeType::create(['type' => 'news', 'name' => 'News'])->save();
    $this->createEntityReferenceField('node', 'news', 'field_topics', 'Topics', 'taxonomy_term', 'default', [
      'target_bundles' => ['topic' => 'topic', 'ward' => 'ward'],
    ], FieldStorageDefinitionInterface::CARDINALITY_UNLIMITED);
  }

  /**
   * Creates a term.
   */
  protected function createTerm(string $vid, string $name, bool $published = TRUE): TermInterface {
    $term = Term::create(['vid' => $vid, 'name' => $name, 'status' => $published]);
    $term->save();
    return $term;
  }

  /**
   * Creates a view of nodes at /news/topic/% filtered by a topic slug.
   */
  protected function createTermListingView(string $id = 'test_topic', bool $enabled = TRUE): void {
    View::create([
      'id' => $id,
      'label' => 'Test topic listing',
      'base_table' => 'node_field_data',
      'base_field' => 'nid',
      'status' => $enabled,
      'display' => [
        'default' => [
          'id' => 'default',
          'display_plugin' => 'default',
          'display_title' => 'Default',
          'position' => 0,
          'display_options' => [
            'title' => 'News',
            'fields' => [
              'nid' => [
                'id' => 'nid',
                'table' => 'node_field_data',
                'field' => 'nid',
                'entity_type' => 'node',
                'entity_field' => 'nid',
                'plugin_id' => 'field',
              ],
            ],
            'sorts' => [
              'nid' => [
                'id' => 'nid',
                'table' => 'node_field_data',
                'field' => 'nid',
                'plugin_id' => 'standard',
                'order' => 'ASC',
              ],
            ],
          ],
        ],
        'page_topic' => [
          'id' => 'page_topic',
          'display_plugin' => 'page',
          'display_title' => 'Page: by topic',
          'position' => 1,
          'display_options' => [
            'path' => 'news/topic/%',
            'defaults' => ['arguments' => FALSE],
            'arguments' => [
              'tid' => [
                'id' => 'tid',
                'table' => 'taxonomy_index',
                'field' => 'tid',
                'plugin_id' => 'taxonomy_index_tid',
                'default_action' => 'not found',
                'title_enable' => TRUE,
                'title' => 'News: {{ arguments.tid }}',
                'specify_validation' => TRUE,
                'validate' => ['type' => 'council_term_slug', 'fail' => 'not found'],
                'validate_options' => [
                  'bundles' => ['topic' => 'topic'],
                  'access' => TRUE,
                  'operation' => 'view',
                  'multiple' => 0,
                ],
              ],
            ],
          ],
        ],
      ],
    ])->save();
  }

}
