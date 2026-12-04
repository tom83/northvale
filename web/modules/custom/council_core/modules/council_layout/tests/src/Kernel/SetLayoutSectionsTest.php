<?php

declare(strict_types=1);

namespace Drupal\Tests\council_layout\Kernel;

use Drupal\Component\Uuid\Uuid;
use Drupal\Core\Config\Action\ConfigActionException;
use Drupal\KernelTests\KernelTestBase;
use Drupal\layout_builder\Entity\LayoutBuilderEntityViewDisplay;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the council_layout:setLayoutSections config action.
 */
#[Group('council_layout')]
#[RunTestsInSeparateProcesses]
final class SetLayoutSectionsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'node',
    'field',
    'text',
    'block',
    'block_content',
    'layout_discovery',
    'layout_builder',
    'entity_reference_revisions',
    'paragraphs',
    'file',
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
    $this->installEntitySchema('node');
    $this->installEntitySchema('block_content');
    $this->installConfig(['system', 'node']);
    NodeType::create(['type' => 'landing_page', 'name' => 'Landing page'])->save();
  }

  /**
   * Enabling Layout Builder then setting sections replaces its default.
   */
  public function testReplacesDefaultSection(): void {
    $manager = $this->container->get('plugin.manager.config_action');
    $name = 'core.entity_view_display.node.landing_page.default';
    $this->container->get('entity_display.repository')->getViewDisplay('node', 'landing_page')->save();

    $manager->applyAction('enableLayoutBuilder', $name, []);
    $manager->applyAction('council_layout:setLayoutSections', $name, [
      [
        'layout_id' => 'council_one_column',
        'components' => [
          [
            'region' => 'content',
            'configuration' => [
              'id' => 'field_block:node:landing_page:title',
              'label_display' => '0',
              'context_mapping' => ['entity' => 'layout_builder.entity'],
              'formatter' => ['type' => 'string', 'label' => 'hidden'],
            ],
          ],
        ],
      ],
      [
        'layout_id' => 'council_main_sidebar',
        'layout_settings' => ['label' => 'Second'],
      ],
    ]);

    $display = LayoutBuilderEntityViewDisplay::load('node.landing_page.default');
    $this->assertInstanceOf(LayoutBuilderEntityViewDisplay::class, $display);
    $sections = $display->getSections();
    $this->assertCount(2, $sections);
    $this->assertSame('council_one_column', $sections[0]->getLayoutId());
    $this->assertSame('council_main_sidebar', $sections[1]->getLayoutId());
    $this->assertSame('Second', $sections[1]->getLayoutSettings()['label']);

    $components = $sections[0]->getComponents();
    $this->assertCount(1, $components);
    $component = reset($components);
    $this->assertSame('field_block:node:landing_page:title', $component->getPluginId());
    $this->assertSame('content', $component->getRegion());
    $this->assertTrue(Uuid::isValid($component->getUuid()));
  }

  /**
   * Invalid input is rejected, and leaves the layout alone.
   *
   * @param mixed $value
   *   The action value.
   * @param string $message
   *   The expected exception message.
   */
  #[\PHPUnit\Framework\Attributes\DataProvider('invalidValues')]
  public function testInvalidValues(mixed $value, string $message): void {
    $name = 'core.entity_view_display.node.landing_page.default';
    $this->container->get('entity_display.repository')->getViewDisplay('node', 'landing_page')->save();
    $this->container->get('plugin.manager.config_action')->applyAction('enableLayoutBuilder', $name, []);

    $this->expectException(ConfigActionException::class);
    $this->expectExceptionMessage($message);
    $this->container->get('plugin.manager.config_action')->applyAction('council_layout:setLayoutSections', $name, $value);
  }

  /**
   * Data for testInvalidValues().
   *
   * @return array<string, array{0: mixed, 1: string}>
   *   Action values and expected messages.
   */
  public static function invalidValues(): array {
    return [
      'not a list' => [['layout_id' => 'council_one_column'], 'needs a list of sections'],
      'no layout' => [[['components' => []]], 'needs a layout_id'],
      'no region' => [
        [['layout_id' => 'council_one_column', 'components' => [['configuration' => ['id' => 'x']]]]],
        'needs a region',
      ],
    ];
  }

}
