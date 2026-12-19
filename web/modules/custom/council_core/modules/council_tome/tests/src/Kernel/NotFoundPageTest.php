<?php

declare(strict_types=1);

namespace Drupal\Tests\council_tome\Kernel;

use Drupal\Core\Site\Settings;
use Drupal\KernelTests\KernelTestBase;
use Drupal\path_alias\Entity\PathAlias;
use Drupal\tome_static\Event\CollectPathsEvent;
use Drupal\tome_static\Event\ModifyDestinationEvent;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the "Page not found" page is exported as /404.html.
 */
#[Group('council_tome')]
#[RunTestsInSeparateProcesses]
final class NotFoundPageTest extends KernelTestBase {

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
    'path',
    'path_alias',
    'token',
    'pathauto',
    'council_core',
    'tome_base',
    'tome_static',
    'tome_sync',
    'serialization',
    'block',
    'block_content',
    'layout_discovery',
    'layout_builder',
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
    $this->installEntitySchema('path_alias');
    $this->installEntitySchema('user');
    // Tome exports an alias with the entity it points to.
    $this->installEntitySchema('node');
  }

  /**
   * Council Core's page is collected and saved as /404.html.
   */
  public function testNotFoundPage(): void {
    $this->config('system.site')->set('page.404', '/page-not-found')->save();

    $this->assertSame(['/page-not-found'], $this->collectPaths());
    $this->assertSame('/404.html', $this->destination('/page-not-found'));
    $this->assertSame('/404.html', $this->destination('/page-not-found/'));
    $this->assertSame('/news', $this->destination('/news'));
    $this->assertSame('/page-not-found-at-all', $this->destination('/page-not-found-at-all'));
  }

  /**
   * A node set as the page is collected at its alias, and saved either way.
   */
  public function testNodeByAlias(): void {
    // Aliases are looked up only for paths that start like a route.
    $this->container->get('router.builder')->rebuild();
    PathAlias::create(['path' => '/node/7', 'alias' => '/missing'])->save();
    $this->config('system.site')->set('page.404', '/node/7')->save();

    $this->assertSame(['/missing'], $this->collectPaths());
    $this->assertSame('/404.html', $this->destination('/missing'));
    $this->assertSame('/404.html', $this->destination('/node/7'));
  }

  /**
   * Without a page set, nothing changes.
   */
  public function testNoPage(): void {
    $this->config('system.site')->set('page.404', '')->save();

    $this->assertSame([], $this->collectPaths());
    $this->assertSame('/page-not-found', $this->destination('/page-not-found'));
  }

  /**
   * Returns the paths this module's subscriber adds.
   *
   * @return string[]
   *   The paths.
   */
  private function collectPaths(): array {
    $event = new CollectPathsEvent([]);
    $this->container->get('council_tome.not_found_page_subscriber')->collectPaths($event);
    return array_values($event->getPaths());
  }

  /**
   * Returns where a path is saved.
   */
  private function destination(string $path): string {
    $event = new ModifyDestinationEvent($path);
    $this->container->get('council_tome.not_found_page_subscriber')->modifyDestination($event);
    return $event->getDestination();
  }

}
