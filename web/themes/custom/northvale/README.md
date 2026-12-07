# Northvale theme

The public theme for Northvale Council, generated from Drupal's Starterkit
and then made our own. Plain CSS, no build step.

- `css/tokens.css`: every colour, size and space, as custom properties. The
  brand is the first block: another council can override just that.
- `css/base.css`, `css/layout.css`, `css/components/`: the theme's styles,
  in cascade layers (`tokens`, `base`, `layout`, `components`).
- `components/`: single-directory components (button, card, hero, link
  list, notification, media and text). The Layout Builder block, paragraph
  and teaser templates pass them plain values, prepared in
  `src/Hook/NorthvaleHooks.php`.
- `templates/includes/content-page.html.twig`: the reading column and
  related links that every content type's page extends.
- `css/drupal/`: Starterkit's functional styles (dropbuttons, table drag,
  dialogs), kept in the lowest layer, `drupal`, so the theme's styles win
  without fighting specificity.

Patterns follow the GOV.UK Design System (focus, links, forms, buttons,
breadcrumbs), which is tested with users of assistive technology. The brand
is Northvale's own: GOV.UK's typeface and crown are only for GOV.UK.

Heading levels depend on where something is shown: a teaser is an `h2` on a
listing page and an `h3` in a home page block. The level is passed in the
render array and added to its cache keys, so both versions are cached.
