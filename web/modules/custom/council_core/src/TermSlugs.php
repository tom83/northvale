<?php

declare(strict_types=1);

namespace Drupal\council_core;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\pathauto\AliasCleanerInterface;
use Drupal\taxonomy\TermInterface;

/**
 * Maps taxonomy terms to URL slugs and back.
 *
 * Listing pages filter by term in the path (/news/topic/bins-and-recycling)
 * because the static site can't serve query strings. Slugs come from
 * Pathauto's cleaner, so they match the terms' own aliases.
 */
final class TermSlugs {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly AliasCleanerInterface $aliasCleaner,
  ) {}

  /**
   * Returns the URL slug for a term.
   */
  public function slug(TermInterface $term): string {
    return $this->aliasCleaner->cleanString((string) $term->label());
  }

  /**
   * Returns the terms in the given vocabularies, keyed by slug.
   *
   * If two terms clean to the same slug, the first by weight then name wins.
   *
   * @param string[] $vids
   *   Vocabulary IDs. Empty means every vocabulary.
   *
   * @return array<string, \Drupal\taxonomy\TermInterface>
   *   The terms, keyed by slug.
   */
  public function termsBySlug(array $vids): array {
    $storage = $this->entityTypeManager->getStorage('taxonomy_term');
    $query = $storage->getQuery()
      ->accessCheck(FALSE)
      ->sort('weight')
      ->sort('name');
    if ($vids) {
      $query->condition('vid', $vids, 'IN');
    }
    $terms = [];
    foreach ($storage->loadMultiple($query->execute()) as $term) {
      $terms += [$this->slug($term) => $term];
    }
    return $terms;
  }

  /**
   * Loads the term with the given slug, or NULL if there is none.
   *
   * @param string $slug
   *   The slug from the URL.
   * @param string[] $vids
   *   Vocabulary IDs. Empty means every vocabulary.
   */
  public function load(string $slug, array $vids): ?TermInterface {
    return $this->termsBySlug($vids)[$slug] ?? NULL;
  }

}
