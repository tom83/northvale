/**
 * @file
 * Checks form answers for the static site's form endpoint, and shows the
 * form again with its errors when they're wrong.
 *
 * Each form's fields come from Drupal (council_forms), exported with the site
 * to /forms/{id}/fields.json. The endpoint keeps nothing: it checks the
 * answers, then sends people to the confirmation page or back to the form.
 *
 * validate() is plain JavaScript, tested with node --test. showErrors() uses
 * Cloudflare's HTMLRewriter, which the endpoint passes in.
 */

/** The most a submission may be, in bytes. */
export const MAX_BYTES = 20_000;

const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

/**
 * Escapes text for HTML.
 */
export function escapeHtml(text) {
  return String(text)
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#39;');
}

/**
 * Describes a field for an error message: its label without "(optional)",
 * starting in lower case.
 */
function describe(field) {
  const label = field.label.replace(/\s*\(optional\)\s*$/i, '');
  return label.charAt(0).toLowerCase() + label.slice(1);
}

/**
 * Checks answers against a form's fields.
 *
 * @param {object} form
 *   The form, as in fields.json.
 * @param {{get(name: string): unknown}} data
 *   The submitted answers, such as a FormData.
 *
 * @returns {{values: Record<string, string>, errors: Array<{field: object, message: string}>}}
 *   The answers to the form's own fields, trimmed, and an error for each
 *   field that is wrong, in the form's order.
 */
export function validate(form, data) {
  const values = {};
  const errors = [];
  for (const field of form.fields) {
    const raw = data.get(field.name);
    // Files and repeated names aren't answers these fields take.
    const value = typeof raw === 'string' ? raw.trim() : '';
    values[field.name] = value;
    let message = null;
    if (value === '') {
      if (field.required) {
        message = field.requiredError || `Enter ${describe(field)}`;
      }
    }
    else if (field.options && !field.options.includes(value)) {
      message = field.requiredError || `Select ${describe(field)}`;
    }
    else if (field.maxlength && [...value].length > field.maxlength) {
      message = `${field.label.replace(/\s*\(optional\)\s*$/i, '')} must be ${field.maxlength} characters or fewer`;
    }
    else if (field.type === 'email' && !EMAIL.test(value)) {
      message = 'Enter an email address in the correct format, like name@example.com';
    }
    if (message) {
      errors.push({ field, message });
    }
  }
  return { values, errors };
}

/**
 * Returns the error summary: a list of the errors, each linking to its field.
 */
export function errorSummary(errors) {
  const items = errors
    .map(({ field, message }) => `<li><a href="#${escapeHtml(field.id)}">${escapeHtml(message)}</a></li>`)
    .join('');
  return '<div class="error-summary" aria-labelledby="error-summary-title" role="alert" tabindex="-1">'
    + '<h2 class="error-summary__title" id="error-summary-title">There is a problem</h2>'
    + `<ul class="error-summary__list">${items}</ul>`
    + '</div>';
}

/**
 * Returns the id of a field's error message.
 */
export function errorId(field) {
  return `${field.id}--error`;
}

/**
 * Shows the form page again with the errors and the answers given.
 *
 * Following the GOV.UK pattern: "Error: " before the page title, an error
 * summary above the form, and each error above its field, which is linked to
 * it with aria-describedby.
 *
 * @param {Response} page
 *   The form's page.
 * @param {object} form
 *   The form, as in fields.json.
 * @param {Record<string, string>} values
 *   The answers given.
 * @param {Array<{field: object, message: string}>} errors
 *   The errors.
 * @param {typeof HTMLRewriter} Rewriter
 *   Cloudflare's HTMLRewriter.
 *
 * @returns {Response}
 *   The page, with status 422.
 */
export function showErrors(page, form, values, errors, Rewriter) {
  const byName = new Map(errors.map((error) => [error.field.name, error]));
  let rewriter = new Rewriter()
    .on('title', {
      element(element) {
        element.prepend('Error: ');
      },
    })
    .on(`form[data-council-form="${form.id}"]`, {
      element(element) {
        element.before(errorSummary(errors), { html: true });
      },
    });

  for (const field of form.fields) {
    const error = byName.get(field.name);
    const value = values[field.name] ?? '';
    const name = `[name="${field.name}"]`;
    if (field.type === 'radios') {
      if (field.options.includes(value)) {
        rewriter = rewriter.on(`input${name}[value="${value}"]`, {
          element(element) {
            element.setAttribute('checked', 'checked');
          },
        });
      }
    }
    else if (field.type === 'select') {
      if (field.options.includes(value)) {
        rewriter = rewriter.on(`select${name} option[value="${value}"]`, {
          element(element) {
            element.setAttribute('selected', 'selected');
          },
        });
      }
    }
    else if (field.type === 'textarea') {
      rewriter = rewriter.on(`textarea${name}`, {
        element(element) {
          element.setInnerContent(value);
        },
      });
    }
    else {
      rewriter = rewriter.on(`input${name}`, {
        element(element) {
          element.setAttribute('value', value);
        },
      });
    }

    if (!error) {
      continue;
    }
    const id = errorId(field);
    const message = `<p class="form-item--error-message" id="${escapeHtml(id)}"><span class="visually-hidden">Error:</span> ${escapeHtml(error.message)}</p>`;
    // A group of radios is described from its fieldset; other fields from
    // the field itself.
    const described = field.type === 'radios' ? `[data-council-field="${field.name}"]` : `#${field.errorBefore}`;
    rewriter = rewriter
      .on(`[data-council-field="${field.name}"]`, {
        element(element) {
          element.setAttribute('class', `${element.getAttribute('class') ?? ''} form-item--error`.trim());
        },
      })
      .on(described, {
        element(element) {
          const ids = element.getAttribute('aria-describedby');
          element.setAttribute('aria-describedby', ids ? `${id} ${ids}` : id);
          if (field.type !== 'radios') {
            element.setAttribute('aria-invalid', 'true');
            element.setAttribute('class', `${element.getAttribute('class') ?? ''} error`.trim());
          }
        },
      })
      .on(`#${field.errorBefore}`, {
        element(element) {
          element.before(message, { html: true });
        },
      });
  }

  const response = rewriter.transform(page);
  return new Response(response.body, {
    status: 422,
    headers: {
      'Content-Type': 'text/html; charset=utf-8',
      'Cache-Control': 'no-store',
    },
  });
}
