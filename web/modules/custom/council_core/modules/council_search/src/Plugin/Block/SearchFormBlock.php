<?php

declare(strict_types=1);

namespace Drupal\council_search\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;

/**
 * A search box that sends its query to the search page.
 *
 * A plain GET form, so it needs no JavaScript: the search page runs the
 * search when it loads.
 */
#[Block(
  id: 'council_search_form',
  admin_label: new TranslatableMarkup('Site search form'),
  category: new TranslatableMarkup('Council tools'),
)]
final class SearchFormBlock extends BlockBase {

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The render array.
   */
  public function build(): array {
    return [
      '#theme' => 'council_search_form',
      '#action' => Url::fromRoute('council_search.page')->toString(),
    ];
  }

}
