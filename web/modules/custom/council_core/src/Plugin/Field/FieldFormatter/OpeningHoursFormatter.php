<?php

declare(strict_types=1);

namespace Drupal\council_core\Plugin\Field\FieldFormatter;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\council_core\OpeningHours;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shows opening hours as a table, with an "open now" status.
 *
 * The site is published as static HTML, so the server can't know whether a
 * place is open when someone visits. The table is plain HTML; the status is
 * worked out in the browser (js/opening-hours.js) from a JSON copy of the
 * hours, in the site's time zone wherever the visitor is.
 *
 * Changes for particular dates, such as bank holidays, are listed from today
 * for a number of days. The list is as of the last build: the static site is
 * rebuilt nightly, and the render cache expires at midnight.
 *
 * @extends \Drupal\Core\Field\FormatterBase<\Drupal\Core\Field\FieldItemListInterface<\Drupal\Core\Field\FieldItemInterface>>
 */
#[FieldFormatter(
  id: 'council_opening_hours',
  label: new TranslatableMarkup('Opening hours with open-now status'),
  field_types: ['office_hours'],
)]
final class OpeningHoursFormatter extends FormatterBase {

  /**
   * Constructs the formatter.
   *
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   * @param \Drupal\Core\Field\FieldDefinitionInterface $field_definition
   *   The field.
   * @param array<string, mixed> $settings
   *   The formatter settings.
   * @param string $label
   *   The label display setting.
   * @param string $view_mode
   *   The view mode.
   * @param array<string, mixed> $third_party_settings
   *   Third party settings.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory, for the site's time zone.
   */
  public function __construct(
    string $plugin_id,
    mixed $plugin_definition,
    FieldDefinitionInterface $field_definition,
    array $settings,
    string $label,
    string $view_mode,
    array $third_party_settings,
    protected TimeInterface $time,
    protected ConfigFactoryInterface $configFactory,
  ) {
    parent::__construct($plugin_id, $plugin_definition, $field_definition, $settings, $label, $view_mode, $third_party_settings);
  }

