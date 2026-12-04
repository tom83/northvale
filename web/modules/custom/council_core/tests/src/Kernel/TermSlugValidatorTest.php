<?php

declare(strict_types=1);

namespace Drupal\Tests\council_core\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\Tests\council_core\Traits\TermListingTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\views\ViewExecutable;
use Drupal\views\Views;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests filtering a listing by a term slug in the path.
 */
#[Group('council_core')]
#[RunTestsInSeparateProcesses]
final class TermSlugValidatorTest extends KernelTestBase {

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
    $this->setUpTermListing();
    $this->createTermListingView();
    $this->setUpCurrentUser([], ['access content']);
  }

  /**
   * A slug filters by its term and puts the term name in the title.
   */
  public function testSlugFiltersByTerm(): void {
    $bins = $this->createTerm('topic', 'Bins & recycling');
    $parks = $this->createTerm('topic', 'Parks');
    $tagged = Node::create(['type' => 'news', 'title' => 'Bin days', 'field_topics' => [$bins->id()]]);
    $tagged->save();
    Node::create(['type' => 'news', 'title' => 'New play area', 'field_topics' => [$parks->id()]])->save();

    $view = $this->executeListing('bins-recycling');

    $this->assertTrue(empty($view->build_info['fail']));
    $this->assertSame([(int) $tagged->id()], array_map(fn($row) => (int) $row->_entity->id(), $view->result));
    $this->assertSame('News: Bins &amp; recycling', (string) $view->getTitle());
    $this->assertContains('taxonomy_term_list', $view->getDisplay()->getCacheMetadata()->getCacheTags());
  }

  /**
   * Unknown slugs, other vocabularies and unpublished terms are not found.
   *
   * The slug must match exactly: Pathauto's slug, not the term name.
   */
  public function testInvalidSlugsFail(): void {
    $this->createTerm('topic', 'Bins & recycling');
    $this->createTerm('ward', 'Riverside');
    $this->createTerm('topic', 'Draft topic', FALSE);

    foreach (['nope', 'riverside', 'draft-topic', 'Bins & recycling', 'BINS-RECYCLING'] as $slug) {
      $view = $this->executeListing($slug);
      $this->assertTrue($view->build_info['fail'] ?? FALSE, "'$slug' fails validation");
    }
  }

  /**
   * Runs the test listing with the given slug.
   */
  private function executeListing(string $slug): ViewExecutable {
    $view = Views::getView('test_topic');
    $this->assertNotNull($view);
    $view->setDisplay('page_topic');
    $view->setArguments([$slug]);
    $view->execute();
    return $view;
  }

}
