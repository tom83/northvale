<?php

declare(strict_types=1);

namespace Drupal\council_search\Controller;

use Drupal\Core\Url;

/**
 * The search page.
 *
 * The site is static, so there is no search on the server: js/search.js
 * reads the query from the address (?q=) and searches the Pagefind index
 * that scripts/index-search.sh writes to /pagefind/ after the export.
 */
final class SearchController {

  /**
   * Builds the search page.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  public function __invoke(): array {
    return [
      '#theme' => 'council_search_page',
      '#action' => Url::fromRoute('council_search.page')->toString(),
      '#pagefind_url' => Url::fromUri('base:pagefind/pagefind.js')->toString(),
      '#attached' => ['library' => ['council_search/search']],
    ];
  }

}
