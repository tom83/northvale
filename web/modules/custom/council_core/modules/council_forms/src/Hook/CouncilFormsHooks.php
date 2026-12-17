<?php

declare(strict_types=1);

namespace Drupal\council_forms\Hook;

use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\council_forms\StaticForms;
use Drupal\webform\WebformInterface;
use Drupal\webform\WebformSubmissionForm;
use Drupal\webform\WebformSubmissionInterface;

/**
 * Hook implementations for Council Forms.
 */
final class CouncilFormsHooks {

  use StringTranslationTrait;

  public function __construct(
    private readonly StaticForms $staticForms,
  ) {}

  /**
   * Implements hook_webform_submission_form_alter().
   *
   * A webform published on the static site posts to the form endpoint, not
   * to Drupal. Each field it checks is marked with data-council-field, so
   * the endpoint can show its error message there.
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  #[Hook('webform_submission_form_alter')]
  public function webformSubmissionFormAlter(array &$form, FormStateInterface $form_state): void {
    $form_object = $form_state->getFormObject();
    if (!$form_object instanceof WebformSubmissionForm || $form_object->getOperation() !== 'add') {
      return;
    }
    $submission = $form_object->getEntity();
    if (!$submission instanceof WebformSubmissionInterface) {
      return;
    }
    $webform = $submission->getWebform();
    if (!$this->staticForms->isStatic($webform)) {
      return;
    }
    $form['#action'] = $this->staticForms->endpoint($webform);
    $form['#attributes']['data-council-form'] = $webform->id();
    foreach ($this->staticForms->describe($webform)['fields'] as $field) {
      $element = &self::findElement($form['elements'], $field['name']);
      if ($element !== NULL) {
        $element['#wrapper_attributes']['data-council-field'] = $field['name'];
      }
      unset($element);
    }
  }

  /**
   * Implements hook_webform_third_party_settings_form_alter().
   *
   * Lets editors choose which webforms are published on the static site.
   *
   * @param array<string, mixed> $form
   *   The webform's third-party settings form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  #[Hook('webform_third_party_settings_form_alter')]
  public function webformThirdPartySettingsFormAlter(array &$form, FormStateInterface $form_state): void {
    $form_object = $form_state->getFormObject();
    $webform = $form_object instanceof EntityFormInterface ? $form_object->getEntity() : NULL;
    if (!$webform instanceof WebformInterface) {
      return;
    }
    $form['third_party_settings']['council_forms'] = [
      '#type' => 'details',
      '#title' => $this->t('Static site'),
      '#open' => TRUE,
      'static' => [
        '#type' => 'checkbox',
        '#title' => $this->t('Publish on the static site'),
        '#description' => $this->t('The form is exported with the site and posts to its form endpoint, which checks the answers and shows the confirmation page. The endpoint keeps nothing. It checks these element types: @types. Other elements are not checked.', [
          '@types' => implode(', ', StaticForms::TYPES),
        ]),
        '#default_value' => $webform->getThirdPartySetting('council_forms', 'static', FALSE),
      ],
    ];
  }

  /**
   * Finds an element by key anywhere in a form's elements.
   *
   * @param array<string, mixed> $elements
   *   The elements to search.
   * @param string $name
   *   The element's key.
   *
   * @return array<string, mixed>|null
   *   A reference to the element, or NULL if there is none.
   */
  private static function &findElement(array &$elements, string $name): ?array {
    $none = NULL;
    if (isset($elements[$name]) && is_array($elements[$name])) {
      return $elements[$name];
    }
    foreach ($elements as $key => &$child) {
      if (!str_starts_with((string) $key, '#') && is_array($child)) {
        $found = &self::findElement($child, $name);
        if ($found !== NULL) {
          return $found;
        }
      }
    }
    return $none;
  }

}
