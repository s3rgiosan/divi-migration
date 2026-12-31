# Divi's layout model in a block theme

Divi pages are **sections → rows → columns → modules**. Divi gives each level default spacing from its theme options and its stylesheet. Put those defaults in the theme (theme.json, style variations, a small stylesheet), so converted blocks carry only what a module sets itself. Then editors change the site's spacing in one place, as they did in Divi.

Measure before you write: open a builder page on the Divi site and read the computed styles of `.et_pb_section`, `.et_pb_row`, `.et_pb_column`, a module, `h1`–`h6`, `p` and `.et_pb_button` at desktop and phone widths. The theme options and the stylesheet interact (option values feed generated CSS with breakpoint-specific caps), so check the values below against the measured ones.

The spacing, width and gutter values in this file come from the Divi theme's `style.dev.css` and `functions.php`; the sources are named beside them. Text sizes, heading sizes and font values are not from the source: measure them.

## Breakpoints

Divi uses **980px** (tablet and below) and **767px** (phone). WordPress 7.1 reads breakpoints from theme.json:

```json
"settings": { "viewport": { "mobile": "767px", "tablet": "980px" } }
```

`style['@mobile']` then applies at `width <= 767px` and `style['@tablet']` at `767px < width <= 980px`. A Divi tablet value with no phone value applies to both, so it goes into both states.

## Widths

- **Content width** = row width: Divi rows are `width: 80%; max-width: 1080px`, centered (`style.dev.css`, `.et_pb_row`; `functions.php` sets `max-width` from the `content_width` option when it is not 1080). In theme.json: `settings.layout.contentSize: "min(80%, 1080px)"`. Sections use a constrained layout, so rows take that width.
- A row with its own width (`width`, `max_width`, per viewport) becomes a wide-aligned Group whose constrained layout holds that width as `contentSize`, per viewport in `style['@tablet'].layout`. A viewport that sets only one of `width` and `max_width` keeps the row default of the other, so the size is the smaller of both (`min(80%, 750px)`). Its section sets `wideSize: 100%` and keeps the theme's `contentSize`, so the row spans the section's content box and stays inside the section's side padding (a full-aligned row would cover it). With these sizes, core prints `margin-left` and `margin-right` as `auto !important` for the section's children after their viewport styles, so a row's side margin on tablets or phones has no effect. In such a section, a row with a side margin on tablets or phones sits in a wide-aligned Group: a sized row loses its `align` and the Group has the default layout; another row keeps its place and the Group has a constrained layout without sizes.
- A row with a side margin on desktop (`custom_margin="|118px||auto"`) sits in a wide-aligned Group in every section, because the constrained layout sets the side margins of its children to `auto !important` at every width. The Group places the row per viewport: `justifyContent` holds the side, the padding at that side holds the margin, and `contentSize` holds the row's width. A percentage in the width counts the section without the padding, so the padding's share is added: `min(calc(80% + 94.4px), 1080px)`. A left margin wins over a right margin, as in CSS for a box with a width. A right margin is at most the space beside the row (`min(118px, max(20%, 100% - 1080px))`), as Divi keeps the row's width. A side without a phone value takes the tablet value, and a negative margin counts as 0. The Group of a row with Divi's default width has the class `is-divi-offset-row`: in a sidebar template, the kit gives such a row the whole content column. A section whose row is a synced pattern gets `wideSize: 100%` too when the pattern starts with a wide-aligned Group. The row alignment (`module_alignment`) wins over both margins.
- A section with its own width (`width`, `max_width`, `module_alignment`) sits in a full-width wrapper Group whose constrained layout holds that width and alignment. The section Group inside has no `align`, so its background takes the section width, as in Divi. Without `module_alignment` the section is at the left.
- `<main>` in templates needs a **default** layout; a constrained `<main>` boxes full-width sections.

## Spacing

