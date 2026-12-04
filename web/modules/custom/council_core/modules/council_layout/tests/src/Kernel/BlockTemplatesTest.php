<?php

declare(strict_types=1);

namespace Drupal\Tests\council_layout\Kernel;

use Drupal\block_content\Entity\BlockContent;
use Drupal\block_content\Entity\BlockContentType;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the markup of the blocks with their own templates.
 */
#[Group('council_layout')]
#[RunTestsInSeparateProcesses]
final class BlockTemplatesTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'options',
    'file',
    'block',
    'block_content',
    'node',
    'layout_discovery',
    'layout_builder',
    'entity_reference_revisions',
    'paragraphs',
    'path',
    'path_alias',
    'token',
    'pathauto',
    'taxonomy',
    'views',
    'council_core',
    'council_layout',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('block_content');
    $this->installEntitySchema('paragraph');
    $this->installConfig(['system', 'filter']);
    $this->container->get('theme_installer')->install(['stark']);
    $this->config('system.theme')->set('default', 'stark')->save();
  }

  /**
   * An accordion item is a <details> with its heading as the <summary>.
   */
  public function testAccordionItem(): void {
    ParagraphsType::create(['id' => 'accordion_item', 'label' => 'Accordion item'])->save();
    $this->addField('paragraph', 'accordion_item', 'field_heading', 'string');
    $this->addField('paragraph', 'accordion_item', 'field_body', 'text_long');
    $paragraph = Paragraph::create([
      'type' => 'accordion_item',
      'field_heading' => 'When are bins collected?',
      'field_body' => ['value' => '<p>Every other Tuesday.</p>', 'format' => 'plain_text'],
    ]);
    $paragraph->save();

    $build = $this->container->get('entity_type.manager')->getViewBuilder('paragraph')->view($paragraph);
    $this->setRawContent((string) $this->container->get('renderer')->renderInIsolation($build));

    $details = $this->xpath('//details[contains(@class, "accordion__item")]');
    $this->assertCount(1, $details);
    $this->assertSame('When are bins collected?', trim((string) $details[0]->summary));
    $this->assertStringContainsString('Every other Tuesday.', (string) $details[0]->asXML());
    // The heading appears once, as the summary.
    $this->assertSame(1, substr_count($this->getRawContent(), 'When are bins collected?'));
  }

  /**
   * An alert's level is in its class and printed as text.
   */
  public function testAlert(): void {
    $this->createBlockType('alert', [
      'field_alert_level' => [
        'list_string',
        ['allowed_values' => ['info' => 'Information', 'urgent' => 'Urgent']],
        'list_default',
      ],
      'field_body' => ['text_long', [], 'text_default'],
    ]);
    $block = BlockContent::create([
      'type' => 'alert',
      'info' => 'Road closure',
      'reusable' => FALSE,
      'field_alert_level' => 'urgent',
      'field_body' => ['value' => 'High Street is closed.', 'format' => 'plain_text'],
    ]);
    $this->renderInlineBlock($block);

    $alerts = $this->xpath('//div[contains(@class, "alert--urgent")]');
    $this->assertCount(1, $alerts);
    $this->assertStringContainsString('Urgent', (string) $alerts[0]->asXML());
    $this->assertStringContainsString('High Street is closed.', (string) $alerts[0]->asXML());
    $this->assertEmpty($this->xpath('//*[@role="alert"]'));
  }

  /**
   * Media and text blocks say where the media goes, defaulting to first.
   */
  public function testMediaTextPosition(): void {
    $this->createBlockType('media_text', [
      'field_media_position' => [
        'list_string',
        ['allowed_values' => ['start' => 'Media first', 'end' => 'Media last']],
        NULL,
      ],
    ]);
    foreach (['end' => 'media-text--media-end', NULL => 'media-text--media-start'] as $position => $class) {
      $block = BlockContent::create([
        'type' => 'media_text',
        'info' => 'Parks',
        'reusable' => FALSE,
        'field_media_position' => $position ?: NULL,
      ]);
      $this->renderInlineBlock($block);
      $this->assertCount(1, $this->xpath('//div[contains(@class, "' . $class . '")]'), $class);
    }
  }

  /**
   * Creates a block type with fields shown on its default display.
   *
   * @param string $id
   *   The block type ID.
   * @param array<string, array{0: string, 1: array<string, mixed>, 2: ?string}> $fields
   *   Field type, storage settings and formatter (NULL to hide), by name.
   */
  private function createBlockType(string $id, array $fields): void {
    BlockContentType::create(['id' => $id, 'label' => $id, 'revision' => TRUE])->save();
    foreach ($fields as $name => [$type, $settings, $formatter]) {
      $this->addField('block_content', $id, $name, $type, $settings, $formatter);
    }
  }

  /**
   * Adds a field and shows it on the default view display.
   *
   * @param string $entity_type
   *   The entity type ID.
   * @param string $bundle
   *   The bundle.
   * @param string $name
   *   The field name.
   * @param string $type
   *   The field type.
   * @param array<string, mixed> $settings
   *   Storage settings.
   * @param string|null $formatter
   *   The formatter, 'default' for the field type's default, or NULL to hide.
   */
  private function addField(string $entity_type, string $bundle, string $name, string $type, array $settings = [], ?string $formatter = 'default'): void {
    FieldStorageConfig::create([
      'field_name' => $name,
      'entity_type' => $entity_type,
      'type' => $type,
      'settings' => $settings,
    ])->save();
    FieldConfig::create([
      'field_name' => $name,
      'entity_type' => $entity_type,
      'bundle' => $bundle,
    ])->save();
    $display = $this->container->get('entity_display.repository')->getViewDisplay($entity_type, $bundle);
    if ($formatter !== NULL) {
      $options = ['label' => 'hidden'];
      if ($formatter !== 'default') {
        $options['type'] = $formatter;
      }
      $display->setComponent($name, $options);
    }
    $display->save();
  }

  /**
   * Renders a block as Layout Builder does, in the block template.
   */
  private function renderInlineBlock(BlockContent $block): void {
    $plugin = $this->container->get('plugin.manager.block')->createInstance('inline_block:' . $block->bundle(), [
      'label' => (string) $block->label(),
      'label_display' => '0',
      'view_mode' => 'full',
      'block_serialized' => serialize($block),
    ]);
    $build = [
      '#theme' => 'block',
      '#configuration' => $plugin->getConfiguration(),
      '#plugin_id' => $plugin->getPluginId(),
      '#base_plugin_id' => $plugin->getBaseId(),
      '#derivative_plugin_id' => $plugin->getDerivativeId(),
      'content' => $plugin->build(),
    ];
    $this->setRawContent((string) $this->container->get('renderer')->renderInIsolation($build));
  }

}
