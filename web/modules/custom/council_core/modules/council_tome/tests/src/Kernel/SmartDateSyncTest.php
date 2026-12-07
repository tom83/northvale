<?php

declare(strict_types=1);

namespace Drupal\Tests\council_tome\Kernel;

use Drupal\Core\Site\Settings;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that Smart Date fields, such as event dates, survive a Tome rebuild.
 */
#[Group('council_tome')]
#[RunTestsInSeparateProcesses]
final class SmartDateSyncTest extends KernelTestBase {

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
    'datetime',
    'smart_date',
    'serialization',
    'tome_base',
    'tome_sync',
    'path',
    'path_alias',
    'token',
    'pathauto',
    'council_core',
    'council_tome',
    'layout_builder',
    'layout_discovery',
    'block_content',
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
    $this->installSchema('tome_sync', ['tome_sync_content_hash']);
    $this->installConfig(['system', 'node']);
    NodeType::create(['type' => 'event', 'name' => 'Event'])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_event_date',
      'entity_type' => 'node',
      'type' => 'smartdate',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_event_date',
      'entity_type' => 'node',
      'bundle' => 'event',
      'label' => 'Date',
    ])->save();
  }

  /**
   * The start, end, duration and time zone all come back.
   */
  public function testRoundTrip(): void {
    // 15 December 2026, 10:30 to 11:00 UTC.
    $date = [
      'value' => 1797330600,
      'end_value' => 1797332400,
      'duration' => 30,
      'timezone' => 'Europe/London',
    ];
    $node = Node::create(['type' => 'event', 'title' => 'Storytime', 'field_event_date' => $date]);
    $serializer = $this->container->get('serializer');

    $data = $serializer->normalize($node, 'json');
    // Exported as readable dates.
    $this->assertSame('2026-12-15T10:30:00+00:00', $data['field_event_date'][0]['value']);
    $this->assertSame('2026-12-15T11:00:00+00:00', $data['field_event_date'][0]['end_value']);

    $imported = $serializer->denormalize($data, Node::class, 'json');
    $this->assertSame($date, array_intersect_key($imported->get('field_event_date')->first()->getValue(), $date));
  }

  /**
   * Exports written before this fix, with no "format" key, import too.
   */
  public function testExistingExports(): void {
    $imported = $this->container->get('serializer')->denormalize([
      'type' => [['target_id' => 'event']],
      'title' => [['value' => 'Storytime']],
      'field_event_date' => [[
        'value' => '2026-12-15T10:30:00+00:00',
        'end_value' => '2026-12-15T11:00:00+00:00',
        'duration' => 30,
        'rrule' => NULL,
        'rrule_index' => NULL,
        'timezone' => '',
      ],
      ],
    ], Node::class, 'json');
    $item = $imported->get('field_event_date')->first();
    $this->assertSame(1797330600, (int) $item->get('value')->getValue());
    $this->assertSame(1797332400, (int) $item->get('end_value')->getValue());
    $this->assertSame(30, (int) $item->get('duration')->getValue());
  }

}
