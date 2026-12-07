<?php

declare(strict_types=1);

namespace Drupal\Tests\council_tome\Kernel;

use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\Core\Site\Settings;
use Drupal\KernelTests\KernelTestBase;
use Drupal\path_alias\Entity\PathAlias;
use Drupal\tome_static\ResettablePathMatcher;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Route;

/**
 * Tests that a front page set by alias is recognised with Tome Static on.
 *
 * Tome Static replaces the path matcher with its own; council_tome keeps
 * the alias handling.
 */
#[Group('council_tome')]
#[RunTestsInSeparateProcesses]
final class TomeFrontPagePathMatcherTest extends KernelTestBase {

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
    $this->installEntitySchema('node');
    PathAlias::create(['path' => '/node/12', 'alias' => '/home'])->save();
    $this->config('system.site')->set('page.front', '/home')->save();
  }

  /**
   * The home page, at its system path, is the front page.
   */
  public function testFrontPageByAlias(): void {
    $matcher = $this->container->get('path.matcher');
    // Still Tome's, so it can reset it between pages of an export.
    $this->assertInstanceOf(ResettablePathMatcher::class, $matcher);
    $this->visit('/node/12', 12);
    $this->assertTrue($matcher->isFrontPage());
    $matcher->resetCache();
    $this->visit('/node/13', 13);
    $this->assertFalse($matcher->isFrontPage());
  }

  /**
   * Other pages are not.
   */
  public function testOtherPage(): void {
    $this->visit('/node/13', 13);
    $this->assertFalse($this->container->get('path.matcher')->isFrontPage());
  }

  /**
   * Block visibility and the like still match "<front>".
   */
  public function testMatchPath(): void {
    $matcher = $this->container->get('path.matcher');
    $this->assertTrue($matcher->matchPath('/node/12', '<front>'));
    $this->assertFalse($matcher->matchPath('/node/13', '<front>'));
  }

  /**
   * Makes a node page the current route.
   */
  private function visit(string $path, int $nid): void {
    $request = Request::create($path);
    $request->setSession(new Session(new MockArraySessionStorage()));
    $request->attributes->set(RouteObjectInterface::ROUTE_NAME, 'entity.node.canonical');
    $request->attributes->set(RouteObjectInterface::ROUTE_OBJECT, new Route('/node/{node}'));
    $request->attributes->set('_raw_variables', new InputBag(['node' => (string) $nid]));
    $this->container->get('request_stack')->push($request);
    $this->container->get('current_route_match')->resetRouteMatch();
  }

}
