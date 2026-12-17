<?php

declare(strict_types=1);

namespace Drupal\Tests\council_core\Kernel;

use Drupal\Component\Serialization\Yaml;
use Drupal\council_core\Hook\CouncilCoreHooks;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\views\Entity\View;
use Drupal\views\Views;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the A to Z view as the content model recipe ships it.
 */
#[Group('council_core')]
#[RunTestsInSeparateProcesses]
final class AToZTest extends KernelTestBase {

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
    $this->installEntitySchema('node');
    $this->installEntitySchema('path_alias');
    $this->installConfig(['system', 'node', 'filter']);
    foreach (['service' => 'Service', 'guide' => 'Guide', 'location' => 'Location', 'news' => 'News'] as $type => $name) {
      NodeType::create(['type' => $type, 'name' => $name])->save();
    }
    $file = $this->root . '/../recipes/council_content_model/config/views.view.a_to_z.yml';
    View::create(Yaml::decode((string) file_get_contents($file)))->save();
    $this->setUpCurrentUser([], ['access content']);
  }

  /**
   * Published services, guides and places, by title, with a link per letter.
   */
  public function testListsPagesByLetter(): void {
    $pages = [
      ['service', 'Pay your council tax', TRUE],
      ['guide', 'A guide to recycling at home', TRUE],
      ['location', 'Ashby Cross Leisure Centre', TRUE],
      ['service', 'apply for a parking permit', TRUE],
      ['service', 'Draft service', FALSE],
      ['news', 'Food waste collections start', TRUE],
    ];
    foreach ($pages as [$type, $title, $status]) {
      Node::create(['type' => $type, 'title' => $title, 'status' => $status])->save();
    }

    $view = Views::getView('a_to_z');
    $build = $view->preview('page_1');
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);

    $this->assertSame(
      [
        'A guide to recycling at home',
        'apply for a parking permit',
        'Ashby Cross Leisure Centre',
        'Pay your council tax',
      ],
      array_map(fn($row) => $row->_entity->label(), $view->result),
      'Only published services, guides and places, sorted by title.',
    );
    $this->assertStringContainsString('<nav class="a-to-z__letters" aria-label="Go to a letter">', $html);
    $this->assertStringContainsString('<a href="#letter-a">A</a>', $html);
    $this->assertStringContainsString('<a href="#letter-p">P</a>', $html);
    $this->assertSame(2, substr_count($html, 'href="#letter-'), 'One link per letter, even when a title starts in lower case.');
    // The test theme prints group titles as h3 (the site's theme uses h2).
    $this->assertSame(1, substr_count($html, '<h3>A</h3>'), 'One group per letter, even when a title starts in lower case.');
  }

  /**
   * Each letter becomes a second-level heading that its link points to.
   */
  public function testLetterHeadings(): void {
    $view = Views::getView('a_to_z');
    $variables = ['view' => $view, 'title' => 'a'];
    $this->hooks()->preprocessViewsViewList($variables);
    $this->assertSame('A', $variables['title']);
    $this->assertSame('h2', $variables['heading_level']);
    $this->assertSame('letter-a', $variables['heading_id']);

    $other = Views::getView('a_to_z');
    $other->storage->set('id', 'services');
    $variables = ['view' => $other, 'title' => 'Waste'];
    $this->hooks()->preprocessViewsViewList($variables);
    $this->assertArrayNotHasKey('heading_id', $variables, 'Other views keep their headings.');
  }

  /**
   * Returns Council Core's hooks, as Drupal calls them.
   */
  private function hooks(): CouncilCoreHooks {
    $hooks = $this->container->get(CouncilCoreHooks::class);
    $this->assertInstanceOf(CouncilCoreHooks::class, $hooks);
    return $hooks;
  }

}
