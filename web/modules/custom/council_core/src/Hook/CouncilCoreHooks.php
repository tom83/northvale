<?php

declare(strict_types=1);

namespace Drupal\council_core\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\views\ViewExecutable;

/**
 * Hook implementations for Council Core.
 *
 * Uses the attribute-based OOP hooks introduced in Drupal 11.1, so no
 * procedural .module file is needed.
 */
final class CouncilCoreHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): ?string {
    if ($route_name !== 'help.page.council_core') {
      return NULL;
    }
    return '<p>' . $this->t('Site-specific functionality for the Northvale Council website: content model helpers, Layout Builder plugins and static-export integrations.') . '</p>';
  }

  /**
   * Implements hook_theme().
   *
   * @return array<string, array<string, mixed>>
   *   The theme hooks.
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'council_opening_hours' => [
        'variables' => [
          'week' => [],
          'exceptions' => [],
          'schedule_json' => '{}',
        ],
      ],
    ];
  }

  /**
   * Implements hook_preprocess_HOOK() for views_view.
   *
   * Adds links to each letter at the top of the A to Z.
   *
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  #[Hook('preprocess_views_view')]
  public function preprocessViewsView(array &$variables): void {
    $view = $variables['view'] ?? NULL;
    if (!$view instanceof ViewExecutable || $view->id() !== 'a_to_z' || empty($view->result)) {
      return;
    }
    $letters = [];
    foreach ($view->result as $row) {
      $letter = self::letter((string) $row->_entity->label());
      $letters[$letter] = [
        '#type' => 'link',
        '#title' => $letter,
        '#url' => Url::fromUserInput('#' . self::letterId($letter)),
      ];
    }
    $variables['header']['council_a_to_z_letters'] = [
      '#type' => 'html_tag',
      '#tag' => 'nav',
      '#attributes' => [
        'class' => ['a-to-z__letters'],
        'aria-label' => $this->t('Go to a letter'),
      ],
      'list' => [
        '#theme' => 'item_list',
        '#items' => array_values($letters),
      ],
    ];
  }

  /**
   * Implements hook_preprocess_HOOK() for views_view_list.
   *
   * Makes each letter of the A to Z a second-level heading that the letter
   * links point to.
   *
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  #[Hook('preprocess_views_view_list')]
  public function preprocessViewsViewList(array &$variables): void {
    $view = $variables['view'] ?? NULL;
    if (!$view instanceof ViewExecutable || $view->id() !== 'a_to_z' || empty($variables['title'])) {
      return;
    }
    $letter = self::letter(strip_tags((string) $variables['title']));
    $variables['title'] = $letter;
    $variables['heading_level'] = 'h2';
    $variables['heading_id'] = self::letterId($letter);
  }

  /**
   * Returns the letter a title is listed under, such as "A".
   */
  private static function letter(string $title): string {
    return mb_strtoupper(mb_substr(trim($title), 0, 1));
  }

  /**
   * Returns the HTML id of a letter's heading, such as "letter-a".
   */
  private static function letterId(string $letter): string {
    return 'letter-' . mb_strtolower($letter);
  }

}
