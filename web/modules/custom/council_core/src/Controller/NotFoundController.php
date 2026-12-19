<?php

declare(strict_types=1);

namespace Drupal\council_core\Controller;

use Drupal\Core\Link;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

/**
 * The "Page not found" page, in the GOV.UK pattern.
 *
 * It says what may have gone wrong with the address and where to go next,
 * with links that work without JavaScript. Search engines are asked not to
 * list it.
 */
final class NotFoundController {

  use StringTranslationTrait;

  /**
   * Builds the page.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  public function __invoke(): array {
    $links = array_filter([
      $this->link($this->t('Browse all services'), 'view.services.page_1'),
      $this->link($this->t('Find a service in the A to Z'), 'view.a_to_z.page_1'),
      $this->link($this->t('Search the site'), 'council_search.page'),
      $this->link($this->t('Go to the home page'), '<front>'),
    ]);
    return [
      'address' => [
        '#markup' => '<p>If you typed the web address, check it is correct.</p><p>If you pasted the web address, check you copied the entire address.</p><p>You can:</p>',
      ],
      'next' => [
        '#theme' => 'item_list',
        '#items' => $links,
        '#attributes' => ['class' => ['list', 'list--bullet']],
      ],
      '#attached' => [
        'html_head' => [
          [
            [
              '#tag' => 'meta',
              '#attributes' => ['name' => 'robots', 'content' => 'noindex'],
            ],
            'council_core_not_found_robots',
          ],
        ],
      ],
      // The links come and go with their views.
      '#cache' => [
        'tags' => ['config:views.view.services', 'config:views.view.a_to_z'],
      ],
    ];
  }

  /**
   * Returns a link to a route, or NULL if the site doesn't have it.
   */
  private function link(TranslatableMarkup $text, string $route): ?Link {
    try {
      $url = Url::fromRoute($route);
      // Build it now, so a missing route is found here.
      $url->toString();
      return Link::fromTextAndUrl($text, $url);
    }
    catch (RouteNotFoundException) {
      return NULL;
    }
  }

}
