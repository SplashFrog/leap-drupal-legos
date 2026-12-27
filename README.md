# Splash Frog - LEAP Legos

Page-building components for Drupal Canvas and Layout Builder. Turn on only
the ones you need.

- **One component, both builders.** Canvas and Layout Builder print the same
  accessible markup.
- **Works in Canvas alone.** Layout Builder support is a separate module, so a
  Canvas site doesn't need Paragraphs.
- **Structure only.** The modules ship layout and behavior. Colors and fonts
  come from your theme.
- **You own the config.** Block types and fields come from Drupal recipes that
  you apply once.

---

## 🧩 The Legos

| Lego | For Canvas, turn on | For Layout Builder, turn on |
|---|---|---|
| Accordions | `leap_lego_accordions` | `leap_lego_accordions_lb` |
| Tabs | `leap_lego_tabs` | `leap_lego_tabs_lb` |
| Cards | `leap_lego_cards` | `leap_lego_cards_lb` |
| Simple navigation | `leap_lego_simple_nav` | `leap_lego_simple_nav_lb` |
| Sibling navigation | `leap_lego_sibling_nav` | `leap_lego_sibling_nav_lb` |
| Image carousel | `leap_lego_carousel` | `leap_lego_image_carousel` |
| Video carousel | `leap_lego_carousel` | `leap_lego_video_carousel` |
| Image, image viewer, video | `leap_lego_media` | Canvas only |

Turning on a Layout Builder module turns on what it needs. Sibling navigation
lists the pages that share a parent page, or a page's children. It leaves out
the list when the parent is unpublished or archived.

---

## 🛠️ Requirements

- **Drupal:** ^11.3 || ^12
- **PHP:** >=8.3

Composer installs only this package. Add the others your Legos need:

| Package | Needed by |
|---|---|
| `drupal/canvas:^1.0` | `leap_lego_media` |
| `drupal/paragraphs:^1.17` | Layout Builder: accordions, tabs, image carousel |
| `drupal/linkit:^7.0` | Layout Builder: cards, simple navigation, image carousel |
| `drupal/link_attributes:^2.1` | Layout Builder: cards, image carousel |
| `drupal/tagify:^2.0` | Layout Builder: sibling navigation form |
| `drupal/viewfield:^3.0@beta` | Layout Builder: sibling navigation |
| `splashfrog/leap_smartpaths:^2.0` | Sibling navigation, in both builders |
| `splashfrog/leap-starter` | Layout Builder: the `leap_media` recipe for cards and both carousels |
| `drupal/glightbox`, `drupal/glightbox_media_video` | The optional video lightbox recipe |

---

## 🚀 Setup for Canvas

```bash
composer require splashfrog/leap-legos:^3.0
drush en leap_lego_accordions
```

The component is now in the Canvas library. There is no recipe to apply.

Accordions, tabs and carousels are a group with items inside. Drop the group on
the page first, then drop its rows, tabs or slides into it.

## 🧱 Setup for Layout Builder

```bash
composer require splashfrog/leap-legos:^3.0 drupal/paragraphs:^1.17
drush en leap_lego_accordions_lb
```

Then apply the recipe that adds the block type and its fields. The message
shown when you turn on the module has the exact command:

```bash
drush recipe <path shown in the message>
```

- Cards and both carousels need the `leap_media` recipe from
  `splashfrog/leap-starter` first.
- Sibling navigation needs the `leap_smartpaths` recipe first.
- The block's introduction field uses the same type as the body field your
  site's blocks already have.

---

## ⬆️ Upgrading from 2.x

Your blocks, fields and content stay as they are. Do this on a local copy
first.

**1. Update the code.** Name the packages 2.x used to bring in. If you leave
them out, Composer removes modules your site still has turned on.

```bash
composer require splashfrog/leap-legos:^3.0 \
  drupal/paragraphs:^1.17 drupal/linkit:^7.0 drupal/link_attributes:^2.1 \
  drupal/tagify:^2.0 drupal/viewfield:^3.0@beta \
  splashfrog/leap_smartpaths:^2.0 --with-all-dependencies
```

