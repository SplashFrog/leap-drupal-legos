# Building a LEAP Lego (3.x pattern)

This guide captures the proven pattern from `leap_lego_accordions`, verified in both Drupal Canvas and Layout Builder on Drupal 11.5. Every remaining 3.x module follows this structure.

## Directory layout

```
modules/leap_lego_<name>/
  leap_lego_<name>.info.yml          # ^11.3 || ^12, version 3.0.0, zero contrib/LB/Canvas deps
  leap_lego_<name>.install           # hook_update_N() that enables <name>_lb if 2.x block type exists
  components/
    <parent>/
      <parent>.component.yml         # Canvas-ready metadata (titles, examples, no empty enums)
      <parent>.twig                  # Structure + canvas_is_preview handling
      <parent>.css                   # Structure only: no colors, no fonts
      <parent>.js                    # Drupal.behaviors + once(), no jQuery
    <item>/
      <item>.component.yml
      <item>.twig
      <item>.css
  tests/src/Kernel/
    <Name>ComponentTest.php          # Installs with ONLY ['system', 'leap_lego_<name>']
    <Name>UpdateHookTest.php         # Tests upgrade hook with and without the 2.x block type
  modules/leap_lego_<name>_lb/
    leap_lego_<name>_lb.info.yml     # Depends on base module + block_content + paragraphs/etc.
    leap_lego_<name>_lb.install      # hook_install() recipe message, new sites only
    src/Hook/
      LeapLego<Name>LbHooks.php      # #[Hook] class (help, theme, preprocess_block)
    templates/
      block--lego-<name>.html.twig   # Prints block label, field_title, body around the SDC
    recipes/leap_lego_<name>/        # Exact 2.x block type, paragraph type, and field names
    tests/src/Kernel/
      <Name>ContentTest.php          # Text format filtering, access + cache tags, HTML parity
```

## Component design rules

1. **Decoupled from builders.** Components never read entities, fields, or block variables. Repeating groups use a parent component with a slot (`items`, `slides`) and a child item component dropped inside.
2. **Optional rich-text `body` prop alongside the `content` slot.**
   - *Differs from the initial plan:* the initial pattern gave item components only a `content` slot, assuming Canvas editors would drop a separate `text` component inside. In practice, Drupal Canvas ships no built-in text component, so a standalone Canvas site has nowhere to type plain/rich text into a row, and wrapping a separate `text` component adds extra markup that diverges from Layout Builder.
   - Add an optional `body` prop with `type: string`, `contentMediaType: text/html`, and `x-formatting-context: block` alongside the `content` slot. These are plain JSON Schema keywords (no dependency on `canvas`), give Canvas a native CKEditor 5 field on the item (automatically upgraded by site-level `hook_canvas_storable_prop_shape_alter`), leave the `content` slot free for nested components, and let Layout Builder pass `#type => 'processed_text'` into the same `body` prop for identical HTML.
3. **Canvas metadata requirements.** Every prop and slot has a `title`. Every required prop has valid `examples`. Never ship empty `enum` lists. Media props never use `canvas.module` `$ref` outside `leap_lego_media` — use a slot instead.
4. **Leave other people's keys and clicks alone.** Key handlers act only on the component's own controls, never on a video player inside it. Links that JavaScript takes over still open a new tab with Ctrl, Cmd or Shift.
5. **Native HTML first, progressive JS.** Use native elements (`<details>`/`<summary>`, scroll-snap, `<dialog>`) so every component still works with JavaScript disabled. JavaScript uses `Drupal.behaviors` with `once()` and a module-scoped counter so multiple instances on one page never clash.
6. **Structure-only module CSS.** Module `.css` sets layout and mechanics only — zero colors and zero font families/sizes. Themes style components via `libraries-extend` on `core/components.leap_lego_<name>--<component>` without copying templates. Confirmed: `libraries-extend` loads both on live pages and inside the Canvas editor preview iframe.
   - *Theme Sass note:* Sass skips `_`-prefixed partials during `src/scss:dist` directory builds, so pair `src/scss/legos/_<name>.scss` with a one-line `src/scss/legos/<name>.scss` entrypoint (`@use '_<name>.scss';`) that compiles to `dist/legos/<name>.css`.

## Canvas preview (`canvas_is_preview`)

Confirmed in `Drupal\canvas\Plugin\Canvas\ComponentSource\SingleDirectoryComponent::renderComponent()` and the live Canvas editor: Canvas passes `canvas_is_preview` (`bool`) directly into SDC Twig templates. Do **not** declare it in `.component.yml`; core's `ComponentValidator` validates only declared properties.

Two rules in Twig when using `canvas_is_preview`:

