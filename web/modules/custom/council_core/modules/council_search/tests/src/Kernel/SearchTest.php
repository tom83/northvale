<?php

declare(strict_types=1);

namespace Drupal\Tests\council_search\Kernel;

use Drupal\Core\Routing\RouteMatch;
use Drupal\council_search\Controller\SearchController;
use Drupal\council_search\Hook\CouncilSearchHooks;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;

/**
 * Tests the search page, the search box and what Pagefind indexes.
 */
#[Group('council_search')]
#[RunTestsInSeparateProcesses]
final class SearchTest extends KernelTestBase {

  use UserCreationTrait;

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
    'block',
    'council_search',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installConfig(['system', 'node', 'filter']);
    $this->setUpCurrentUser([], ['access content']);
  }

  /**
   * The search page has the form and points at the Pagefind script.
   */
  public function testSearchPage(): void {
    $response = $this->container->get('http_kernel')->handle(Request::create('/search'));
    $this->assertSame(200, $response->getStatusCode());
    $html = (string) $response->getContent();
    $this->assertStringContainsString('data-council-search', $html);
    $this->assertStringContainsString('data-pagefind-url="/pagefind/pagefind.js"', $html);
    $this->assertStringContainsString('action="/search"', $html);
    $this->assertStringContainsString('name="q"', $html);
    // JavaScript is aggregated, so check the library on the page's build.
    $this->assertSame(['council_search/search'], (new SearchController())()['#attached']['library']);
  }

  /**
   * The search box sends its query to the search page, without JavaScript.
   */
  public function testSearchBox(): void {
    $block = $this->container->get('plugin.manager.block')->createInstance('council_search_form');
    $build = $block->build();
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('action="/search" method="get" role="search"', $html);
    $this->assertMatchesRegularExpression('/<label class="visually-hidden" for="site-search-box[^"]*">Search this site<\/label>/', $html);
    $this->assertStringContainsString('name="q"', $html);
  }

  /**
   * Content pages are indexed; the front page and other pages are not.
   */
  public function testIndexedPages(): void {
    $node_route = new RouteMatch('entity.node.canonical', new Route('/node/{node}'));
    $view_route = new RouteMatch('view.news.page_1', new Route('/news'));

    $variables = ['is_front' => FALSE];
    (new CouncilSearchHooks($node_route))->preprocessPage($variables);
    $this->assertTrue($variables['search_index']);

    $variables = ['is_front' => TRUE];
    (new CouncilSearchHooks($node_route))->preprocessPage($variables);
    $this->assertFalse($variables['search_index'], 'The front page is not indexed.');

    $variables = ['is_front' => FALSE];
    (new CouncilSearchHooks($view_route))->preprocessPage($variables);
    $this->assertFalse($variables['search_index'], 'Listings are not indexed.');
  }

  /**
   * A content page records its type, without commas, for the results.
   */
  public function testContentType(): void {
    NodeType::create(['type' => 'news', 'name' => 'News, updates'])->save();
    $node = Node::create(['type' => 'news', 'title' => 'Food waste']);
    $hooks = new CouncilSearchHooks(new RouteMatch('entity.node.canonical', new Route('/node/{node}')));

    $variables = ['node' => $node, 'view_mode' => 'full', 'page' => TRUE, 'attributes' => []];
    $hooks->preprocessNode($variables);
    $this->assertSame('type:News updates', $variables['attributes']['data-pagefind-meta']);

    $variables = ['node' => $node, 'view_mode' => 'teaser', 'page' => FALSE, 'attributes' => []];
    $hooks->preprocessNode($variables);
    $this->assertArrayNotHasKey('data-pagefind-meta', $variables['attributes'], 'Teasers have no type.');
  }

}
