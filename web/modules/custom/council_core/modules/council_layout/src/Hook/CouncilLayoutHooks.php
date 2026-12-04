<?php

declare(strict_types=1);

namespace Drupal\council_layout\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for Council Layout.
 */
final class CouncilLayoutHooks {

  /**
   * Implements hook_theme().
   *
   * Templates for the Layout Builder blocks that need specific markup. The
   * theme can override them (Phase 5).
   *
   * @return array<string, array<string, string>>
   *   Theme hooks, keyed by name.
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'paragraph__accordion_item' => ['base hook' => 'paragraph'],
      'block__block_content__type__alert' => ['base hook' => 'block'],
      'block__block_content__type__media_text' => ['base hook' => 'block'],
    ];
  }

}
