<?php

declare(strict_types=1);

namespace Drupal\council_tome\EventSubscriber;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\council_core\TermSlugs;
use Drupal\tome_static\Event\CollectPathsEvent;
use Drupal\tome_static\Event\TomeStaticEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Adds the term-filtered listing pages to Tome's static export.
 *
 * Tome exports routes without parameters and every entity's page, but not
 * view pages with a contextual filter such as /news/topic/%. This adds one
 * path per term for each enabled view page whose only contextual filter uses
 * the council_term_slug validator.
 *
 * @see \Drupal\council_core\Plugin\views\argument_validator\TermSlug
 */
final class TermListingPathsSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly TermSlugs $termSlugs,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      TomeStaticEvents::COLLECT_PATHS => 'collectPaths',
    ];
  }

  /**
   * Adds a path for every term of every term-filtered listing page.
   */
  public function collectPaths(CollectPathsEvent $event): void {
    foreach ($this->listingPagePatterns() as $pattern => $vids) {
      foreach ($this->termSlugs->termsBySlug($vids) as $slug => $term) {
        // Tome collects paths as the anonymous user.
        if ($term->access('view')) {
          $event->addPath(str_contains($pattern, '%')
            ? preg_replace('/%/', $slug, $pattern, 1)
            : "$pattern/$slug");
        }
      }
    }
  }

  /**
   * Returns the term-filtered view page paths.
   *
   * @return array<string, string[]>
   *   Vocabulary IDs keyed by path pattern, such as "/news/topic/%".
   */
  private function listingPagePatterns(): array {
    $patterns = [];
    /** @var \Drupal\views\ViewEntityInterface[] $views */
    $views = $this->entityTypeManager->getStorage('view')->loadByProperties(['status' => TRUE]);
    foreach ($views as $view) {
      $executable = $view->getExecutable();
      foreach (array_keys($view->get('display')) as $display_id) {
        if (!$executable->setDisplay($display_id) || $executable->display_handler->getPluginId() !== 'page' || !$executable->display_handler->isEnabled()) {
          continue;
        }
        $arguments = $executable->display_handler->getOption('arguments');
        if (count($arguments) !== 1) {
          continue;
        }
        $argument = reset($arguments);
        if (($argument['validate']['type'] ?? '') !== 'council_term_slug') {
          continue;
        }
        $bundles = $argument['validate_options']['bundles'] ?? [];
        $patterns['/' . $executable->display_handler->getPath()] = array_keys(array_filter($bundles));
      }
    }
    return $patterns;
  }

}