**2. Run the updates.** This turns on the Layout Builder module for each block
type your site has.

```bash
drush updb
```

**3. Export and commit your config.** If you skip this, the next config import
turns the new Layout Builder modules off again.

```bash
drush cex
```

**4. Deploy.** Run `drush updb` right after the new code arrives, and before
`drush cim`. Until then pages still load, but some blocks look unstyled.

### What changes for visitors

- Tabs, accordions and carousels no longer need Bootstrap's JavaScript.
- Video carousels no longer play on their own.
- Carousel buttons appear only when JavaScript is available. Without it, the
  slides scroll.
- With "link the whole card" on, the link covers the card and its image.

### If your theme uses the old components

Check your theme for templates that include these components, and for
`replaces:` lines that name them.

| 2.x component | In 3.x |
|---|---|
| `leap_lego_accordions:accordion` | Same name, new props. Rows are now `accordion-item` components in the `items` slot |
| `leap_lego_tabs:tabs` | Same name, new props. Tabs are now `tab-item` components in the `items` slot |
| `leap_lego_cards:card` | Same name, new props. The image goes in the `media` slot |
| `leap_lego_image_carousel:image-carousel` | `leap_lego_carousel:carousel`, with `carousel-slide` in the `slides` slot |
| `leap_lego_video_carousel:video-carousel` | `leap_lego_carousel:carousel`, with `carousel-slide` in the `slides` slot |
| `leap_lego_simple_nav:simple-nav` | `leap_lego_simple_nav:nav-list`, with `nav-link` in the `items` slot |
| `leap_lego_sibling_nav:sibling-nav` | `leap_lego_simple_nav:nav-list` |

The block title and introduction are no longer part of the component. The
block's own template prints them, for example
`block--lego-accordions.html.twig`.

A theme that replaces an old component needs its copy updated to the new props
and slots. Do that before you upgrade the live site.

---

## 🎨 Customizing in your theme

Every component can be restyled or replaced from your theme. Start with the
smallest change that does the job. All of these apply in Canvas and in Layout
Builder.

**1. Add your own CSS or JavaScript.** The module's files stay; yours load too.

```yaml
# my_theme.info.yml
libraries-extend:
  core/components.leap_lego_accordions--accordion:
    - my_theme/accordion
```

**2. Swap the module's CSS and JavaScript for your own.** The Twig stays.

```yaml
# my_theme.info.yml
libraries-override:
  core/components.leap_lego_accordions--accordion: my_theme/accordion
  core/components.leap_lego_accordions--accordion-item: false
```

`false` loads nothing for that component, including anything added to it with
`libraries-extend`. Name your own library instead if you still need styles.

**3. Replace the whole component.** Use your own Twig, CSS and JavaScript, for
example to build a Material Design accordion.

```yaml
# my_theme/components/my-accordion/my-accordion.component.yml
name: My Accordion
replaces: 'leap_lego_accordions:accordion'
noUi: true
# Then copy the props and slots from the original component.
```

- Keep the same props and slots. The builders send the same data either way.
- Set `noUi: true` from the start. Without it, Canvas lists your version next
  to the original. Editors should keep picking the original; Drupal swaps in
  yours.
- Accordion, tabs and carousel are each two components, the group and its item.
  Replace the item as well if you want to change the rows, tabs or slides.
- To change only the accordion's slide, set `transition` on
  `.leap-accordion__item::details-content` in your CSS. The slide is off for
  visitors who ask for reduced motion.

---

## 👨‍💻 Building or changing a Lego

`docs/building-a-lego.md` in the repository has the file layout, the rules
every Lego follows, and the checklist a new one must pass.

---

## 🛡️ License
This module is part of the Splash Frog Ecosystem, the Drupal Ecosystem, and is
provided under the GPL-2.0-or-later License.
