<?php

declare(strict_types=1);

namespace Drupal\Tests\council_tome\Kernel;

use Drupal\Core\Site\Settings;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\council_core\Traits\TermListingTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\tome_static\Event\CollectPathsEvent;
use Drupal\tome_static\Event\TomeStaticEvents;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that term-filtered listings are added to the static export.
 */
#[Group('council_tome')]
#[RunTestsInSeparateProcesses]
final class TermListingPathsTest extends KernelTestBase {

  use TermListingTrait;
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
    $this->installSchema('tome_sync', ['tome_sync_content_hash']);

    $this->setUpTermListing();
    // Tome collects paths as the anonymous user.
    $this->setUpCurrentUser([], ['access content']);
  }

  /**
   * Each viewable term in the filter's vocabulary gets a path.
   */
  public function testPathsAdded(): void {
    $this->createTermListingView();
    $this->createTerm('topic', 'Bins & recycling');
    $this->createTerm('topic', 'Parks');
    $this->createTerm('topic', 'Draft topic', FALSE);
    $this->createTerm('ward', 'Riverside');

    $this->assertSame(['/news/topic/bins-recycling', '/news/topic/parks'], $this->collectPaths());
  }

  /**
   * Disabled views add nothing.
   */
  public function testDisabledViewIgnored(): void {
    $this->createTermListingView('test_topic', FALSE);
    $this->createTerm('topic', 'Parks');

    $this->assertSame([], $this->collectPaths());
  }

  /**
   * Dispatches Tome's collect paths event and returns the sorted paths.
   *
   * @return string[]
   *   The paths.
   */
  private function collectPaths(): array {
    $event = new CollectPathsEvent([]);
    $this->container->get('event_dispatcher')->dispatch($event, TomeStaticEvents::COLLECT_PATHS);
    // Tome's own subscribers add placeholder paths; keep this module's only.
    $paths = array_values(array_filter($event->getPaths(), fn($path) => str_starts_with($path, '/news/')));
    sort($paths);
    return $paths;
  }

}
