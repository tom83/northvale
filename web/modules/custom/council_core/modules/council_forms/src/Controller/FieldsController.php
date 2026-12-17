<?php

declare(strict_types=1);

namespace Drupal\council_forms\Controller;

use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\council_forms\StaticForms;
use Drupal\webform\WebformInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Publishes a webform's fields for the static site's form endpoint.
 */
final class FieldsController implements ContainerInjectionInterface {

  use AutowireTrait;

  public function __construct(
    private readonly StaticForms $staticForms,
  ) {}

  /**
   * Returns the fields of a webform that is published on the static site.
   */
  public function __invoke(WebformInterface $webform): CacheableJsonResponse {
    if (!$this->staticForms->isStatic($webform)) {
      throw new NotFoundHttpException();
    }
    $response = new CacheableJsonResponse($this->staticForms->describe($webform));
    $response->addCacheableDependency(CacheableMetadata::createFromObject($webform));
    return $response;
  }

}
