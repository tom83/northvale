/**
 * @file
 * Shows whether a place is open now, under its opening hours.
 *
 * The page is static HTML, so this runs in the browser, in the site's time
 * zone wherever the visitor is. It updates every minute.
 */
((Drupal, once, councilOpeningHours) => {
  const { status, formatTime } = councilOpeningHours;
  const DAYS = [
    Drupal.t('Sunday'),
    Drupal.t('Monday'),
    Drupal.t('Tuesday'),
    Drupal.t('Wednesday'),
    Drupal.t('Thursday'),
    Drupal.t('Friday'),
    Drupal.t('Saturday'),
  ];

  /**
   * Describes a status from councilOpeningHours.status().
   *
   * @return {string}
   *   Such as "Open now. Closes at 5pm."
   */
  function describe(result) {
    if (result.open) {
      return Drupal.t('Open now. Closes at @time.', {
        '@time': formatTime(result.closes),
      });
    }
    const { opens } = result;
    if (!opens) {
      return Drupal.t('Closed now.');
    }
    const time = formatTime(opens.minutes);
    if (opens.days === 0) {
      return Drupal.t('Closed now. Opens today at @time.', { '@time': time });
    }
    if (opens.days === 1) {
      return Drupal.t('Closed now. Opens tomorrow at @time.', {
        '@time': time,
      });
    }
    if (opens.days < 7) {
      return Drupal.t('Closed now. Opens on @day at @time.', {
        '@day': DAYS[opens.weekday],
        '@time': time,
      });
    }
    const date = new Date(`${opens.key}T12:00:00Z`).toLocaleDateString(
      'en-GB',
      { day: 'numeric', month: 'long', timeZone: 'UTC' },
    );
    return Drupal.t('Closed now. Opens on @date at @time.', {
      '@date': date,
      '@time': time,
    });
  }

  Drupal.behaviors.councilOpeningHours = {
    attach(context) {
      once('council-opening-hours', '[data-council-opening-hours]', context).forEach(
        (element) => {
          const output = element.querySelector('[data-opening-hours-status]');
          const json = element.querySelector('[data-opening-hours-schedule]');
          if (!output || !json) {
            return;
          }
          const schedule = JSON.parse(json.textContent);
          const update = () => {
            const result = status(schedule, new Date());
            if (!result) {
              return;
            }
            output.textContent = describe(result);
            output.classList.toggle('opening-hours__status--open', result.open);
            output.hidden = false;
          };
          update();
          setInterval(update, 60 * 1000);
        },
      );
    },
  };
})(Drupal, once, window.councilOpeningHours);