| Level | Divi default (desktop) | Tablet / phone | Where it goes |
|---|---|---|---|
| Section | `padding: 4% 0` (`section_padding` option, default 4; capped in px from the viewport width 1.25 × `content_width`, see below) | 50px, or `tablet_section_height` / `phone_section_height` | style variation `section` on `core/group` (`blockGap: 0`) |
| Full-width section | no padding | no padding | variation `section-fullwidth` |
| Row | `padding: 2% 0` (`row_padding`, default 2; same cap rule) | 30px, or `tablet_row_height` / `phone_row_height` | variation `row` on `core/group` and `core/columns` |
| Inner row | by column type: 3.735% in a 3/4 column, 4.2415% in a 2/3 column, 5.82% in a 1/2 or 3/5 column, none otherwise | 30px, or `tablet_row_height` / `phone_row_height` (Divi applies them to `.et_pb_column .et_pb_row_inner` too, `functions.php`) | variation `row-inner` for tablet and phone. A variation has one desktop value, so the theme kit's `base/layout.css` sets the desktop padding by parent column. |
| Between modules | `margin-bottom` as a percentage of the column width, by column type. Gutter 3: 2.75% in a full-width column, 5.82% in 1/2, 9.27% in 1/3, 13.174% in 1/4, 3.735% in 3/4. All are about 30px at the default 1080px row width. Read other column types in the same file. The last module of a column has none. | 30px flat; none after the last module | the stylesheet: a bottom margin on each child but the last of row Groups and Columns. A row with its own width is a Group (with the row class) around a Columns block without a class, so also match `.is-style-row > .wp-block-columns > .wp-block-column`. The class stays on the Group only, because the `row` variation pads every block that has it. A module's own margin (an inline style) replaces it, as in Divi. In a row with its own width, the theme cannot know the row's width, so the converter writes the space as a bottom margin on each block but the last of a column: in a one-column row, `calc(<content size> * <half the gap>)`; in columns, half the gap as a share of the column width; 30px on tablets and phones. A module's own bottom margin stays. A block without bottom margin support, such as Custom HTML or a synced pattern, keeps the theme's space, and so do the modules of a row with a width on tablets and phones only. Row Groups have no flow gap: the converter writes no `blockGap` on them, the root `blockGap` is 0 (Text), and the `row` variation sets none. A flow gap is a top margin on the next block, and margin collapsing keeps it even when a module sets its bottom margin to 0. |
| Between columns | gutter: `gutter_width` 1–4, default 3 → 0, 3%, 5.5%, 8% of the row (a custom `gutter_width` of 0 counts as 1; rows and specialty sections follow the same rule) | columns stack | Columns `blockGap.left` |

Sources in the Divi theme (`style.dev.css`): gutters, `.et_pb_gutters1` to `.et_pb_gutters4` `.et_pb_column { margin-right }` (0, 3%, 5.5%, 8%); module margins, `.et_pb_gutters3 .et_pb_column_<type> .et_pb_module { margin-bottom }` inside `@media (min-width: 981px)`; inner-row padding, `.et_pb_column_<type> .et_pb_row_inner { padding }` in the "Responsive Styles Desktop Only" block (`min-width: 981px`); the 30px and 50px values, the `max-width: 980px` block (`.et_pb_row, .et_pb_column .et_pb_row_inner { padding: 30px 0 }`, `.et_pb_column .et_pb_module { margin-bottom: 30px }`, `.et_pb_section { padding: 50px 0 }`). The module margins of other gutters differ (in a full-width column: gutter 1 none, gutter 2 1.5%, gutter 4 4%): read the rest in the same file.

Divi columns float, so the top margin of a module never collapses into the section. In a block theme it does: a module with a negative top margin pulls the section up, not the module. Give row Groups `display: flow-root`, so each row holds the margins of its modules.

Percentage padding resolves against the section's width, which is the viewport unless the section has its own width. At wide screens Divi replaces it with a fixed px value. `functions.php` sets `$large_content_width = intval( $content_width * 1.25 )` and, from that viewport width up, row padding `intval( $large_content_width * $row_padding / 100 )` px and section padding `intval( $large_content_width * $section_padding / 100 )` px. At the default `content_width` of 1080 the cap is 1350 × 2 / 100 = 27px for rows and 1350 × 4 / 100 = 54px for sections. Use `min(27px, max(2%, (100vw - 1349px) * 999))` for rows (2% of the section below a 1350px viewport, 27px from there) and `min(4vw, 54px)` for sections, and recompute both when `content_width` is not 1080.

Put each variation's desktop values in a partial, `styles/<slug>.json` with `blockTypes`:

```json
{
  "version": 3, "slug": "row", "title": "Row",
  "blockTypes": [ "core/group", "core/columns" ],
  "styles": {
    "spacing": { "padding": { "top": "min(27px, max(2%, (100vw - 1349px) * 999))", "bottom": "min(27px, max(2%, (100vw - 1349px) * 999))" } }
  }
}
```

Put its tablet and phone values in `theme.json`, under `styles.blocks.<block>.variations.<slug>`, once for each block type of the partial. This works on WordPress 7.1 and 7.2. WordPress 7.1 removes `@tablet` and `@mobile` from a partial: it sanitizes each partial on its own, and the root of a partial has no viewport states. WordPress 7.2 keeps them: the root of a partial with `blockTypes` accepts the viewport states. On 7.2, a partial can hold its own `@tablet` and `@mobile`, but a theme that must also run on 7.1 keeps them in `theme.json`. WordPress merges the `theme.json` values into the partial's styles property by property (a `theme.json` value wins over the partial's), and prints one `@media` rule per viewport for each block that uses the variation:

