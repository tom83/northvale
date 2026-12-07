# Northvale theme

The public theme for Northvale Council, generated from Drupal's Starterkit
and then made our own. Plain CSS, no build step.

- `css/tokens.css`: every colour, size and space, as custom properties. The
  brand is the first block: another council can override just that.
- `css/base.css`, `css/layout.css`, `css/components/`: the theme's styles,
  in cascade layers (`tokens`, `base`, `layout`, `components`).
- `css/drupal/`: Starterkit's functional styles (dropbuttons, table drag,
  dialogs), kept in the lowest layer, `drupal`, so the theme's styles win
  without fighting specificity.

Patterns follow the GOV.UK Design System (focus, links, forms, buttons,
breadcrumbs), which is tested with users of assistive technology. The brand
is Northvale's own: GOV.UK's typeface and crown are only for GOV.UK.
