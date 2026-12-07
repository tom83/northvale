<?php

declare(strict_types=1);

namespace Drupal\council_bins\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for Council Bins.
 */
final class CouncilBinsHooks {

  /**
   * Implements hook_theme().
   *
   * @return array<string, array<string, mixed>>
   *   The theme hooks.
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'council_bin_lookup' => [
        'variables' => ['streets_url' => '', 'no_script_message' => ''],
      ],
    ];
  }

}