```json
"styles": { "blocks": {
  "core/group": { "variations": { "row": {
    "@tablet": { "spacing": { "padding": { "top": "30px", "bottom": "30px" } } },
    "@mobile": { "spacing": { "padding": { "top": "30px", "bottom": "30px" } } }
  } } },
  "core/columns": { "variations": { "row": {
    "@tablet": { "spacing": { "padding": { "top": "30px", "bottom": "30px" } } },
    "@mobile": { "spacing": { "padding": { "top": "30px", "bottom": "30px" } } }
  } } }
} }
```

Check the result on a phone-width page: the page CSS has `@media (width <= 767px)` rules for `.is-style-row--<n>`.

An object `blockGap` (`{ "top", "left" }`) in a variation prints both values in one `margin-block-start` for the flow and constrained layouts, for example `margin-block-start: 30px 5.5%`. This is invalid CSS, and browsers drop it. Do not put an object `blockGap` in a partial that also targets `core/group`: the Group loses its block gap. Set the column gap under `styles.blocks["core/columns"].variations.<slug>` only. WordPress 7.1 also prints the invalid rule there, but only for the flow and constrained selectors, and a Columns block uses the flex layout.

## Columns

- A k/n column spans k units and the k − 1 gutters between them: **width = f × (100% + gap) − gap**. For the 5.5% gutter: ½ = 47.25%, ⅓ = 29.6667%, ¼ = 20.875%, ¾ = 73.625% (`style.dev.css`, `.et_pb_gutters3 .et_pb_column_<type> { width }`). With the gutter as the Columns gap, columns and gaps add up to 100%.
- Divi sets `*{box-sizing:border-box}` (`style.dev.css`), so a column's padding is inside its width. Add the same reset to the theme's base styles. Without it, padding sits outside the flex basis: a padded column grows past its set width, the other columns shrink to fit, and the images inside them get smaller.
- Stacked columns are 30px apart (`.et_pb_column { margin-bottom: 30px }` at 980px and below). The converter writes it as the Columns block's `blockGap.top`, beside the gutter in `blockGap.left`. A block's own gap overrides a gap from a block style variation, so the variation alone does not reach these rows.
- The last column of a row has no bottom margin (`.et_pb_row .et_pb_column:last-child { margin-bottom: 0 }`, `style.css`), also when it is hidden on that viewport, because a hidden column is still the last child. The last visible column then keeps its 30px. The row gap ignores hidden columns, so the theme adds `margin-bottom: 30px` to a column that has no visible column after it and is not the last child, inside the 768px to 980px range and the 767px and below range, each with its own hidden class (`wp-block-hidden-tablet`, `wp-block-hidden-mobile`).
- Divi stacks columns at 980px; core stacks at 781px. Add to the stylesheet:

```css
@media (max-width: 980px) {
	.wp-block-columns:not(.is-not-stacked-on-mobile) { flex-wrap: wrap !important; }
	.wp-block-columns:not(.is-not-stacked-on-mobile) > .wp-block-column { flex-basis: 100% !important; }
}
```

- A Bloom opt-in with the form beside the header keeps both parts side by side down to 768px (`bloom/css/style.css`, `@media screen and ( min-width: 768px )`). The converter writes this opt-in as a Columns block. Leave these Columns out of the 980px rule, for example with `:not(:has(> .wp-block-column > .is-style-optin))`, and stack them at 767px and below.

## Text

