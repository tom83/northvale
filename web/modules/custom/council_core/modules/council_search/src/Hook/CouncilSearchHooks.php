<?php

declare(strict_types=1);

namespace Drupal\council_search\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\node\NodeInterface;

/**
 * Hook implementations for Council Search.
 *
 * Pagefind indexes only the parts of a page marked data-pagefind-body, and
 * only pages that have one. These hooks mark content pages, so listings,
 * the search page itself and the header and footer of every page are left
 * out of the results.
 */
final class CouncilSearchHooks {

  public function __construct(
    private readonly RouteMatchInterface $routeMatch,
  ) {}

  /**
   * Implements hook_theme().
   *
   * @return array<string, array<string, mixed>>
   *   The theme hooks.
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'council_search_page' => [
        'variables' => ['action' => '', 'pagefind_url' => '', 'a_to_z_url' => NULL],
      ],
      'council_search_form' => [
        'variables' => ['action' => ''],
      ],
    ];
  }

  /**
   * Implements hook_preprocess_HOOK() for page templates.
   *
   * Sets search_index on content pages. The theme's page template marks its
   * main content area with data-pagefind-body when it is set, so the page
   * title is indexed along with the content.
   *
   * The front page is left out: it is mostly links to other pages, and Tome
   * exports it twice, at / and at its alias.
   *
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  #[Hook('preprocess_page')]
  public function preprocessPage(array &$variables): void {
    $variables['search_index'] = $this->routeMatch->getRouteName() === 'entity.node.canonical'
      && empty($variables['is_front']);
  }

  /**
   * Implements hook_preprocess_HOOK() for node templates.
   *
   * Records the content type, such as "News", for the search results.
   *
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  #[Hook('preprocess_node')]
  public function preprocessNode(array &$variables): void {
    $node = $variables['node'] ?? NULL;
    if (!$node instanceof NodeInterface || $variables['view_mode'] !== 'full' || empty($variables['page'])) {
      return;
    }
    $type = $node->type->entity?->label();
    if ($type) {
      // A comma would start a second key, so leave it out.
      $variables['attributes']['data-pagefind-meta'] = 'type:' . str_replace(',', '', (string) $type);
    }
  }

}
