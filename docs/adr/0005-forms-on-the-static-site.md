# ADR 0005: Forms on the static site

- Status: Accepted
- Date: 2026-12-17

## Context

The public site is static HTML (ADR 0001), so Webform can't receive what
people send: there is no Drupal behind it. ADR 0001 said forms would post to
an external endpoint. A council site needs forms ("Report a pothole"), and
they must meet the same accessibility bar as the rest of the site, including
the GOV.UK pattern for errors, without JavaScript.

Northvale is a fictional council on a public demo site. Real people may type
real details into its forms, so it should keep none of them.

The options were a hosted form service (Formspree, Basin and the like), our
own endpoint that stores entries (in Cloudflare D1), or our own endpoint that
keeps nothing.

## Decision

- Editors build forms in **Webform**, as usual. A form is published on the
  static site only when its "Publish on the static site" setting is on
  (`council_forms`). Webform's sample forms aren't.
- A published form is exported with the site and **posts to our own Cloudflare
  Pages Function**, `functions/api/forms/[form].js`, at `/api/forms/{id}`. It
  needs no outside account and sends no one's answers to another company.
- Drupal publishes each form's fields, with its required fields, options,
  lengths and error messages, at `/forms/{id}/fields.json`. Tome exports it
  with the form's page and confirmation page (`council_tome`). The endpoint
  checks the answers against it, so the form in Webform is the only place the
  rules are written.
- If the answers are complete, the endpoint redirects (303) to the confirmation
  page. If not, it returns the form page (422), rewritten with Cloudflare's
  HTMLRewriter: "Error: " before the page title, an error summary linking to
  each field, each error above its field and linked with `aria-describedby`,
  and the answers filled back in. This works without JavaScript.
- **The endpoint keeps nothing**: no storage, no email, no logging of answers.
  The form and its confirmation page say so.
- The checks are plain JavaScript in `edge/forms.mjs`, tested with
  `node --test`. The whole flow is tested in a browser against the real
  endpoint, run by `wrangler pages dev`, and checked with axe.

## Consequences

- The endpoint checks only these Webform element types: textfield, textarea,
  email, tel, radios and select. Others (files, checkboxes, composite
  elements) are submitted but not checked. A real council form would need
  more of them, and somewhere for the answers to go.
- Forms need Cloudflare Pages, or another host that runs the same Functions.
  On the DDEV Drupal site, a published form posts to `/api/forms/...`, which
  Drupal doesn't have.
- Webform's own handlers (emails, saved submissions) don't run for forms on
  the static site.
- A real backend could be added to the endpoint later, such as sending the
  answers to a case management system. The rest stays the same.
