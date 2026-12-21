# The theme kit

Every converted Divi site needs the same theme parts: Divi's layout and text defaults on the blocks that the converter writes, the style variations that the converter names, and a few hooks. The Divi Migration plugin ships them in its `kit/` folder. Copy the kit into the block theme at workflow step 3, then add the site's own design (palette, fonts, content width, components) on top.

The copy belongs to the theme. The plugin is removed after the migration, so the theme never loads anything from it.

## Copy the kit

```bash
wp divi-migration theme-kit <theme-dir> --namespace='<Theme\Namespace>' --dry-run
wp divi-migration theme-kit <theme-dir> --namespace='<Theme\Namespace>'
```

- `--namespace` is required. The PHP classes go in `<Theme\Namespace>\DiviCompat`, so they do not clash with the theme's own classes, and a PSR-4 autoload of `<Theme\Namespace>\` from `includes/` finds them in `includes/DiviCompat/`.
- `--text-domain` defaults to the `Text Domain` header of `style.css`, then to the folder name. `--prefix` (hook names) defaults to the text domain with underscores.
- `--php-dir` (default `includes/DiviCompat`) and `--css-dir` (default `assets/css/divi-compat`) are folders inside the theme. The partials always go to `styles/`, where WordPress reads them.
- The command stops, and writes nothing, when a file exists with other contents. `--force` overwrites. A file with the same contents is `unchanged`, so running it again is safe.
- It does not touch `functions.php` or `theme.json`. It prints the lines to add and the path of the `theme.json` fragment to merge.

In the kit, the PHP files use the namespace `DiviCompat`, the text domain `divi-compat` and the hook prefix `divi_compat`. The copy replaces the three. CSS and JSON files are copied as they are.

## Load it

1. `functions.php`: `require_once __DIR__ . '/includes/DiviCompat/Kit.php';` then `\<Theme\Namespace>\DiviCompat\Kit::register();`. `Kit.php` requires its sibling files, so the theme needs no autoloader for them. To keep the theme's own version of a module, pass the list without it: `Kit::register( [ Menus::class, Excerpts::class ] )`.
2. Stylesheet: import `<css-dir>/index.css` at the top of the theme's stylesheet source, before the theme's block and component styles, so the build inlines it and the theme's rules win. The theme's editor style then holds it too. Without a build, enqueue `index.css` as is; the browser loads its `@import` files.
3. `theme.json`: merge `kit/theme.json` from the plugin (see below), then set `settings.custom.diviCompat` to the Divi site's values.

The theme registers its other menu locations, its own block styles, and the site's design. Never put site values in the kit files themselves: set them in `theme.json`, or override them in the theme's own CSS.

## Site values

The stylesheets and the partials read these `settings.custom.diviCompat` values (`--wp--custom--divi-compat--<name>`). Each `var()` also has Divi's default as its fallback, so the kit works before the merge.

| Key | Divi default | Where it comes from |
|---|---|---|
| `sectionPadding` | `min(4vw, 54px)` | `section_padding` (4%), capped at `1.25 × content_width × 4 / 100` px (layout-model.md, "Spacing") |
| `sectionPaddingTablet`, `sectionPaddingPhone` | `50px` | `style.dev.css`, `max-width: 980px` block; `tablet_section_height`, `phone_section_height` |
| `rowPadding` | `min(2vw, 27px)` | `row_padding` (2%), same cap rule |
| `rowPaddingTablet`, `rowPaddingPhone` | `30px` | `style.dev.css`, `max-width: 980px` block; `tablet_row_height`, `phone_row_height` |
| `moduleGap` | `min(2.2vw, 29.7px)` | 2.75% of the row width in a full-width column, gutter 3; the row is `min(80%, 1080px)` wide |
| `gutter` | `5.5%` | `gutter_width` 3 |
| `bodyFontSizeTablet`, `bodyFontSizePhone` | `14px` | `tablet_body_font_size`, `phone_body_font_size` |

Recompute `sectionPadding`, `rowPadding` and `moduleGap` when `content_width` is not 1080: `moduleGap` is `min(<0.8 × 2.75>vw, <content_width × 0.0275>px)`. Divi prints a tablet or phone body size only when it differs from 14 and from the size of the next wider viewport. When the Divi site prints none, set both to the desktop body size; a value of 14px on a site with another desktop size shrinks the text on tablets and phones.

## The theme.json fragment

`kit/theme.json` holds:

