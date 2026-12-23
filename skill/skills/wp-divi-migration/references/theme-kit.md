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
- `--php-dir` (default `includes/DiviCompat`) and `--css-dir` (default `assets/css/divi-compat`) are folders inside the theme. The partials always go to `styles/`, the templates to `templates/` and the parts to `parts/`, where WordPress reads them.
- `--woocommerce=<classic|blocks>` chooses the WooCommerce templates (see "WooCommerce templates" below). The default is `classic` when WooCommerce is active; without WooCommerce and without the option, the copy has no WooCommerce template.
- The command stops, and writes nothing, when a file exists with other contents. `--force` overwrites. A file with the same contents is `unchanged`, so running it again is safe. A WooCommerce template that the theme already has with other contents is `kept`, also with `--force`.
- It does not touch `functions.php` or `theme.json`. It prints the lines to add and the path of the `theme.json` fragment to merge.

In the kit, the PHP files use the namespace `DiviCompat`, the text domain `divi-compat` and the hook prefix `divi_compat`. The copy replaces the three. CSS, JSON and HTML files are copied as they are.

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
| `moduleGap` | `min(2.2vw, 29.7px)` | 2.75% of the row width in a full-width column, gutter 3; the row is `min(80%, 1080px)` wide. It applies to one-column rows, full-width columns, inner rows and columns outside Divi's grid widths (see `base/layout.css`) |
| `gutter` | `5.5%` | `gutter_width` 3 |
| `bodyFontSizeTablet`, `bodyFontSizePhone` | `14px` | `tablet_body_font_size`, `phone_body_font_size` |
| `sidebarWidth` | `20.875%` | `#sidebar` in `style.dev.css`; with `use_sidebar_width` on and `sidebar_width` other than 21, that percentage |
| `accentColor` | `#2ea3f2` | `accent_color` of `et_divi`; the quote line (`style.dev.css`, `blockquote { border-color: #2EA3F2 }`) |
| `sidebarGap` | `5.5%` | the content column's padding on the sidebar side (`#left-area`, `padding-right: 5.5%`) |

Recompute `sectionPadding`, `rowPadding` and `moduleGap` when `content_width` is not 1080: `moduleGap` is `min(<0.8 × 2.75>vw, <content_width × 0.0275>px)`. Divi prints a tablet or phone body size only when it differs from 14 and from the size of the next wider viewport. When the Divi site prints none, set both to the desktop body size; a value of 14px on a site with another desktop size shrinks the text on tablets and phones.

## The theme.json fragment

`kit/theme.json` holds:

- `settings.viewport`: `mobile` 767px, `tablet` 980px, Divi's breakpoints.
- `settings.typography.fluid: false`: Divi does not scale type.
- `settings.custom.diviCompat`: the values above.
- `styles.spacing.blockGap: "0"`: the converter writes the module spacing; a flow gap would add a top margin.
- `styles.elements.heading`: margin 0, `padding-bottom: 10px`, `line-height: 1em` (`style.dev.css`, `h1, h2, h3, h4, h5, h6`). Heading sizes, weights and colours are site design.
- `styles.elements.button`: padding `0.3em 1em` and line height `1.7em` (`style.dev.css`, `.et_pb_button`, where Divi forces the line height with `!important` on custom buttons too). Global styles hold both, so the theme's own `theme.json` values replace them; a CSS rule could not beat core's `line-height: inherit` there without beating the theme's value too. Button colours, border and font size are site design.
- `styles.blocks["core/group"].variations` and `styles.blocks["core/columns"].variations`: the tablet and phone padding of `section`, `row` and `row-inner`, and the gap of the `row` and `row-inner` Columns (`top` 30px for stacked columns, `left` the gutter). WordPress 7.1 drops `@tablet` and `@mobile` from a partial, so they live here (layout-model.md, "Spacing").
- `customTemplates`: the page templates below, with their titles and post types. Add a post type to `postTypes` when the site's own post types use the single templates (converter.md, "Commands", paragraph "Page templates").
- `templateParts`: `sidebar`, `post-header` and `post-comments`.

