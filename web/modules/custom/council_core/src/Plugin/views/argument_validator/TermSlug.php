<?php

declare(strict_types=1);

namespace Drupal\council_core\Plugin\views\argument_validator;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\council_core\TermSlugs;
use Drupal\views\Attribute\ViewsArgumentValidator;
use Drupal\views\Plugin\views\argument_validator\Entity;

/**
 * Turns a term slug in the URL into a term ID.
 *
 * Use with a term ID contextual filter, such as "Has taxonomy term ID", so
 * /news/topic/bins-and-recycling filters by that term. Unknown slugs fail
 * validation, and the view's "action to take" decides what happens (use
 * "Show Page not found").
 *
 * Tome's static export finds these pages through
 * \Drupal\council_tome\EventSubscriber\TermListingPathsSubscriber.
 */
#[ViewsArgumentValidator(
  id: 'council_term_slug',
  title: new TranslatableMarkup('Taxonomy term slug (Pathauto)'),
  entity_type: 'taxonomy_term',
)]
final class TermSlug extends Entity implements CacheableDependencyInterface {

  /**
   * The term slug lookup.
   */
  protected TermSlugs $termSlugs;

  /**
   * Constructs a TermSlug validator.
   *
   * @param array<string, mixed> $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Drupal\Core\Entity\EntityTypeBundleInfoInterface $entity_type_bundle_info
   *   The bundle info service.
   * @param \Drupal\council_core\TermSlugs $term_slugs
   *   The term slug lookup.
   */
  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    EntityTypeManagerInterface $entity_type_manager,
    EntityTypeBundleInfoInterface $entity_type_bundle_info,
    TermSlugs $term_slugs,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition, $entity_type_manager, $entity_type_bundle_info);
    $this->termSlugs = $term_slugs;
    $this->multipleCapable = FALSE;
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The option definitions.
   */
  protected function defineOptions(): array {
    $options = parent::defineOptions();
    // Only one term per path, and terms must be viewable.
    $options['multiple'] = ['default' => 0];
    $options['access'] = ['default' => TRUE];
    $options['operation'] = ['default' => 'view'];
    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function validateArgument(mixed $argument): bool {
    $bundles = isset($this->options['bundles']) && is_array($this->options['bundles']) ? array_keys(array_filter($this->options['bundles'])) : [];
    $term = $this->termSlugs->load((string) $argument, $bundles);
    if ($term === NULL || !$this->validateEntity($term)) {
      return FALSE;
    }
    $this->argument->argument = $term->id();
    $this->argument->validated_title = $term->label();
    return TRUE;
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, string[]>
   *   The dependencies, keyed by type.
   */
  public function calculateDependencies(): array {
    $dependencies = parent::calculateDependencies();
    $dependencies['module'][] = 'council_core';
    return $dependencies;
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheContexts(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags(): array {
    // A renamed or new term changes which slugs are valid.
    return ['taxonomy_term_list'];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheMaxAge(): int {
    return Cache::PERMANENT;
  }

}