- `settings.viewport`: `mobile` 767px, `tablet` 980px, Divi's breakpoints.
- `settings.typography.fluid: false`: Divi does not scale type.
- `settings.custom.diviCompat`: the values above.
- `styles.spacing.blockGap: "0"`: the converter writes the module spacing; a flow gap would add a top margin.
- `styles.elements.heading`: margin 0, `padding-bottom: 10px`, `line-height: 1em` (`style.dev.css`, `h1, h2, h3, h4, h5, h6`). Heading sizes, weights and colours are site design.
- `styles.elements.button`: padding `0.3em 1em` (`style.dev.css`, `.et_pb_button`). Button colours, border and font are site design.
- `styles.blocks["core/group"].variations` and `styles.blocks["core/columns"].variations`: the tablet and phone padding of `section`, `row` and `row-inner`, and the gap of the `row` and `row-inner` Columns (`top` 30px for stacked columns, `left` the gutter). WordPress 7.1 drops `@tablet` and `@mobile` from a partial, so they live here (layout-model.md, "Spacing").

Merge it key by key. Where the theme already sets a key, keep the theme's value only when it is the Divi site's measured value.

## Files

### Partials (`styles/`)

| File | Block types | Divi behaviour |
|---|---|---|
| `section.json` | `core/group` | Section padding `4% 0` on desktop (`style.dev.css`, `.et_pb_section` in the `min-width: 981px` block), `blockGap: 0` |
| `section-fullwidth.json` | `core/group` | Full-width section, no padding (`.et_pb_fullwidth_section`) |
| `row.json` | `core/group`, `core/columns` | Row padding `2% 0` on desktop (`.et_pb_row` in the `min-width: 981px` block) |
| `row-inner.json` | `core/group`, `core/columns` | Inner row, no desktop padding. Divi pads an inner row by its parent column type (layout-model.md, "Spacing"); set that on the block or in the theme's CSS. |
| `text.json` | `core/group` | Text module, `blockGap: 0`, so paragraph spacing stays inside the module |

### Stylesheets (`css/`)

| File | Divi behaviour | Divi default and source |
|---|---|---|
| `base/elements.css` | Border-box sizing; tablet and phone body size; responsive images; no margins on `p`, `ul`, `ol`; strong text 700; a centred image in classic content | `* { box-sizing: border-box }`; the "Browser Reset" block; `img { max-width: 100%; height: auto }`; `strong { font-weight: bold }`; `.aligncenter` |
| `base/text.css` | Paragraph and list spacing inside text modules (`.is-style-text`) and post content: `padding-bottom: 1em` on paragraphs except the last of each parent; lists with 23px below, 26px lines, bullets indented 1em, numbers inside; nested lists indented 20px or 35px; a list in a text module 1em below | `p`, `p:not(.has-background):last-of-type`, the "List Styles" block in `style.dev.css` |
| `base/layout.css` | Space between the modules of a row: `moduleGap` on desktop, 30px at 980px and below, none after the last module. Row Groups are `display: flow-root`, so a module's negative top margin does not collapse into the section. | `.et_pb_gutters3 .et_pb_column_4_4 .et_pb_module { margin-bottom: 2.75% }`; `.et_pb_column .et_pb_module { margin-bottom: 30px }` at 980px |
| `blocks/columns.css` | Columns stack at 980px, except a row that holds a Bloom opt-in form (`.is-style-optin`, `.is-style-optin-light`), which stacks at 767px. A stacked column keeps 30px below it when the columns after it are hidden on that viewport. | `.et_pb_column { width: 100%; margin-bottom: 30px }` at 980px; `bloom/css/style.css`, `min-width: 768px` |
| `blocks/gallery.css` | Gallery images do not grow to fill a row that is not full. Three images per row up to 980px, two up to 767px, one up to 479px, whatever the desktop count. Divi shows one per row on tablets for a narrow column in a row of four, five or six columns; this file does not. | `.et_pb_grid_item` floats; `.et_pb_column .et_pb_grid_item` at 980px, 767px and 479px |
| `blocks/image.css` | The Image block has `line-height: 0`; images in text and post content, and captions, keep the text line height | `.et_pb_image { line-height: 0 }` |
| `blocks/navigation.css` | The menu button shows, and the menu hides, up to 980px. Core switches at 600px. | Divi's mobile menu at `max-width: 980px` |
| `blocks/post-comments-form.css` | Comments section 75px above; form 17px above and 50px below; grey fields (`#eee`, `#999` text, 18px, `line-height: 1em`, padding 12px, no border); name, e-mail and site fields 47% wide; 1em between the form parts; the button on the right | `#comment-wrap`, `#respond`, `#commentform` and `.form-submit` rules in `style.dev.css` |
| `blocks/post-excerpt.css` | A listed post's excerpt has no bottom padding | the excerpt is bare text in Divi's post list |
| `blocks/post-template.css` | Grid cards keep the height of their content. Project titles in a grid are 18px with no bottom padding from 981px up; project titles are 18px at 767px and below; between, they keep the h2 size. | Divi's blog grid stacks cards in columns; `.et_pb_portfolio_grid .et_pb_portfolio_item h2` in the `min-width: 981px` block; `.et_pb_portfolio_item h2` in the `max-width: 767px` block |
| `blocks/social-links.css` | Social Icons in the default style are squares with 3px corners, twice as wide as the icon (16px icon, 32px square) | `.et_pb_social_media_follow li a.icon`: 32px box, 16px icon, `border-radius: 3px` |
| `blocks/accordion.css` | Toggle titles have no bottom padding (Outstand Accordion and core Accordion targets) | `.et_pb_toggle .et_pb_toggle_title { padding: 0 50px 0 0 }` |
| `blocks/carousel.css` | Slider arrows over the slides, 22px from each side, shown on hover with a 0.2s fade; dots 7px, 10px apart, 20px above the bottom (Outstand Carousel target) | `.et-pb-arrow-prev`, `.et-pb-arrow-next`, `.et_pb_slider:hover`, `.et-pb-controllers` |
| `index.css` | Imports the files above in order | |

