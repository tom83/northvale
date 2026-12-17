/**
 * @file
 * The static site's form endpoint: POST /api/forms/{form id}.
 *
 * A Cloudflare Pages Function. Webforms published on the static site post
 * here (see council_forms). It checks the answers against the form's
 * fields.json, then either redirects to the confirmation page or shows the
 * form again with the errors. Northvale is a demo: answers are not stored,
 * sent or logged.
 */
import { MAX_BYTES, showErrors, validate } from '../../../edge/forms.mjs';

/**
 * Fetches one of the site's own files.
 */
function asset(env, request, path) {
  return env.ASSETS.fetch(new URL(path, request.url));
}

export async function onRequestPost({ request, params, env }) {
  const id = String(params.form);
  if (!/^[a-z0-9_]+$/.test(id)) {
    return new Response('Not found', { status: 404 });
  }
  // Without a 404.html, Pages answers a missing file with the home page, so
  // check that this really is a field list.
  const fieldsResponse = await asset(env, request, `/forms/${id}/fields.json`);
  let form = null;
  if (fieldsResponse.ok && (fieldsResponse.headers.get('Content-Type') ?? '').includes('json')) {
    form = await fieldsResponse.json().catch(() => null);
  }
  if (!form || form.id !== id || !Array.isArray(form.fields)) {
    return new Response('Not found', { status: 404 });
  }

  if (Number(request.headers.get('Content-Length') ?? 0) > MAX_BYTES) {
    return new Response('Too much was sent.', { status: 413 });
  }
  let data;
  try {
    data = await request.formData();
  }
  catch {
    return new Response('The form could not be read.', { status: 400 });
  }

  const { values, errors } = validate(form, data);
  if (errors.length === 0) {
    // 303: the browser fetches the confirmation page with GET, so reloading
    // it doesn't send the form again.
    return Response.redirect(new URL(form.confirmation, request.url).toString(), 303);
  }
  const page = await asset(env, request, form.page);
  if (!page.ok) {
    return new Response('The form page is missing.', { status: 500 });
  }
  // eslint-disable-next-line no-undef
  return showErrors(page, form, values, errors, HTMLRewriter);
}

export function onRequest() {
  return new Response('Send the form with POST.', {
    status: 405,
    headers: { Allow: 'POST' },
  });
}