- Divi headings: line-height 1em, `padding-bottom: 10px`, no margins; sizes come from the heading size option `body_header_size` (default 30): h1 = the size, h2 = `intval( size × .86 )`, h3 = `× .73`, h4 = `× .6`, h5 = `× .53`, h6 = `× .47` (`functions.php`). Tablet and phone sizes use `tablet_header_font_size` and `phone_header_font_size` with the same factors; Divi prints a tablet size only when it differs from 30 and from the desktop size, and a phone size only when it differs from 30 and from the tablet size. Paragraphs: `padding-bottom: 1em`. Divi 4.9.11 removes it from `p:not(.has-background):last-of-type` (`style.dev.css`), so the last paragraph of a parent has no padding, also when a list or an image comes after it. Lists in content have `padding-bottom: 23px`, also the last list, and `line-height: 26px` (`style.dev.css`, `.entry-content ul`, `.et-l--body ul`). Lists inside a text module have `padding-bottom: 1em` instead (`.et_pb_text ol, .et_pb_text ul`, `style.css`): scope that rule to the `text` variation and keep 23px elsewhere. Bullet lists are indented 1em (`padding-left: 1em`); numbered lists have no indent and `list-style-position: inside`; a list nested in a bullet list is indented 20px, and in a numbered list 35px. The browser default indent is 40px, which wraps narrow list text onto more lines. Put the heading values in `styles.elements` and the paragraph spacing in the stylesheet, scoped to text groups and post content, with root `blockGap: 0`. Scope the list rules to `ul.wp-block-list` and `ol.wp-block-list`: a rule on every `ul` in post content also changes plugin lists, for example the pagination of a carousel.
- Divi's browser reset sets `margin: 0` on `p`, `ul`, `ol` and other elements (`style.dev.css`, "Browser Reset"). Add `:where(p, ul, ol) { margin: 0; }` to the base styles. Without it, plugin markup in post content gets the browser margins.
- Each text module becomes its own Group (variation `text`, `blockGap: 0`), so paragraph spacing stays inside the module and the module spacing stays between modules.
- Divi bumps body text on tablets and phones (`tablet_body_font_size`, `phone_body_font_size`): a media query on `body`. The root of theme.json has no `@tablet` or `@mobile` in WordPress 7.1, so this size must be CSS. Use `:root body` as the selector: a bare `body` rule has the same specificity as the global styles `body` rule, and the load order decides. Divi prints a tablet size only when it differs from 14 and from the desktop size, and a phone size only when it differs from 14 and from the tablet size.
- Divi sets the body line height in `em` (`body_font_height`, default 1.7), so text with its own font size inherits the body line height in px. Slide text and listed-post paragraphs show this; the converter writes their line height in px.
- Posts in archives and search results: Divi prints the excerpt as bare text in the article, so it follows the body size per viewport. The excerpt is built from the first 270 characters of the post text (`truncate_post( 270 )` in `index.php`): tags are stripped, the last partial word is dropped and `...` follows when the text is longer. Divi uses the manual excerpt only when its `divi_use_excerpt` option is on (`epanel/custom_functions.php`, `truncate_post()`). A Post Excerpt block counts words, so build the automatic excerpt from characters in the theme. A blog module's excerpt is a paragraph and keeps the desktop body size (module-map.md, `et_pb_blog`).
- Set `settings.typography.fluid` to `false`. Divi does not scale type. With fluid type on, WordPress clamps every font size that the converter writes on a block: at 390px a 50px heading renders at about 31px, and text modules get about 40% shorter. This replaces the fluid type advice of the core `references/theme-json-tokens.md`, and the fluid default of theme templates. Divi's tablet and phone sizes come through as `style['@tablet']` and `style['@mobile']` on each block.

## Images

- The Image module has `line-height: 0` (`style.dev.css`, `.et_pb_image`), so the figure has no line box below the image. A core Image block keeps the body line height and is taller. Set `line-height: 0` on `.wp-block-image`, and give back the line height to images in text and post content and to captions.

- Classic content centers an image with `img.aligncenter`, which Divi shows as a block with auto side margins (`style.css`, `.aligncenter`). Add `display: block; margin-left: auto; margin-right: auto` for `img.aligncenter` to the base styles.
- Divi's old post image crops are `et-pb-post-main-image` (400x250) and `et-pb-post-main-image-fullwidth` (1080x675) (`post_thumbnails_divi.php`). A block theme registers its own sizes with the same dimensions and crop. Until `wp media regenerate` has made them, fall back to the old crop in the attachment metadata (`wp_get_attachment_metadata` filter), so post lists show the cropped image.

## Buttons, links, colors, fonts

- `all_buttons_*` options → `styles.elements.button` (colors, border width and color, radius, font, size, uppercase) and its `:hover`. Divi's default button padding is `0.3em 1em`.
- A tablet or phone `justifyContent` on a Buttons block does not apply. Core styles `.wp-block-buttons.is-content-justification-*` with two classes (`blocks/buttons/style.css`), and this rule wins over the viewport rule of the layout support at every width. Remove the justification class in a `render_block_core/buttons` filter when the block has a viewport justification.
- `link_color`, `font_color`, `header_color` → `styles.elements.link`, `styles.color.text`, `styles.elements.heading`.
- Palette: start from `divi_color_palette`, then add the colors the content uses most (count hex values across builder content). The converter matches module colors against the palette, so a well-chosen palette turns most colors into presets.
- Fonts: Google fonts and Divi uploads (`et_uploaded_fonts`) go into `assets/fonts` and `settings.typography.fontFamilies` with `fontFace`. The converter matches font names to these families.
