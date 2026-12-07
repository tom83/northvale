<?php

declare(strict_types=1);

namespace Drupal\council_bins\Form;

use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Settings for the bin collection day lookup.
 *
 * The one that changes every year is the list of moved collections, around
 * Christmas and other bank holidays.
 */
final class BinSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'council_bins_settings';
  }

  /**
   * Gets the config this form changes.
   *
   * @return list<string>
   *   The config names.
   */
  protected function getEditableConfigNames(): array {
    return ['council_bins.settings'];
  }

  /**
   * Builds the form.
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>
   *   The form.
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $changes = $this->config('council_bins.settings')->get('date_changes') ?? [];

    $form['date_changes'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Moved collections'),
      '#description' => $this->t('One moved collection a line: the usual date, then the date it moves to, as year-month-day. For example, <code>2026-12-25, 2026-12-26</code> moves Christmas Day collections to Boxing Day. The lookup shows these as changed. Old dates can stay.'),
      '#default_value' => implode("\n", array_map(
        static fn (array $change): string => "{$change['usual']}, {$change['moved_to']}",
        $changes,
      )),
      '#rows' => max(5, count($changes) + 2),
    ];

    $form['week_a_start'] = [
      '#type' => 'date',
      '#title' => $this->t('Start of an "A" week'),
      '#description' => $this->t('Any Monday that starts an "A" week. Weeks alternate A, B, A, B from it, both ways. Each street has recycling on its A or B weeks, and general waste on the others.'),
      '#config_target' => 'council_bins.settings:week_a_start',
      '#required' => TRUE,
    ];

    $months = [];
    for ($month = 1; $month <= 12; $month++) {
      $months[$month] = DrupalDateTime::createFromArray(['year' => 2000, 'month' => $month, 'day' => 1])->format('F');
    }
    $form['garden_waste'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Garden waste season'),
      '#description' => $this->t('Garden waste goes with recycling in these months.'),
    ];
    $form['garden_waste']['first_month'] = [
      '#type' => 'select',
      '#title' => $this->t('From'),
      '#options' => $months,
      '#config_target' => 'council_bins.settings:garden_waste.first_month',
    ];
    $form['garden_waste']['last_month'] = [
      '#type' => 'select',
      '#title' => $this->t('To'),
      '#options' => $months,
      '#config_target' => 'council_bins.settings:garden_waste.last_month',
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * Checks the moved collections, the A week and the garden waste season.
   *
   * @param mixed[] &$form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $changes = [];
    $problems = [];
    $lines = preg_split('/\R/', trim((string) $form_state->getValue('date_changes'))) ?: [];
    foreach (array_filter(array_map('trim', $lines)) as $line) {
      $dates = array_map('trim', explode(',', $line));
      if (count($dates) !== 2 || !self::isDate($dates[0]) || !self::isDate($dates[1])) {
        $problems[] = $this->t('"@line" should be two dates, such as 2026-12-25, 2026-12-26.', ['@line' => $line]);
        continue;
      }
      [$usual, $moved_to] = $dates;
      if ($usual === $moved_to) {
        $problems[] = $this->t('"@line" moves a collection to the same day.', ['@line' => $line]);
      }
      elseif (isset($changes[$usual])) {
        $problems[] = $this->t('@date is moved more than once.', ['@date' => $usual]);
      }
      $changes[$usual] = ['usual' => $usual, 'moved_to' => $moved_to];
    }
    if ($problems) {
      // One error lists every line to fix.
      $form_state->setErrorByName('date_changes', implode(' ', $problems));
    }
    ksort($changes);
    $form_state->set('date_changes', array_values($changes));

    $week_a_start = (string) $form_state->getValue('week_a_start');
    if (self::isDate($week_a_start) && date('N', (int) strtotime($week_a_start)) !== '1') {
      $form_state->setErrorByName('week_a_start', $this->t('The start of an "A" week must be a Monday.'));
    }
    if ((int) $form_state->getValue('first_month') > (int) $form_state->getValue('last_month')) {
      $form_state->setErrorByName('first_month', $this->t('The garden waste season must start before it ends.'));
    }

    parent::validateForm($form, $form_state);
  }

  /**
   * Saves the moved collections.
   *
   * @param mixed[] &$form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // The other settings are saved by their #config_target.
    $this->config('council_bins.settings')
      ->set('date_changes', $form_state->get('date_changes'))
      ->save();
    parent::submitForm($form, $form_state);
  }

  /**
   * Checks a string is a real date, as Y-m-d.
   */
  private static function isDate(string $value): bool {
    return (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts)
      && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
  }

}
