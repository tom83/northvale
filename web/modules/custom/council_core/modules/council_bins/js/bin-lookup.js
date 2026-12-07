/**
 * @file
 * The bin collection day lookup.
 *
 * Fetches the street list once, searches it as people type a street and
 * submit, and lists the street's next collections. Results go into a live
 * region, and focus moves to them, so screen reader users hear them.
 */
((Drupal, once, councilBinCollections) => {
  const { search, collections } = councilBinCollections;

  const BINS = {
    recycling: Drupal.t('Recycling (blue bin)'),
    general: Drupal.t('General waste (black bin)'),
    garden: Drupal.t('Garden waste (brown bin, if you subscribe)'),
    food: Drupal.t('Food waste (green caddy)'),
  };
  const DAYS = [
    Drupal.t('Sundays'),
    Drupal.t('Mondays'),
    Drupal.t('Tuesdays'),
    Drupal.t('Wednesdays'),
    Drupal.t('Thursdays'),
    Drupal.t('Fridays'),
    Drupal.t('Saturdays'),
  ];

  /**
   * Creates an element with text.
   */
  function element(tag, text) {
    const el = document.createElement(tag);
    if (text !== undefined) {
      el.textContent = text;
    }
    return el;
  }

  /**
   * Creates a heading that takes focus, so screen readers read from it.
   */
  function focusHeading(text) {
    const heading = element('h3', text);
    heading.tabIndex = -1;
    heading.className = 'bin-lookup__heading';
    return heading;
  }

  /**
   * Formats a Y-m-d date: "Tuesday 8 December".
   */
  function longDate(ymd) {
    return new Date(`${ymd}T12:00:00Z`).toLocaleDateString('en-GB', {
      weekday: 'long',
      day: 'numeric',
      month: 'long',
      timeZone: 'UTC',
    });
  }

  /**
   * Describes a collection date: "Today", "Tomorrow" or "Tuesday 8 December".
   */
  function dateLabel(collection) {
    if (collection.days === 0) {
      return Drupal.t('Today');
    }
    if (collection.days === 1) {
      return Drupal.t('Tomorrow');
    }
    return longDate(collection.date);
  }

  /**
   * Shows a street's next collections.
   */
  function showStreet(results, street, data) {
    const next = collections(street, data, new Date());
    const heading = focusHeading(`${street.name}, ${street.locality}`);
    const day = element(
      'p',
      Drupal.t('Bins are collected on @day. Put them out by 7am.', {
        '@day': DAYS[street.day % 7],
      }),
    );
    const list = element('ul');
    list.className = 'bin-lookup__collections';
    next.forEach((collection) => {
      const item = element('li');
      item.append(
        element('strong', dateLabel(collection)),
        `: ${collection.bins.map((bin) => BINS[bin]).join(', ')}`,
      );
      if (collection.movedFrom) {
        const moved = element(
          'span',
          Drupal.t('Changed: this is instead of @date.', {
            '@date': longDate(collection.movedFrom),
          }),
        );
        moved.className = 'bin-lookup__moved';
        item.append(' ', moved);
      }
      list.append(item);
    });
    results.replaceChildren(heading, day, list);
    heading.focus();
  }

  /**
   * Lets someone choose between several matching streets.
   */
  function showChoices(results, streets, data) {
    const heading = focusHeading(Drupal.t('Choose your street'));
    const list = element('ul');
    list.className = 'bin-lookup__choices';
    streets.forEach((street) => {
      const button = element('button', `${street.name}, ${street.locality}`);
      button.type = 'button';
      button.addEventListener('click', () => showStreet(results, street, data));
      const item = element('li');
      item.append(button);
      list.append(item);
    });
    results.replaceChildren(heading, list);
    heading.focus();
  }

  /**
   * Shows a message, such as no matches.
   */
  function showMessage(results, text) {
    const heading = focusHeading(text);
    results.replaceChildren(heading);
    heading.focus();
  }

  Drupal.behaviors.councilBinLookup = {
    attach(context) {
      once('council-bin-lookup', '[data-council-bin-lookup]', context).forEach(
        (wrapper) => {
          const form = wrapper.querySelector('[data-bin-lookup-form]');
          const results = wrapper.querySelector('[data-bin-lookup-results]');
          const noJs = wrapper.querySelector('[data-bin-lookup-no-js]');
          if (!form || !results) {
            return;
          }
          let data = null;
          const load = () => {
            data =
              data ||
              fetch(wrapper.dataset.streetsUrl).then((response) => {
                if (!response.ok) {
                  throw new Error(`HTTP ${response.status}`);
                }
                return response.json();
              });
            return data;
          };

          form.addEventListener('submit', (event) => {
            event.preventDefault();
            const query = form.elements.street.value;
            load()
              .then((streets) => {
                const matches = search(streets.streets, query);
                if (matches.length === 0) {
                  showMessage(
                    results,
                    Drupal.t(
                      'No streets match "@query". Check the spelling, or type part of the name.',
                      { '@query': query },
                    ),
                  );
                } else if (matches.length === 1) {
                  showStreet(results, matches[0], streets);
                } else {
                  showChoices(results, matches, streets);
                }
              })
              .catch(() => {
                // Let the next search try again.
                data = null;
                showMessage(
                  results,
                  Drupal.t(
                    'Sorry, the lookup is not working at the moment. Please try again later.',
                  ),
                );
              });
          });

          form.hidden = false;
          if (noJs) {
            noJs.hidden = true;
          }
        },
      );
    },
  };
})(Drupal, once, window.councilBinCollections);