Merge it key by key. Where the theme already sets a key, keep the theme's value only when it is the Divi site's measured value. Append the `customTemplates` and `templateParts` entries to the theme's own lists.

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
| `base/elements.css` | Border-box sizing; tablet and phone body size; responsive images; no margins on `p`, `ul`, `ol`; strong text 700; a centred image in classic content; quotes with a 5px line in the accent color, 20px of space inside, margin 20px 0 30px, and no padding below their paragraphs. The block gap rules of a flow or constrained layout set the top and bottom margins of every child, also of the first and the last child, so a second rule repeats their selectors with `blockquote` and keeps 20px above and 30px below the quote in any position. A site theme overrides the quote margins in CSS with the same selectors: in these layouts the rule wins over a `core/quote` margin from `theme.json` or Global Styles | `* { box-sizing: border-box }`; the "Browser Reset" block; `img { max-width: 100%; height: auto }`; `strong { font-weight: bold }`; `.aligncenter`; `blockquote { margin: 20px 0 30px; border-left: 5px solid; padding-left: 20px }` and `blockquote p { padding-bottom: 0 }` |
| `base/text.css` | Paragraph and list spacing inside text modules (`.is-style-text`) and post content: `padding-bottom: 1em` on paragraphs except the last of each parent (a module link paragraph does not count); lists with 23px below, 26px lines, bullets indented 1em, numbers inside; nested lists indented 20px or 35px; a list in a text module 1em below | `p`, `p:not(.has-background):last-of-type`, the "List Styles" block in `style.dev.css` |
| `base/text-shadow.css` | Text shadows: the classes `has-divi-text-shadow-preset1` to `preset5`, with the color and lengths from the `--divi-text-shadow-color`, `-x`, `-y` and `-blur` custom properties that the converter writes in the block's custom CSS. The properties do not inherit (`@property`), so a nested shadow keeps its own values. On a Button block, the link takes the wrapper's values and the shadow, so em lengths use the button text size, as Divi's shadow on `.et_pb_button`. | `includes/builder/module/field/TextShadow.php`: preset1 `0 0.1em 0.1em`, preset2 `0.08em 0.08em 0.08em`, preset3 `0 0 0.3em`, preset4 `0 0.08em 0`, preset5 `0.08em 0.08em 0`; color `rgba(0,0,0,0.4)` |
| `base/layout.css` | Space between the modules of a row: `moduleGap` on desktop, 30px at 980px and below, none after the last module. On desktop, a column of a row whose flex basis is one of Divi's grid widths (column type 3/4 to 1/6, gutter widths 1 to 4, as the converter writes them) gets Divi's percentage of the column instead, so the space follows the row's own width and gutter: 9.27% in a 1/3 column with gutter 3, and none with gutter 1 at any width. These rules win over `moduleGap`; a block's own margin, and the margin the converter writes for a row with its own width, win over both. Row Groups are `display: flow-root`, so a module's negative top margin does not collapse into the section. | `.et_pb_gutters3 .et_pb_column_4_4 .et_pb_module { margin-bottom: 2.75% }` and the other `.et_pb_gutters<n> .et_pb_column_<type> .et_pb_module` rules at 981px and up; `.et_pb_column .et_pb_module { margin-bottom: 30px }` at 980px; `.et_pb_gutters1 .et_pb_column .et_pb_module { margin-bottom: 0 }` at 980px |
| `blocks/columns.css` | Columns stack at 980px, except a row that holds a Bloom opt-in form (`.is-style-optin`, `.is-style-optin-light`), which stacks at 767px, and the text and image columns of a full-width header (`.is-divi-header-columns`), which stay side by side down to 768px (also from 768px to 781px, where core stacks columns). A stacked column keeps 30px below it when the columns after it are hidden on that viewport, also in a row with its own width (a row Group around a Columns block). | `.et_pb_column { width: 100%; margin-bottom: 30px }` at 980px; `bloom/css/style.css`, `min-width: 768px`; `.et_pb_fullwidth_header_container` `flex-flow: column` at 767px only |
| `blocks/gallery.css` | Gallery images do not grow to fill a row that is not full. Three images per row up to 980px, two up to 767px, one up to 479px, whatever the desktop count. Divi shows one per row on tablets for a narrow column in a row of four, five or six columns; this file does not. | `.et_pb_grid_item` floats; `.et_pb_column .et_pb_grid_item` at 980px, 767px and 479px |
| `blocks/image.css` | The Image block has `line-height: 0`; images in text and post content, and captions, keep the text line height. An image alone in text or post content has 1em below it when a paragraph follows; a floated image without a caption has 15px at its inner side, and the next block starts 1em lower. An image from a `[caption]` shortcode with a width and a caption (`wp-caption` class) sits in a grey box with a 1px `#ddd` border and 8px padding, as wide as the image up to 96% (the converter sets the image to the shortcode width less 8px, so the box is the shortcode width plus 10px, as WordPress prints it; the box is `max-content` wide, so a long caption and the side margin of a floated box do not change its width; a box that holds more than the image and its caption (text next to the image, or paragraphs) becomes a Group box with the image, a `wp-caption-text` caption paragraph and the other paragraphs, which wrap at the image width; text next to the image (`wp-caption-inline`) has no space below it, and the other paragraphs keep the text's paragraph space), 10px above the next block (left and right aligned: 30px beside, 20px below); its caption is 12px with `0 4px 5px` padding and the line height of the box in pixels (`line-height: 1lh`), as the Divi caption inherits the text line height in pixels | `.et_pb_image { line-height: 0 }`; `p { padding-bottom: 1em }`; `img.alignleft { margin-right: 15px }`, `img.alignright { margin-left: 15px }`; the `.wp-caption` rules in "Post Captions and Alignments" |
| `blocks/navigation.css` | The menu button shows, and the menu hides, up to 980px. Core switches at 600px. The links of the current menu item take `--divi-current-link-color` on a block with `has-divi-current-link-color`. | Divi's mobile menu at `max-width: 980px`; the menu's `active_link_color` |
| `blocks/post-comments-form.css` | Comments section 75px above; form 17px above and 50px below; grey fields (`#eee`, `#999` text, 18px, `line-height: 1em`, padding 12px, no border); name, e-mail and site fields 47% wide, 100% at 767px and below; 1em between the form parts; the button on the right | `#comment-wrap`, `#respond`, `#commentform` and `.form-submit` rules in `style.dev.css` |
| `blocks/post-excerpt.css` | A listed post's excerpt has no bottom padding | the excerpt is bare text in Divi's post list |
| `blocks/post-template.css` | Grid cards keep the height of their content. Project titles, and the titles of a post template with the class `is-divi-portfolio` (the Post Type Archive module), are 18px with no bottom padding in a grid from 981px up, and 18px at 767px and below; between, they keep the h2 size. A full-width post list (`.is-divi-post-list`) has 42px between posts from 981px to 1100px. The converter gives a Blog module list this class, with a block gap of 60px and 42px at `@tablet` and `@mobile`. A site's archive, blog and search templates give their post template the same class and block gap (the `min-width: 981px` and `max-width: 980px` blocks both set 42px). The list has 60px below it, and 42px at 1100px and below, also as the last child of the query, so the last post keeps its space before the pagination or the next block. | Divi's blog grid stacks cards in columns; `.et_pb_portfolio_grid .et_pb_portfolio_item h2` in the `min-width: 981px` block; `.et_pb_portfolio_item h2` in the `max-width: 767px` block; `.et_pb_post { margin-bottom: 60px }`, and `.et_pb_post { margin-bottom: 42px }` in the `max-width: 1100px` range |
| `blocks/slide.css` | Slide titles (`is-divi-slide-title`): 46px, weight 300; an h2 title is 26px weight 400 in a 1/2 or 3/5 column (`-medium`), 22px weight 400 in a 1/3 or narrower column (`-small`), and 18px from 981px to 1100px in a column of 2/3 or less, except 3/8 (`-compact`). At 980px and below the other titles are weight 500 and the other h2 titles 26px; at 767px and below every h2 title is 20px. A linked title keeps the title color. A slide with an image (`is-divi-slide-with-image`, Cover and Outstand Carousel targets): from 768px the text takes the right 47.25% of the content box and the image sits at its left, 47.25% wide, in both text directions (`is-divi-slide-image-capped` marks a slide whose content box has a maximum width), at most 80% of the slide high, centered or at the bottom (`is-divi-slide-image-bottom`), without changing the slide height; from 981px in a narrow column (`is-divi-slide-image-stacked`) the image sits above the text with 10% above it; phones hide the image unless `is-divi-slide-image-on-phone` shows it above the text, at most 300px high | `.et_pb_slide_description .et_pb_slide_title`; `.et_pb_column_1_2 .et_pb_slider h2.et_pb_slide_title` and the other column rules; `.et_pb_slide_image`, `.et_pb_slide_with_image .et_pb_slide_description`, `.et_pb_media_alignment_center`, `.et_pb_slider_show_image`; `js/custom.unified.js` (image max height 80% of the slider) |
| `blocks/social-links.css` | Social Icons in the default style are squares with 3px corners, twice as wide as the icon (16px icon, 32px square) | `.et_pb_social_media_follow li a.icon`: 32px box, 16px icon, `border-radius: 3px` |
| `blocks/accordion.css` | Toggle titles have no bottom padding, and their text stops 50px before the right edge, with the icon in that space at the right, centred on the title (Outstand Accordion and core Accordion targets with the icon on the right) | `.et_pb_toggle .et_pb_toggle_title { padding: 0 50px 0 0 }` |
| `blocks/button.css` | A button for a dark background (`has-divi-dark-layout`) has white text, unless it sets its own color, and a lighter background on hover | `.et_pb_bg_layout_dark { color: #FFF !important }`; `.et_pb_button:hover { background-color: rgba(255, 255, 255, 0.2) }` |
| `blocks/module-link.css` | Module links: the link paragraph (`divi-module-link`) has no height and hides its text, and its link covers the module's Group (`has-divi-module-link`) with `::after`, so the whole module is clickable. The paragraph and the link are not positioned, so the Group is the containing block of `::after`. Keyboard focus shows an outline around the module. The module's own links and form fields stay above it. In the editor, the paragraph shows as normal text. | `class-et-builder-element.php`: `et_clickable` and the `link_option_url` data on the module |
| `blocks/carousel.css` | Slider arrows over the slides, 22px from each side, shown on hover with a 0.2s fade; dots 7px, 10px apart, 20px above the bottom (Outstand Carousel target). The `core-cover` target's group (`is-divi-slider`): stacked covers without core's 430px minimum height, each as tall as the tallest slide | `.et-pb-arrow-prev`, `.et-pb-arrow-next`, `.et_pb_slider:hover`, `.et-pb-controllers`; `js/custom.unified.js` sets each slide's `.et_pb_container` to the tallest slide's height |
| `base/sidebar-layout.css` | The page templates with a sidebar: 58px above the content; from 981px up the content and the sidebar side by side, the sidebar `sidebarWidth` wide with 30px inside, `sidebarGap` before it, and a 1px `#e2e2e2` line between them; at 980px and below the sidebar below the content. A full-width post keeps its title area at the content size, 6% below the header. Builder rows inside these templates span the content column, and keep `min(80%, 1080px)` of it in a section with a background. | `#main-content .container` (`padding-top: 58px`), `#left-area` (79.125%, `padding-right: 5.5%`, `padding-bottom: 23px`), `#sidebar` (20.875%, `padding-left: 30px`, `padding-bottom: 28px`), `.container:before` (the line), the `max-width: 980px` block; `.et_full_width_page .et_post_meta_wrapper` (`padding-top: 6%`); `.et_pb_pagebuilder_layout.single-post #main-content .et_pb_row` (100%) and `.et_pb_with_background .et_pb_row` (80%) |
| `index.css` | Imports the files above in order | |

The selectors match the class names that the converter writes (`is-style-section`, `is-style-row`, `is-style-row-inner`, `is-style-text`). Add the theme's own text containers, such as a testimonial style, to the `base/text.css` selectors in the theme's CSS.

### Templates (`templates/`) and parts (`parts/`)

`convert` sets these templates from Divi's page layout (converter.md, "Commands", paragraph "Page templates"). Each template uses the theme's `header` and `footer` parts, and a constrained `main` Group, so the content is `min(80%, 1080px)` wide like Divi's container.

| File | Divi behaviour |
|---|---|
| `templates/page-sidebar-right.html`, `templates/page-sidebar-left.html` | A page without the builder: title (h1, 20px below it as Divi's `.main_title`), content, and the sidebar on the right or left (`page.php`, `sidebar.php`) |
| `templates/page-with-title.html` | A page without the builder and without a sidebar: title (h1, 20px below it as Divi's `.main_title`) and content (`et_no_sidebar`, `et_full_width_page`) |
| `templates/single-sidebar-right.html`, `templates/single-sidebar-left.html`, `templates/single-no-sidebar.html` | A post whose layout differs from the site's default side: the post header, the content, the comments, and the sidebar on that side or none (`single.php`) |
| `templates/single-full-width.html` | A builder post with `et_full_width_page`: the post header at the content size, then the content across the page, then the comments |
| `parts/sidebar.html` | An empty `widget-area` Group. Replace it with the blocks of the `sidebar-1` widget area (site-parts.md, "Widget areas"). The `sidebar` slug is the Settings `sidebar_part` default, so Sidebar modules use the same part. |
| `parts/post-header.html` | Post title (h1), a meta line (author, date, categories) and the featured image (`post-wide`). Match it to the site's `divi_postinfo2` and `divi_thumbnails` options. |
| `parts/post-comments.html` | The Comments block: the count title, each comment with an 80px avatar, author, date, text and reply link, pagination, and the form |

The theme's own `single.html` holds the site's default layout: the post with the sidebar on the `divi_sidebar` side (right by default). Build it from the same parts. `page.html` stays the page without a title and without a sidebar (site-parts.md, "Page titles").

### WooCommerce templates (`woocommerce/`)

The mode is one project decision with two parts: the theme templates, which `theme-kit` writes, and the cart, checkout and account pages, which `convert` changes in the database. The map's `woocommerce` value (converter.md, "Migration map") holds the decision for both: pass the map to `theme-kit` with `--map`, and the cutover passes it to `convert`. `--woocommerce` sets the template mode without a map; when it differs from the map's value, the command stops. The default is `classic`.

- **`classic`:** the copy writes `templates/single-product.html`, `archive-product.html` (the shop), `taxonomy-product_cat.html`, `taxonomy-product_tag.html`, `taxonomy-product_attribute.html` and `product-search-results.html`. Each holds the theme's `header` and `footer` parts and a constrained `main` Group around the `woocommerce/legacy-template` block, with the template slug as its `template` attribute. The block renders WooCommerce's classic PHP templates (`ClassicTemplate::render()` in WooCommerce 11.3.2: the single product for a product, the product archive for the other slugs), so extensions that hook into the classic templates keep working (woocommerce.md, "Templates").
- **`blocks`:** the copy writes no WooCommerce template, and WooCommerce's block templates render. The command names each theme template that still holds the `woocommerce/legacy-template` block: those render the classic templates until you delete them.

In both modes the command keeps every WooCommerce template that the theme already has, and it never touches the theme's `woocommerce/` folder of classic overrides (woocommerce.md, "Templates", for the decision per override). The command does not change content: `convert` changes the cart, checkout and account pages as the map's `woocommerce` value says (woocommerce.md, "Cart, checkout and account pages").

### PHP modules (`php/`)

| File | Divi behaviour | Divi default and source |
|---|---|---|
| `Kit.php` | Requires the modules and registers their hooks (`Kit::register()`) | |
| `ImageSizes.php` | Registers `post-wide` (1080 by 675) and `post-card` (400 by 250), cropped, the names that the converter writes on post lists. An upload without these files shows Divi's crop of the same size, until `wp media regenerate --only-missing` creates the real sizes. The stored metadata stays as it is. | `post_thumbnails_divi.php`: `et-pb-post-main-image-fullwidth` 1080x675, `et-pb-post-main-image` 400x250, crop on |
| `Excerpts.php` | The Post Excerpt block shows the first 270 characters of the post text, without the last partial word, then `...`. A post with a stored excerpt shows it as it is, without a cut; a final `...` stays three dots. `convert` with the map's `excerpts` set to `divi` stores Divi's own excerpt there, with a copy in the `_divi_list_excerpt` post meta, which `cleanup` keeps. While the excerpt equals that copy, the Yoast SEO Open Graph and Twitter descriptions that come from the excerpt (`wpseo_opengraph_desc`, `wpseo_twitter_description`) and the feed excerpt (`the_excerpt_rss`) get WordPress's 55-word excerpt of the content, as on the Divi site. An excerpt that an editor changed shows everywhere. Any other manual excerpt shows too, where Divi with "Use excerpts when defined" off ignores it. Change `LENGTH` in the copy for another length. | `index.php`: `truncate_post( 270 )`; `epanel/custom_functions.php`; option "Use excerpts when defined" off by default (`options_divi.php`) |
| `Menus.php` | Registers Divi's menu locations, fills each location-bound Navigation block (`__unstableLocation`) with the location's classic menu as it renders, and stops core from creating a fallback Navigation post. A Navigation block with `has-divi-current-link-color` gets `--divi-current-link-color` from its `divi-current-link-color-<value>` class as it renders. The `<prefix>_block_menus` filter switches to Navigation posts matched by menu slug (site-parts.md, "Menus"). | `functions.php`: `primary-menu`, `secondary-menu`, `footer-menu` |
| `Buttons.php` | Removes the justification class from a Buttons block that has a tablet or phone justification, so the viewport justification applies (layout-model.md, "Buttons, links, colors, fonts") | |
| `Comments.php` | Comment form title "Submit a Comment" and button "Submit Comment"; each field's label becomes its placeholder and stays for screen readers (site-parts.md, "Comment form") | `comments.php`; `js/custom.unified.js`, `et_pb_form_placeholders_init()` |
| `BlockStyles.php` | Registers the `optin` and `optin-light` styles of the WS Form block, which the converter writes on forms made from Bloom opt-ins, so the editor shows them as styles. The theme styles them. | |
| `ColumnBackground.php` | Adds background image support (`background.backgroundImage`, `backgroundSize`) to the Column block with the `block_type_metadata` filter, so the background image of a Divi column, which the converter writes on the Column block, renders. Core Column supports colors and gradients only. | |

The strings are Divi's English defaults with the theme's text domain. On a site in another language, translate them with the words that the Divi site shows.

## Not in the kit

These parts are site design. Build them in the theme from the capture:

- Palette, fonts, font sizes, content and wide size (`settings.layout`), heading sizes and colours, link and button colours.
- Link hover effects. Divi's default link hover changes only the underline (`a:hover { text-decoration: none }`).
- Form field borders and focus styles, and the WS Form styles of the opt-in and contact forms.
- Query pagination styles. The converter writes previous and next links with block attributes; numbered pagination is the theme's choice.
- Accordion and carousel colours and icon sizes, which the converter writes on the blocks or the theme sets.
- The comment form's extra spacing that the capture shows (for example between the comment box and the button): core sets the fields to `display: block`, so measure and add it in the theme.
- Components: separators, testimonials, newsletter boxes, the widgets inside the sidebar, header, footer, WooCommerce and plugin styles.
- `single.html`, `page.html` and the archive templates.

## Check the copy

- The leftovers scan finds nothing in the copy: the kit holds no Divi selectors or `et_` names, so `cleanup` does not stop on it.
- Open a converted page at 1440, 900 and 390 wide and compare it with the capture (parity.md).
- In the page CSS, the `@media (767px < width <= 980px)` and `@media (width <= 767px)` rules for `.is-style-row--<n>` and `.is-style-section--<n>` show the merged variation values (layout-model.md, "Spacing").