The selectors match the class names that the converter writes (`is-style-section`, `is-style-row`, `is-style-row-inner`, `is-style-text`). Add the theme's own text containers, such as a testimonial style, to the `base/text.css` selectors in the theme's CSS.

### PHP modules (`php/`)

| File | Divi behaviour | Divi default and source |
|---|---|---|
| `Kit.php` | Requires the modules and registers their hooks (`Kit::register()`) | |
| `ImageSizes.php` | Registers `post-wide` (1080 by 675) and `post-card` (400 by 250), cropped, the names that the converter writes on post lists. An upload without these files shows Divi's crop of the same size, until `wp media regenerate --only-missing` creates the real sizes. The stored metadata stays as it is. | `post_thumbnails_divi.php`: `et-pb-post-main-image-fullwidth` 1080x675, `et-pb-post-main-image` 400x250, crop on |
| `Excerpts.php` | The Post Excerpt block shows the first 270 characters of the post text, without the last partial word, then `...`. A manual excerpt is not used. Change `LENGTH` in the copy for another length. | `index.php`: `truncate_post( 270 )`; `epanel/custom_functions.php`; option "Use excerpts when defined" off by default (`options_divi.php`) |
| `Menus.php` | Registers Divi's menu locations, fills each location-bound Navigation block (`__unstableLocation`) with the location's classic menu as it renders, and stops core from creating a fallback Navigation post. The `<prefix>_block_menus` filter switches to Navigation posts matched by menu slug (site-parts.md, "Menus"). | `functions.php`: `primary-menu`, `secondary-menu`, `footer-menu` |
| `Buttons.php` | Removes the justification class from a Buttons block that has a tablet or phone justification, so the viewport justification applies (layout-model.md, "Buttons, links, colors, fonts") | |
| `Comments.php` | Comment form title "Submit a Comment" and button "Submit Comment"; each field's label becomes its placeholder and stays for screen readers (site-parts.md, "Comment form") | `comments.php`; `js/custom.unified.js`, `et_pb_form_placeholders_init()` |
| `BlockStyles.php` | Registers the `optin` and `optin-light` styles of the WS Form block, which the converter writes on forms made from Bloom opt-ins, so the editor shows them as styles. The theme styles them. | |

The strings are Divi's English defaults with the theme's text domain. On a site in another language, translate them with the words that the Divi site shows.

## Not in the kit

These parts are site design. Build them in the theme from the capture:

- Palette, fonts, font sizes, content and wide size (`settings.layout`), heading sizes and colours, link and button colours.
- Link hover effects. Divi's default link hover changes only the underline (`a:hover { text-decoration: none }`).
- Form field borders and focus styles, and the WS Form styles of the opt-in and contact forms.
- Query pagination styles. The converter writes previous and next links with block attributes; numbered pagination is the theme's choice.
- Accordion and carousel colours and icon sizes, which the converter writes on the blocks or the theme sets.
- The comment form's extra spacing that the capture shows (for example between the comment box and the button): core sets the fields to `display: block`, so measure and add it in the theme.
- Components: separators, testimonials, newsletter boxes, sidebars, widgets, header, footer, WooCommerce and plugin styles.

## Check the copy

- The leftovers scan finds nothing in the copy: the kit holds no Divi selectors or `et_` names, so `cleanup` does not stop on it.
- Open a converted page at 1440, 900 and 390 wide and compare it with the capture (parity.md).
- In the page CSS, the `@media (767px < width <= 980px)` and `@media (width <= 767px)` rules for `.is-style-row--<n>` and `.is-style-section--<n>` show the merged variation values (layout-model.md, "Spacing").
