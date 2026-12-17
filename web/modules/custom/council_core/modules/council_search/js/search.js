/**
 * @file
 * The search page.
 *
 * Searches the Pagefind index for the query in the address (?q=), and again
 * each time the form is sent, without reloading the page. Results come ten
 * at a time. The number of results goes into a live region, so screen
 * readers announce it while focus stays in the search box.
 */
((Drupal, once) => {
  const PAGE_SIZE = 10;

  /**
   * Creates an element with text and a class.
   */
  function element(tag, text, className) {
    const el = document.createElement(tag);
    if (text !== undefined) {
      el.textContent = text;
    }
    if (className) {
      el.className = className;
    }
    return el;
  }

  /**
   * Builds an excerpt paragraph from Pagefind's excerpt HTML.
   *
   * Pagefind marks the matching words with <mark>. Only those elements are
   * kept: everything else becomes text, so the excerpt cannot add markup.
   */
  function excerpt(html) {
    const template = document.createElement('template');
    template.innerHTML = html;
    const paragraph = element('p', undefined, 'search-result__excerpt');
    template.content.childNodes.forEach((node) => {
      paragraph.append(
        node.nodeName === 'MARK'
          ? element('mark', node.textContent)
          : node.textContent,
      );
    });
    return paragraph;
  }

  /**
   * Builds one result: the page title as a link, its type and an excerpt.
   */
  function resultItem(data) {
    const item = element('li', undefined, 'search-result');
    const heading = element('h3', undefined, 'search-result__title');
    const link = element('a', data.meta.title || data.url);
    link.href = data.url;
    heading.append(link);
    item.append(heading);
    if (data.meta.type) {
      item.append(element('p', data.meta.type, 'search-result__type'));
    }
    item.append(excerpt(data.excerpt));
    return item;
  }

  Drupal.behaviors.councilSearch = {
    attach(context) {
      once('council-search', '[data-council-search]', context).forEach(
        (wrapper) => {
          const form = wrapper.querySelector('[data-search-form]');
          const status = wrapper.querySelector('[data-search-status]');
          const list = wrapper.querySelector('[data-search-results]');
          const more = wrapper.querySelector('[data-search-more]');
          const noJs = wrapper.querySelector('[data-search-no-js]');
          if (!form || !status || !list || !more) {
            return;
          }
          const input = form.elements.q;
          const pageTitle = document.title;
          let pagefind = null;
          let results = [];
          // Counts searches, so an older one that finishes late is ignored.
          let latest = 0;

          const load = () => {
            pagefind =
              pagefind ||
              import(wrapper.dataset.pagefindUrl).then(async (module) => {
                await module.options({ excerptLength: 30 });
                await module.init();
                return module;
              });
            return pagefind;
          };

          const showStatus = (text) => {
            status.replaceChildren(
              element('h2', text, 'site-search__status-heading'),
            );
          };

          /**
           * Shows the next page of results. Returns the first new link.
           */
          const showMore = async (search) => {
            const start = list.children.length;
            const page = await Promise.all(
              results
                .slice(start, start + PAGE_SIZE)
                .map((result) => result.data()),
            );
            if (search !== latest) {
              return null;
            }
            const items = page.map(resultItem);
            list.append(...items);
            more.hidden = list.children.length >= results.length;
            return items[0]?.querySelector('a') ?? null;
          };

          const run = async (query) => {
            latest += 1;
            const search = latest;
            const trimmed = query.trim();
            list.replaceChildren();
            more.hidden = true;
            results = [];
            if (trimmed === '') {
              status.replaceChildren();
              document.title = pageTitle;
              return;
            }
            document.title = `${Drupal.t('Search results for "@query"', { '@query': trimmed })} | ${pageTitle}`;
            try {
              const module = await load();
              const found = await module.search(trimmed);
              if (search !== latest) {
                return;
              }
              results = found.results;
              if (results.length === 0) {
                showStatus(
                  Drupal.t(
                    'No results for "@query". Check the spelling, or try different words.',
                    { '@query': trimmed },
                  ),
                );
                return;
              }
              showStatus(
                Drupal.formatPlural(
                  results.length,
                  '1 result for "@query"',
                  '@count results for "@query"',
                  { '@query': trimmed },
                ),
              );
              await showMore(search);
            } catch {
              // Let the next search try loading the index again.
              pagefind = null;
              showStatus(
                Drupal.t(
                  'Sorry, search is not working at the moment. Please try again later.',
                ),
              );
              if (wrapper.dataset.aToZUrl) {
                const link = element('a', Drupal.t('A to Z'));
                link.href = wrapper.dataset.aToZUrl;
                const help = element('p', Drupal.t('You can also find services, guides and places in the '));
                help.append(link, '.');
                status.append(help);
              }
            }
          };

          const queryFromAddress = () =>
            new URLSearchParams(window.location.search).get('q') ?? '';

          form.addEventListener('submit', (event) => {
            event.preventDefault();
            const query = input.value;
            const url = new URL(window.location.href);
            url.searchParams.set('q', query);
            window.history.pushState({}, '', url);
            run(query);
          });

          more.addEventListener('click', async () => {
            const link = await showMore(latest);
            link?.focus();
          });

          // Back and forward go through earlier searches.
          window.addEventListener('popstate', () => {
            input.value = queryFromAddress();
            run(input.value);
          });

          if (noJs) {
            noJs.hidden = true;
          }
          input.value = queryFromAddress();
          run(input.value);
        },
      );
    },
  };
})(Drupal, once);
