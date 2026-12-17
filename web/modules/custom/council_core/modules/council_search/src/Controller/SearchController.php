<?php

declare(strict_types=1);

namespace Drupal\council_search\Controller;

use Drupal\Core\Url;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

/**
 * The search page.
 *
 * The site is static, so there is no search on the server: js/search.js
 * reads the query from the address (?q=) and searches the Pagefind index
 * that scripts/index-search.sh writes to /pagefind/ after the export.
 *
 * When search can't run, without JavaScript or when the index won't load,
 * the page points to the A to Z, which works without either.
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
      '#a_to_z_url' => $this->atozUrl(),
      '#attached' => ['library' => ['council_search/search']],
      // The link to the A to Z comes and goes with its view.
      '#cache' => ['tags' => ['config:views.view.a_to_z']],
    ];
  }

  /**
   * Returns the A to Z page's URL, or NULL if the site has no A to Z.
   */
  private function atozUrl(): ?string {
    try {
      return Url::fromRoute('view.a_to_z.page_1')->toString();
    }
    catch (RouteNotFoundException) {
      return NULL;
    }
  }

}
