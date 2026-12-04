<?php

declare(strict_types=1);

namespace Drupal\Tests\council_tome\Kernel;

use Drupal\block_content\Entity\BlockContent;
use Drupal\block_content\Entity\BlockContentType;
use Drupal\Core\Site\Settings;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\layout_builder\Entity\LayoutBuilderEntityViewDisplay;
use Drupal\layout_builder\Field\LayoutSectionItemList;
use Drupal\layout_builder\Plugin\SectionStorage\OverridesSectionStorage;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;
use Drupal\tome_sync\TomeSyncHelper;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests paragraphs inside inline blocks with Tome Sync.
 *
 * @see docs/adr/0003-paragraphs-in-inline-blocks.md
 */
#[Group('council_tome')]
#[RunTestsInSeparateProcesses]
final class ParagraphSyncTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'node',
    'field',
    'text',
    'file',
    'serialization',
    'block',
    'block_content',
    'layout_discovery',
    'layout_builder',
    'entity_reference_revisions',
    'paragraphs',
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
    $this->installEntitySchema('block_content');
    $this->installEntitySchema('paragraph');
    $this->installEntitySchema('file');
    $this->installEntitySchema('path_alias');
    $this->installSchema('node', ['node_access']);
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('layout_builder', ['inline_block_usage']);
    $this->installSchema('tome_sync', ['tome_sync_content_hash']);
    $this->installConfig(['system', 'node']);

    ParagraphsType::create(['id' => 'accordion_item', 'label' => 'Accordion item'])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_heading',
      'entity_type' => 'paragraph',
      'type' => 'string',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_heading',
      'entity_type' => 'paragraph',
      'bundle' => 'accordion_item',
    ])->save();

    BlockContentType::create(['id' => 'accordion', 'label' => 'Accordion', 'revision' => TRUE])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_items',
      'entity_type' => 'block_content',
      'type' => 'entity_reference_revisions',
      'cardinality' => -1,
      'settings' => ['target_type' => 'paragraph'],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_items',
      'entity_type' => 'block_content',
      'bundle' => 'accordion',
    ])->save();

    NodeType::create(['type' => 'landing_page', 'name' => 'Landing page'])->save();
    $display = $this->container->get('entity_display.repository')
      ->getViewDisplay('node', 'landing_page');
    $this->assertInstanceOf(LayoutBuilderEntityViewDisplay::class, $display);
    $display->enableLayoutBuilder()->setOverridable()->save();
  }

  /**
   * Behaviour settings survive export and import.
   *
   * Tome's URI normalizer claimed every string on Drupal 11: export crashed
   * on non-empty settings, and import saved them as the string "Array".
   */
  public function testBehaviorSettingsRoundTrip(): void {
    $paragraph = Paragraph::create(['type' => 'accordion_item', 'field_heading' => 'Bin days']);
    $paragraph->setBehaviorSettings('accordion', ['open' => 1]);
    $paragraph->save();
    $serializer = $this->container->get('serializer');

    $data = $serializer->normalize($paragraph, 'json');
    $this->assertSame([['value' => ['accordion' => ['open' => 1]]]], $data['behavior_settings']);

    $imported = $serializer->denormalize($data, Paragraph::class, 'json');
    $this->assertSame(serialize(['accordion' => ['open' => 1]]), $imported->get('behavior_settings')->value);
  }

  /**
   * After a rebuild with different IDs, paragraphs point at their new block.
   *
   * Tome doesn't keep IDs, so it leaves paragraphs' parent fields out of the
   * export. Entity Reference Revisions sets them when the block is imported.
   */
  public function testImportWithNewIdsResetsParent(): void {
    $paragraph = Paragraph::create(['type' => 'accordion_item', 'field_heading' => 'Bin days']);
    $block = BlockContent::create([
      'type' => 'accordion',
      'info' => 'Bin questions',
      'reusable' => FALSE,
      'field_items' => [$paragraph],
    ]);
    $block->save();
    $paragraph_name = TomeSyncHelper::getContentName($paragraph);
    $block_name = TomeSyncHelper::getContentName($block);
    $storage = $this->container->get('tome_sync.storage.content');
    $paragraph_data = $storage->read($paragraph_name);
    $block_data = $storage->read($block_name);
    $this->assertIsArray($paragraph_data);
    $this->assertIsArray($block_data);
    $old_block_id = $block->id();

    // Simulate a rebuilt site where the block gets a different ID.
    $block->delete();
    BlockContent::create(['type' => 'accordion', 'info' => 'Takes the old ID', 'reusable' => FALSE])->save();
    $storage->write($paragraph_name, $paragraph_data);
    $storage->write($block_name, $block_data);
    $importer = $this->container->get('tome_sync.importer');
    $importer->importContent('paragraph', $paragraph->uuid());
    // Until its block is imported, the paragraph has no parent.
    $orphan = $this->container->get('entity.repository')->loadEntityByUuid('paragraph', $paragraph->uuid());
    $this->assertInstanceOf(Paragraph::class, $orphan);
    $this->assertNull($orphan->get('parent_id')->value);
    $importer->importContent('block_content', $block->uuid());

    $imported_block = $this->container->get('entity.repository')->loadEntityByUuid('block_content', $block->uuid());
    $imported = $this->container->get('entity.repository')->loadEntityByUuid('paragraph', $paragraph->uuid());
    $this->assertInstanceOf(BlockContent::class, $imported_block);
    $this->assertInstanceOf(Paragraph::class, $imported);
    $this->assertNotEquals($old_block_id, $imported_block->id());
    $this->assertSame('block_content', $imported->get('parent_type')->value);
    $this->assertEquals($imported_block->id(), $imported->get('parent_id')->value);
    $this->assertEquals($imported->getRevisionId(), $imported_block->get('field_items')->target_revision_id);
  }

  /**
   * Other URIs are still handled by Tome's normalizer.
   */
  public function testEntityUrisStillUseUuids(): void {
    $page = Node::create(['type' => 'landing_page', 'title' => 'Bins']);
    $page->save();
    $uri = $this->container->get('typed_data_manager')->create(
      $this->container->get('typed_data_manager')->createDataDefinition('uri'),
      'entity:node/' . $page->id(),
    );

    $this->assertSame('entity:node/' . $page->uuid(), $this->container->get('serializer')->normalize($uri, 'json'));
  }

  /**
   * Deleting a page deletes its inline blocks' paragraphs and their exports.
   *
   * Entity Reference Revisions queues them for cron otherwise.
   */
  public function testDeletingPageDeletesParagraphs(): void {
    $page = Node::create(['type' => 'landing_page', 'title' => 'Bins and recycling']);
    $page->save();
    $paragraph = Paragraph::create(['type' => 'accordion_item', 'field_heading' => 'Bin days']);
    $block = BlockContent::create([
      'type' => 'accordion',
      'info' => 'Bin questions',
      'reusable' => FALSE,
      'field_items' => [$paragraph],
    ]);
    $component = new SectionComponent($this->container->get('uuid')->generate(), 'content', [
      'id' => 'inline_block:accordion',
      'label' => 'Bin questions',
      'label_display' => '0',
      'provider' => 'layout_builder',
      'view_mode' => 'full',
      'block_serialized' => serialize($block),
    ]);
    $layout = $page->get(OverridesSectionStorage::FIELD_NAME);
    $this->assertInstanceOf(LayoutSectionItemList::class, $layout);
    $layout->appendSection(new Section('layout_onecol', [], [$component]));
    $page->save();

    $paragraphs = Paragraph::loadMultiple();
    $this->assertCount(1, $paragraphs);
    $paragraph = reset($paragraphs);
    $export = $this->siteDirectory . '/tome/content/' . TomeSyncHelper::getContentName($paragraph) . '.json';
    $this->assertFileExists($export);

    $page->delete();

    $this->assertSame([], Paragraph::loadMultiple());
    $this->assertFileDoesNotExist($export);
    $this->assertSame(0, $this->container->get('queue')->get('entity_reference_revisions_orphan_purger')->numberOfItems());
  }

}
