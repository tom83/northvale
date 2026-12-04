<?php

declare(strict_types=1);

namespace Drupal\Tests\council_tome\Kernel;

use Drupal\Core\Site\Settings;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\path_alias\Entity\PathAlias;
use Drupal\path_alias\PathAliasInterface;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\tome_sync\TomeSyncHelper;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that aliases of every entity type survive a Tome rebuild.
 */
#[Group('council_tome')]
#[RunTestsInSeparateProcesses]
final class PathAliasSyncTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'node',
    'field',
    'text',
    'filter',
    'taxonomy',
    'views',
    'serialization',
    'block',
    'block_content',
    'layout_discovery',
    'layout_builder',
    'tome_base',
    'tome_sync',
    'path',
    'path_alias',
    'token',
    'pathauto',
    'council_core',
    'council_tome',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // Tome exports on every entity save: keep it inside the test site.
    $settings = Settings::getAll();
    $settings['tome_content_directory'] = $this->siteDirectory . '/tome/content';
    $settings['tome_files_directory'] = $this->siteDirectory . '/tome/files';
    new Settings($settings);

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('path_alias');
    $this->installSchema('node', ['node_access']);
    $this->installSchema('layout_builder', ['inline_block_usage']);
    $this->installSchema('tome_sync', ['tome_sync_content_hash']);
    $this->installConfig(['system', 'node']);
    Vocabulary::create(['vid' => 'topic', 'name' => 'Topic'])->save();
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
  }

  /**
   * A term alias is exported with the term's UUID, after the term.
   */
  public function testTermAliasExport(): void {
    $term = $this->createTerm('Environment');
    $alias = $this->createAlias('/taxonomy/term/' . $term->id(), '/topics/environment');

    $data = $this->container->get('serializer')->normalize($alias, 'json');
    $this->assertSame('/taxonomy/term/' . $term->uuid(), $data['path'][0]['value']);
    // The alias itself is not a system path, so it is left alone.
    $this->assertSame('/topics/environment', $data['alias'][0]['value']);

    $index = json_decode((string) file_get_contents($this->siteDirectory . '/tome/content/meta/index.json'), TRUE);
    $this->assertContains(TomeSyncHelper::getContentName($term), $index[TomeSyncHelper::getContentName($alias)]);
  }

  /**
   * On import, the alias points at the term with that UUID, whatever its ID.
   */
  public function testTermAliasImport(): void {
    $term = $this->createTerm('Environment');
    $data = $this->container->get('serializer')->normalize(
      $this->createAlias('/taxonomy/term/' . $term->id() . '/feed', '/topics/environment/feed'),
      'json',
    );

    // Simulate a rebuild: the term now has a different ID, and another term
    // has its old one.
    $term->delete();
    $other = $this->createTerm('Transport');
    $rebuilt = $this->createTerm('Environment', $term->uuid());
    $this->assertNotEquals($term->id(), $rebuilt->id());

    $alias = $this->container->get('serializer')->denormalize($data, PathAlias::class, 'json');
    $this->assertSame('/taxonomy/term/' . $rebuilt->id() . '/feed', $alias->getPath());
    $this->assertNotSame('/taxonomy/term/' . $other->id() . '/feed', $alias->getPath());
  }

  /**
   * Node aliases still work as Tome handles them, and others are untouched.
   */
  public function testOtherPaths(): void {
    $node = Node::create(['type' => 'page', 'title' => 'Bins']);
    $node->save();
    $serializer = $this->container->get('serializer');

    $data = $serializer->normalize($this->createAlias('/node/' . $node->id(), '/bins'), 'json');
    $this->assertSame('/node/' . $node->uuid(), $data['path'][0]['value']);
    $alias = $serializer->denormalize($data, PathAlias::class, 'json');
    $this->assertSame('/node/' . $node->id(), $alias->getPath());

    // Not an entity, and an entity that doesn't exist.
    foreach (['/search', '/taxonomy/term/999'] as $path) {
      $data = $serializer->normalize($this->createAlias($path, '/alias' . md5($path)), 'json');
      $this->assertSame($path, $data['path'][0]['value']);
    }
  }

  /**
   * Creates a topic term.
   */
  private function createTerm(string $name, ?string $uuid = NULL): Term {
    $term = Term::create(['vid' => 'topic', 'name' => $name] + ($uuid ? ['uuid' => $uuid] : []));
    $term->save();
    return $term;
  }

  /**
   * Creates an alias.
   */
  private function createAlias(string $path, string $alias): PathAliasInterface {
    $entity = PathAlias::create(['path' => $path, 'alias' => $alias]);
    $entity->save();
    return $entity;
  }

}
