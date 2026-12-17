<?php

declare(strict_types=1);

namespace Drupal\council_tome\EventSubscriber;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Url;
use Drupal\council_forms\StaticForms;
use Drupal\tome_static\Event\CollectPathsEvent;
use Drupal\tome_static\Event\TomeStaticEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Adds the webforms published on the static site to Tome's static export.
 *
 * Webforms are config entities, which Tome doesn't export. For each webform
 * that Council Forms publishes on the static site, this adds its page, its
 * confirmation page and its field list (fields.json), which the form
 * endpoint reads.
 *
 * @see \Drupal\council_forms\StaticForms
 */
final class StaticFormPathsSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ?StaticForms $staticForms = NULL,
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
   * Adds the paths of each webform published on the static site.
   */
  public function collectPaths(CollectPathsEvent $event): void {
    if ($this->staticForms === NULL || !$this->entityTypeManager->hasDefinition('webform')) {
      return;
    }
    /** @var \Drupal\webform\WebformInterface[] $webforms */
    $webforms = $this->entityTypeManager->getStorage('webform')->loadMultiple();
    foreach ($webforms as $webform) {
      // Tome collects paths as the anonymous user.
      if (!$this->staticForms->isStatic($webform) || !$webform->access('submission_create')) {
        continue;
      }
      $parameters = ['webform' => $webform->id()];
      $event->addPath($webform->toUrl()->toString());
      $event->addPath(Url::fromRoute('entity.webform.confirmation', $parameters)->toString());
      $event->addPath(Url::fromRoute('council_forms.fields', $parameters)->toString());
    }
  }

}
