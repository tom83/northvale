<?php

declare(strict_types=1);

namespace Drupal\northvale\Hook;

use Drupal\block_content\BlockContentInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\EntityViewBuilder;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Path\PathMatcherInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\link\LinkItemInterface;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\ParagraphInterface;
use Drupal\views\ViewExecutable;

/**
 * Hook implementations for the Northvale theme.
 *
 * Most of this turns field values into the plain values the theme's
 * components take (strings and lists of links), so the templates stay
 * simple. The rest sets heading levels, which depend on where something is
 * shown, not on the content.
 */
final class NorthvaleHooks {

  /**
   * The render array key for a teaser's heading level.
   */
  public const HEADING_LEVEL = '#northvale_heading_level';

  public function __construct(
    private readonly PathMatcherInterface $pathMatcher,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly RendererInterface $renderer,
  ) {}

  /**
   * Prepares Layout Builder blocks for their components.
   *
   * @param mixed[] $variables
   *   The template variables.
   */
  #[Hook('preprocess_block')]
  public function preprocessBlock(array &$variables): void {
    $block = $variables['content']['#block_content'] ?? NULL;
    if (!$block instanceof BlockContentInterface) {
      return;
    }
    // The block's fields are built when it renders. Build them now, so the
    // templates can place each field where the component wants it.
    $this->buildEntity($variables['content'], 'block_content');
    $cacheability = CacheableMetadata::createFromRenderArray($variables);
    switch ($block->bundle()) {
      case 'top_tasks':
      case 'quick_links':
        $variables['links'] = $this->links($block->get('field_links'), $cacheability);
        break;

      case 'hero':
        // On the home page the hero's heading is the page's main heading,
        // and the page title block is hidden there.
        $variables['heading_level'] = $this->pathMatcher->isFrontPage() ? 'h1' : 'h2';
        $cacheability->addCacheContexts(['url.path.is_front']);
        $variables['link'] = $this->links($block->get('field_link'), $cacheability)[0] ?? NULL;
        break;

      case 'media_text':
        $variables['link'] = $this->links($block->get('field_link'), $cacheability)[0] ?? NULL;
        break;

      case 'card_grid':
        // Cards are headed one level below the block's own heading.
        $level = ($variables['label'] ?? '') !== '' ? 'h3' : 'h2';
        foreach ($variables['content']['field_cards'] ?? [] as $delta => $card) {
          if (is_int($delta)) {
            self::setHeadingLevel($variables['content']['field_cards'][$delta], $level);
          }
        }
        break;
    }
    $cacheability->applyTo($variables);
  }

  /**
   * Prepares cards for the card component.
   *
   * @param mixed[] $variables
   *   The template variables.
   */
  #[Hook('preprocess_paragraph')]
  public function preprocessParagraph(array &$variables): void {
    $paragraph = $variables['paragraph'] ?? NULL;
    if (!$paragraph instanceof ParagraphInterface) {
      return;
    }
    $level = $variables['elements'][self::HEADING_LEVEL] ?? 'h2';
    if ($paragraph->bundle() === 'card') {
      $cacheability = CacheableMetadata::createFromRenderArray($variables);
      $variables['link'] = $this->links($paragraph->get('field_link'), $cacheability)[0] ?? NULL;
      $variables['heading_level'] = $level;
      $cacheability->applyTo($variables);
    }
    elseif ($paragraph->bundle() === 'content_card') {
      // The node teaser inside takes the card's heading level.
      foreach ($variables['content']['field_content'] ?? [] as $delta => $item) {
        if (is_int($delta)) {
          self::setHeadingLevel($variables['content']['field_content'][$delta], $level);
        }
      }
    }
  }