  /**
   * Creates the formatter.
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   * @param array<string, mixed> $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): self {
    return new self(
      $plugin_id,
      $plugin_definition,
      $configuration['field_definition'],
      $configuration['settings'],
      $configuration['label'],
      $configuration['view_mode'],
      $configuration['third_party_settings'],
      $container->get('datetime.time'),
      $container->get('config.factory'),
    );
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The default settings.
   */
  public static function defaultSettings(): array {
    return ['exception_days' => 60] + parent::defaultSettings();
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>
   *   The settings form.
   */
  public function settingsForm(array $form, FormStateInterface $form_state): array {
    return [
      'exception_days' => [
        '#type' => 'number',
        '#title' => $this->t('Show changes to opening hours for the next'),
        '#field_suffix' => $this->t('days'),
        '#min' => 0,
        '#default_value' => $this->getSetting('exception_days'),
      ],
    ];
  }

  /**
   * {@inheritdoc}
   *
   * @return list<string|\Drupal\Core\StringTranslation\TranslatableMarkup>
   *   The settings summary.
   */
  public function settingsSummary(): array {
    return [$this->t('Changes shown for the next @days days', ['@days' => $this->getSetting('exception_days')])];
  }

  /**
   * {@inheritdoc}
   *
   * @param \Drupal\Core\Field\FieldItemListInterface<\Drupal\Core\Field\FieldItemInterface> $items
   *   The office_hours field.
   * @param string $langcode
   *   The language code.
   *
   * @return array<int, array<string, mixed>>
   *   One render array for the whole field.
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $timezone = $this->timezone();
    $hours = new OpeningHours($items, $timezone);
    if ($hours->isEmpty()) {
      return [];
    }
    $now = (new \DateTimeImmutable('@' . $this->time->getRequestTime()))->setTimezone($timezone);
    $today = $now->setTime(0, 0);
    $until = $today->modify('+' . (int) $this->getSetting('exception_days') . ' days')->format('Y-m-d');
    $exceptions = array_filter(
      $hours->exceptions,
      static fn (string $date): bool => $date >= $today->format('Y-m-d') && $date <= $until,
      ARRAY_FILTER_USE_KEY,
    );

    $exception_rows = [];
    foreach ($exceptions as $date => $periods) {
      $exception_rows[] = [
        'date' => $date,
        'label' => (new \DateTimeImmutable($date, $timezone))->format('l j F'),
        'hours' => $this->describe($periods, $hours->comments[$date] ?? []),
      ];
    }

    return [
      [
        '#theme' => 'council_opening_hours',
        '#week' => $this->weekRows($hours),
        '#exceptions' => $exception_rows,
        // Safe inside <script>: the HEX flags escape <, >, & and quotes.
        '#schedule_json' => json_encode([
          'timezone' => $timezone->getName(),
          // Keyed by JavaScript's Date.getDay(): 0 is Sunday, as in
          // office_hours.
          'week' => (object) $hours->week,
          'exceptions' => (object) $exceptions,
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR),
        '#attached' => ['library' => ['council_core/opening_hours']],
        // The list of changes starts today, so it changes at midnight.
        '#cache' => ['max-age' => $today->modify('+1 day')->getTimestamp() - $now->getTimestamp()],
      ],
    ];
  }

  /**
   * Describes the weekly hours, one row per run of days with the same hours.
   *
   * @return list<array{days: string, hours: string}>
   *   Rows such as "Monday to Friday" / "9am to 5pm", from Monday.
   */
  private function weekRows(OpeningHours $hours): array {
    $names = [
      1 => $this->t('Monday'),
      2 => $this->t('Tuesday'),
      3 => $this->t('Wednesday'),
      4 => $this->t('Thursday'),
      5 => $this->t('Friday'),
      6 => $this->t('Saturday'),
      0 => $this->t('Sunday'),
    ];
    $runs = [];
    foreach (OpeningHours::WEEK as $day) {
      $text = $this->describe($hours->week[$day], $hours->comments[$day] ?? []);
      $last = array_key_last($runs);
      if ($last !== NULL && $runs[$last]['hours'] === $text) {
        $runs[$last]['days'][] = $day;
      }
      else {
        $runs[] = ['days' => [$day], 'hours' => $text];
      }
    }
    return array_map(fn (array $run): array => [
      'days' => match (count($run['days'])) {
        1 => (string) $names[$run['days'][0]],
        2 => (string) $this->t('@first and @last', [
          '@first' => $names[$run['days'][0]],
          '@last' => $names[$run['days'][1]],
        ]),
        default => (string) $this->t('@first to @last', [
          '@first' => $names[reset($run['days'])],
          '@last' => $names[end($run['days'])],
        ]),
      },
      'hours' => $run['hours'],
    ], $runs);
  }

  /**
   * Describes a day's hours, such as "9am to 12:30pm, 1:30pm to 5pm".
   *
   * @param list<array{0: int, 1: int}> $periods
   *   Opening periods, in minutes since midnight.
   * @param list<string> $comments
   *   Comments for the day.
   */
  private function describe(array $periods, array $comments): string {
    if ($periods === []) {
      $text = (string) $this->t('Closed');
    }
    elseif ($periods === [[0, 24 * 60]]) {
      $text = (string) $this->t('Open 24 hours');
    }
    else {
      $text = implode(', ', array_map(fn (array $period): string => (string) $this->t('@start to @end', [
        '@start' => self::formatTime($period[0]),
        '@end' => self::formatTime($period[1]),
      ]), $periods));
    }
    return $comments ? $text . ' (' . implode('; ', $comments) . ')' : $text;
  }

  /**
   * Formats a time the GOV.UK way: 9am, 5:30pm, midday, midnight.
   *
   * @param int $minutes
   *   Minutes since midnight, 0 to 1440.
   */
  public static function formatTime(int $minutes): string {
    $minutes %= 24 * 60;
    if ($minutes === 0) {
      return 'midnight';
    }
    if ($minutes === 12 * 60) {
      return 'midday';
    }
    [$hour, $minute] = [intdiv($minutes, 60), $minutes % 60];
    $suffix = $hour < 12 ? 'am' : 'pm';
    $hour = $hour % 12 ?: 12;
    return $minute ? sprintf('%d:%02d%s', $hour, $minute, $suffix) : $hour . $suffix;
  }

  /**
   * Gets the site's time zone.
   */
  private function timezone(): \DateTimeZone {
    $name = $this->configFactory->get('system.date')->get('timezone.default');
    return new \DateTimeZone(is_string($name) && $name !== '' ? $name : 'UTC');
  }

}