1. **Do not capture-and-print slots during preview.** In live mode, capture `{{ block('items') }}` to omit empty wrappers. In preview mode (`canvas_is_preview|default(false)`), render `{% block items %}{% endblock %}` directly and always output the wrapper so empty slots stay droppable without `CanvasPropVisitor` injecting bogus `canvas-prop-start` comments around a local Twig variable:
   ```twig
   {% set is_preview = canvas_is_preview|default(false) %}
   {% if is_preview %}
     <div{{ attributes.addClass('leap-accordion') }}>
       {% block items %}{% endblock %}
     </div>
   {% else %}
     {% set rendered_items %}{{ block('items') }}{% endset %}
     {% if rendered_items|trim is not empty %}
       ...
     {% endif %}
   {% endif %}
   ```
2. **Keep hidden content open and editable in preview.** Open every row/panel when `canvas_is_preview|default(false)` is true, and suppress mutually-exclusive grouping attributes (`data-leap-accordion-single`) during preview so the browser does not collapse sibling rows.

## Layout Builder bridge (`_lb` submodule)

- **Hook classes, not `.module` files.** Put `help`, `theme`, and `preprocess_block` in `src/Hook/LeapLego<Name>LbHooks.php` using `#[Hook(...)]`. Drupal 11.3+ discovers and autowires `src/Hook/` classes automatically.
- **Never pass `[]` into `#slots`.** Drupal core's `ComponentElement` checks `Element::isRenderArray()`, which returns `FALSE` for an empty array `[]` and throws `InvalidComponentDataException`. Omit empty slots (`'#slots' => $items !== [] ? ['items' => $items] : []`).
- **Preserve 2.x names, access checks, and filtering.** Keep block type, paragraph type, and field machine names unchanged. Check `$paragraph->access('view', NULL, TRUE)` for every referenced entity, skip denied items, merge `$block`, `$access`, and `$paragraph` into `CacheableMetadata` applied to both the component render array and `$variables`, and render rich text through `#type => 'processed_text'`.
- **Keep 2.x behavior, not just 2.x data.** Read the 2.x template before mapping. Example: 2.x accordions kept one row open at a time, so `_lb` passes `single: TRUE`. Drop a 2.x behavior only when it was a bug, and say so in the README.
- **Heading levels follow the block.** Item headings are `h3` when the block prints a label or title, and `h2` when it has neither, so the page never skips a level.
- **The recipe message is for new sites only.** `hook_install()` returns early when the block type already exists.
- **Create the block's `body` field with a recipe action**, never a file in `config/`. The action uses the type of the body field the site already has. New Drupal 11.5 sites have `text_long`, older sites have `text_with_summary`, and a file that names one fails on the other.
- **Say what each module is for in Extend.** Base: "The accordion itself. Works in Canvas on its own. For Layout Builder, also turn on ...". `_lb`: "Adds the ... block type for Layout Builder. Needs .... Does not need Canvas."
- **Never crash before `updb` has run.** After a deploy, new code runs against the old module list for a moment. If a hook prints a component from a module that 2.x sites don't have on yet, check `moduleExists()` first and return early. The carousels do this.
- **Escape titles with `#plain_text`.** `html_tag`'s `#value` filters HTML instead of escaping it, so a title like "Phones <$200" loses text.
- **Title and intro stay in the `_lb` template.** Print the block's `label`, `field_title`, and `body` around `{{ <component> }}` in `block--lego-<name>.html.twig`.
- **Upgrade hook in the base module.** In `leap_lego_<name>.install`, `hook_update_N()` checks `entityTypeManager()->hasDefinition('block_content_type')`, loads the 2.x bundle, and installs `leap_lego_<name>_lb` only when that bundle exists and `_lb` is not yet enabled.

## Verification checklist

Every lego must pass all of these before its task is complete:

- [ ] Standalone Kernel test passes with only `['system', 'leap_lego_<name>']` (no Paragraphs, LB, or Canvas).
- [ ] Update hook Kernel test passes both with and without the 2.x block type.
- [ ] `_lb` Kernel tests pass: text format filtering, missing format fallback, empty body, unpublished access + cache tags, title XSS escaping, and rendered HTML parity with direct `#type: component`.
- [ ] PHPCS (`Drupal,DrupalPractice`) and PHPStan clean.
- [ ] Browser tests pass: keyboard interaction, multi-instance isolation, `#link` into closed content, no-JS fallback, 60-letter word at 320px, empty slot renders no wrapper, and axe WCAG 2.2 AA in light and dark modes.
- [ ] Upgrade proof on local site: uninstall `_lb`, set the base module's schema to 8000, confirm the page still loads (not a 500), run `drush updb`, and confirm the existing block still shows its content.
- [ ] Live proof on local site: same content built in Canvas and in Layout Builder, both published and viewed logged out, Canvas preview verified in the visual editor, and component HTML compared.