  /**
   * Gives teasers their heading level and their date as text.
   *
   * @param mixed[] $variables
   *   The template variables.
   */
  #[Hook('preprocess_node')]
  public function preprocessNode(array &$variables): void {
    $node = $variables['node'] ?? NULL;
    if (!$node instanceof NodeInterface) {
      return;
    }
    if ($variables['view_mode'] === 'teaser') {
      $variables['heading_level'] = $variables['elements'][self::HEADING_LEVEL] ?? 'h2';
      // News and events show their date, as text for the card component.
      $date = $variables['content']['field_date'] ?? $variables['content']['field_event_date'] ?? NULL;
      $variables['meta'] = is_array($date) ? $this->plainText($date) : '';
    }
    if ($variables['view_mode'] === 'full' && $node->hasField('field_start_link')) {
      $cacheability = CacheableMetadata::createFromRenderArray($variables);
      $variables['start_link'] = $this->links($node->get('field_start_link'), $cacheability)[0] ?? NULL;
      $cacheability->applyTo($variables);
    }
    if ($variables['view_mode'] === 'full' && $node->hasField('field_booking_link')) {
      $cacheability = CacheableMetadata::createFromRenderArray($variables);
      $variables['booking_link'] = $this->links($node->get('field_booking_link'), $cacheability)[0] ?? NULL;
      $cacheability->applyTo($variables);
    }
  }

  /**
   * Heads teasers in listing blocks one level down, under the block title.
   *
   * @param mixed[] $variables
   *   The template variables.
   */
  #[Hook('preprocess_views_view_unformatted')]
  public function preprocessViewsViewUnformatted(array &$variables): void {
    $view = $variables['view'] ?? NULL;
    if (!$view instanceof ViewExecutable || $view->display_handler->getPluginId() !== 'block') {
      return;
    }
    foreach ($variables['rows'] as $delta => $row) {
      if (isset($row['content']) && is_array($row['content'])) {
        self::setHeadingLevel($variables['rows'][$delta]['content'], 'h3');
      }
    }
  }

  /**
   * Hides image previews from users who may not see them.
   *
   * @param mixed[] $variables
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

  /**
   * Renders a field as one line of plain text.
   *
   * @param array<string|int, mixed> $build
   *   The field's render array.
   *
   * @return string
   *   The text, without HTML or extra spaces.
   */
  private function plainText(array $build): string {
    $build['#label_display'] = 'hidden';
    $html = (string) $this->renderer->render($build);
    return trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5)));
  }

  /**
   * Builds an entity's render array now, rather than when it renders.
   *
   * @param array<string|int, mixed> $build
   *   The render array from the entity's view builder.
   * @param string $entity_type_id
   *   The entity type.
   */
  private function buildEntity(array &$build, string $entity_type_id): void {
    $builder = $this->entityTypeManager->getViewBuilder($entity_type_id);
    if (!$builder instanceof EntityViewBuilder) {
      return;
    }
    $callbacks = $build['#pre_render'] ?? [];
    $build_callback = [$builder, 'build'];
    if (!in_array($build_callback, $callbacks, TRUE)) {
      return;
    }
    $build = $builder->build($build);
    // Don't build it twice.
    $build['#pre_render'] = array_values(array_filter(
      $callbacks,
      static fn ($callback): bool => $callback !== $build_callback,
    ));
  }

  /**
   * Sets the heading level of an entity's render array, such as a teaser.
   *
   * Entities are render cached, so the level is part of the cache keys: the
   * same teaser can be an h2 in one place and an h3 in another.
   *
   * @param array<string|int, mixed> $build
   *   The entity's render array.
   * @param string $level
   *   The heading element, such as "h3".
   */
  public static function setHeadingLevel(array &$build, string $level): void {
    $build[self::HEADING_LEVEL] = $level;
    if (isset($build['#cache']['keys'])) {
      $build['#cache']['keys'][] = 'heading_' . $level;
    }
  }

  /**
   * Gets a link field's links as plain values.
   *
   * @param \Drupal\Core\Field\FieldItemListInterface<\Drupal\Core\Field\FieldItemInterface> $items
   *   The link field.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheability
   *   Collects the cacheability of the generated URLs, such as path aliases.
   *
   * @return list<array{title: string, url: string}>
   *   The links.
   */
  private function links(FieldItemListInterface $items, CacheableMetadata $cacheability): array {
    $links = [];
    foreach ($items as $item) {
      if (!$item instanceof LinkItemInterface || $item->isEmpty()) {
        continue;
      }
      $url = $item->getUrl()->toString(TRUE);
      $cacheability->addCacheableDependency($url);
      $links[] = [
        'title' => (string) ($item->get('title')->getValue() ?: $url->getGeneratedUrl()),
        'url' => $url->getGeneratedUrl(),
      ];
    }
    return $links;
  }

}
