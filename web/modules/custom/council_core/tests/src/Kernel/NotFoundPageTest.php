<?php

declare(strict_types=1);

namespace Drupal\Tests\council_core\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the "Page not found" page.
 */
#[Group('council_core')]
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
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('path_alias');
    $this->installConfig(['system']);
    $this->config('system.site')->set('page.404', '/page-not-found')->save();
  }

  /**
   * A missing page shows it, with status 404, links and no indexing.
   */
  public function testMissingPage(): void {
    $response = $this->container->get('http_kernel')->handle(Request::create('/no-such-page'));
    $html = (string) $response->getContent();

    $this->assertSame(404, $response->getStatusCode());
    $this->assertStringContainsString('<title>Page not found', $html);
    $this->assertStringContainsString('check you copied the entire address', $html);
    $this->assertStringContainsString('<meta name="robots" content="noindex"', $html);
    $this->assertStringContainsString('>Go to the home page</a>', $html);
    // This site has no services view, A to Z or search: no links to them.
    $this->assertStringNotContainsString('Browse all services', $html);
    $this->assertStringNotContainsString('A to Z', $html);
    $this->assertStringNotContainsString('Search the site', $html);
  }

  /**
   * The page loads by itself, so a static export can save it.
   */
  public function testPageLoads(): void {
    $response = $this->container->get('http_kernel')->handle(Request::create('/page-not-found'));

    $this->assertSame(200, $response->getStatusCode());
    $this->assertStringContainsString('If you typed the web address', (string) $response->getContent());
  }

}
