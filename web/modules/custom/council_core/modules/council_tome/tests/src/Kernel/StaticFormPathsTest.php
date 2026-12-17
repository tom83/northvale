<?php

declare(strict_types=1);

namespace Drupal\Tests\council_tome\Kernel;

use Drupal\Core\Site\Settings;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\tome_static\Event\CollectPathsEvent;
use Drupal\tome_static\Event\TomeStaticEvents;
use Drupal\webform\Entity\Webform;
use Drupal\webform\WebformInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that webforms published on the static site are exported.
 */
#[Group('council_tome')]
#[RunTestsInSeparateProcesses]
final class StaticFormPathsTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'node',
    'field',
    'file',
    'text',
    'filter',
    'taxonomy',
    'views',
    'path',
    'path_alias',
    'token',
    'pathauto',
    'serialization',
    'layout_builder',
    'layout_discovery',
    'block_content',
    'tome_base',
    'tome_sync',
    'tome_static',
    'webform',
    'council_core',
    'council_forms',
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
    $this->installSchema('tome_sync', ['tome_sync_content_hash']);
    $this->installEntitySchema('user');
    $this->installEntitySchema('path_alias');
    // Tome's own collectors list every entity's page.
    foreach (['node', 'taxonomy_term', 'block_content', 'file'] as $entity_type) {
      $this->installEntitySchema($entity_type);
    }
    $this->installEntitySchema('webform_submission');
    $this->installSchema('webform', ['webform']);
    $this->installConfig(['system', 'user', 'webform']);
    // Tome collects paths as the anonymous user.
    $this->setUpCurrentUser([], ['access content']);
  }

  /**
   * A published form adds its page, confirmation and field list; others none.
   */
  public function testPathsAdded(): void {
    $this->createWebform('report_a_pothole', TRUE, WebformInterface::STATUS_OPEN);
    $this->createWebform('not_published', FALSE, WebformInterface::STATUS_OPEN);
    $this->createWebform('closed', TRUE, WebformInterface::STATUS_CLOSED);

    $event = new CollectPathsEvent([]);
    $this->container->get('event_dispatcher')->dispatch($event, TomeStaticEvents::COLLECT_PATHS);
    $paths = array_values(array_filter(
      $event->getPaths(),
      fn(string $path) => str_contains($path, '/form'),
    ));
    sort($paths);

    $this->assertSame([
      '/form/report-a-pothole',
      '/form/report-a-pothole/confirmation',
      '/forms/report_a_pothole/fields.json',
    ], $paths);
  }

  /**
   * Creates a webform with one field.
   */
  private function createWebform(string $id, bool $static, string $status): void {
    $webform = Webform::create([
      'id' => $id,
      'title' => ucfirst(str_replace('_', ' ', $id)),
      'status' => $status,
      'elements' => "name:\n  '#type': textfield\n  '#title': Name\n",
    ]);
    $webform->setThirdPartySetting('council_forms', 'static', $static);
    $webform->save();
  }

}
