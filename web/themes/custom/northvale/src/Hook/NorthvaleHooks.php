<?php

declare(strict_types=1);

namespace Drupal\northvale\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for northvale.
 */
final class NorthvaleHooks {

  /**
   * Hides image previews from users who may not see them.
   *
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  #[Hook('preprocess_image_widget')]
  public function preprocessImageWidget(array &$variables): void {
    $data = &$variables['data'];
    // This prevents image widget templates from rendering preview container
    // HTML to users that do not have permission to access these previews.
    // @todo revisit in https://drupal.org/node/953034
    // @todo revisit in https://drupal.org/node/3114318
    if (isset($data['preview']['#access']) && $data['preview']['#access'] === FALSE) {
      unset($data['preview']);
    }
  }

}
