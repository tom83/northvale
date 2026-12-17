<?php

declare(strict_types=1);

namespace Drupal\council_forms;

use Drupal\Component\Utility\Html;
use Drupal\Core\Url;
use Drupal\webform\Entity\WebformOptions;
use Drupal\webform\WebformInterface;

/**
 * Describes webforms for the static site and its form endpoint.
 *
 * The static site has no Drupal to submit a form to. A webform that an
 * editor publishes on the static site posts instead to the form endpoint
 * (functions/api/forms/[form].js), which checks the answers against the
 * field list that fields() returns, published at /forms/{id}/fields.json.
 */
final class StaticForms {

  /**
   * The element types the form endpoint can check.
   */
  public const TYPES = ['textfield', 'textarea', 'email', 'tel', 'radios', 'select'];

  /**
   * Whether the webform is published on the static site.
   */
  public function isStatic(WebformInterface $webform): bool {
    return (bool) $webform->getThirdPartySetting('council_forms', 'static', FALSE)
      && $webform->isOpen();
  }

  /**
   * Returns the URL the webform's form posts to on the static site.
   */
  public function endpoint(WebformInterface $webform): string {
    return Url::fromUri('base:api/forms/' . $webform->id())->toString();
  }

  /**
   * Returns the webform's fields, as the form endpoint checks them.
   *
   * @return array<string, mixed>
   *   The form's page and confirmation page, and its fields in order. Each
   *   field has its name, label, type, whether it is required, its error
   *   message when it is missing, its maximum length and options if it has
   *   them, the HTML id that the error summary links to (the first option,
   *   for radios) and the id of the element that its error message goes
   *   before.
   */
  public function describe(WebformInterface $webform): array {
    $fields = [];
    foreach ($webform->getElementsInitializedFlattenedAndHasValue() as $name => $element) {
      $type = $element['#type'] ?? '';
      if (!in_array($type, self::TYPES, TRUE) || ($element['#access'] ?? TRUE) === FALSE) {
        continue;
      }
      $label = (string) ($element['#title'] ?? $name);
      $field = [
        'name' => (string) $name,
        'label' => $label,
        'type' => $type,
        'required' => !empty($element['#required']),
        'requiredError' => (string) ($element['#required_error'] ?? ''),
        'maxlength' => isset($element['#maxlength']) ? (int) $element['#maxlength'] : NULL,
        'id' => Html::getId('edit-' . $name),
      ];
      $field['errorBefore'] = $field['id'];
      if (in_array($type, ['radios', 'select'], TRUE)) {
        $options = array_map('strval', array_keys(WebformOptions::getElementOptions($element)));
        $field['options'] = $options;
        if ($type === 'radios' && $options) {
          $field['id'] = Html::getId('edit-' . $name . '-' . $options[0]);
        }
      }
      $fields[] = $field;
    }
    return [
      'id' => $webform->id(),
      'title' => $webform->label(),
      'page' => $this->pageUrl($webform),
      'confirmation' => rtrim(Url::fromRoute('entity.webform.confirmation', ['webform' => $webform->id()])->toString(), '/') . '/',
      'fields' => $fields,
    ];
  }

  /**
   * Returns the URL of the webform's page, with a slash at the end.
   *
   * The static site saves each page as a directory with an index.html, which
   * the form endpoint reads by this URL.
   */
  public function pageUrl(WebformInterface $webform): string {
    return rtrim($webform->toUrl()->toString(), '/') . '/';
  }

}
