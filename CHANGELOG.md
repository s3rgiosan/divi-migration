# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [2.3.2] - 2027-01-02

### Fixed

- Classic content: bold, a link or another text format around several paragraphs stays on each of them. Only the first paragraph kept it. Run `convert` again on content with this problem or one of the four below.
- Classic content: a More tag or a page break in a text format becomes its block. It was lost.
- Classic content: an `<object>` or `<embed>`, such as an old video embed, stays. It was lost. On its own, it becomes a Custom HTML block with its fallback content.
- Classic content: a video keeps all its sources, its tracks and its fallback content. On its own, a video with any of these becomes a Custom HTML block, because the Video block has no place for them.
- Classic content: the text after a `<wbr>` and the image of a `<picture>` stay. They were lost.

## [2.3.1] - 2027-01-02

### Fixed

- Classic content: a line break at the start of the text in a `<div>` stays when the map drops the class of the span around it. The empty line was lost.
- Classic content: text in a `<div>` with a `</p>` after it gives one paragraph. It also gave an empty one, so the page was too high.
- Classic content: text after an inline element, such as a span or a link, stays on its line when the element started before the paragraph, as in `<span>…</p><p>…</span> <a>`. Browsers keep the paragraph open there.
- Classic content: an inline element around several paragraphs of a `<div>` with a class goes into each paragraph. The Paragraph block held other paragraphs, which is not valid.
- Classic content: the space between two inline elements in a `<div>` with a class stays. Without it, two sentences had no space between them. Run `convert` again on content with this problem or one of the four above.
- Theme kit: a long word, such as a web address, wraps in text modules and post content. A theme that already has the kit needs the new `base/text.css`.
- Theme kit: the button links of WooCommerce's classic templates are `inline-block`, as on Divi. In a block theme, they were not high enough. A theme that already has the kit needs the new `blocks/woocommerce.css` and `index.css`.

## [2.3.0] - 2027-01-01

### Added

- Theme kit: with the classic cart and checkout shortcodes, the cart, checkout and order confirmation pages use the template of the page, and notices have WooCommerce's classic markup. In a block theme, WooCommerce shows its block templates and block notices there. A store with the Cart and Checkout blocks does not change. A theme that already has the kit needs the new `WooCommerce.php` and `Kit.php`.

### Fixed

- The characters `<` and `>` in an HTML attribute stay encoded. A `>` in a `title` broke the tag on the page, because the WordPress content filters end a tag at the first `>`. Run `convert` again on content with this problem.
- A narrow Text or Search module with centred text, saved before Divi 3.0.74, is centred in its column, as on Divi.
- `convert`, `reset` and the site fixes do not run the save hooks of WPML. These hooks copied featured images, media and terms to the translations, and could change the content of translations.
- Step 5 of `cutover` turns the WooCommerce store notice on again when the switch to a block theme turned it off.
- Theme kit: images in separate paragraphs have 1em between them, also when no paragraph with text follows. A theme that already has the kit needs the new `blocks/image.css`.

## [2.2.4] - 2027-01-01

### Fixed

- A paragraph around the sections of a page adds no empty paragraph before or after them.
- An empty paragraph at the start of a module's text gives no block, as on Divi. This applies to every module with a text.

## [2.2.3] - 2026-12-31

### Fixed

- Paragraph tags in HTML comments, scripts and styles are text again. In 2.2.2, the text of a comment with a `</p>` could show on the page, a comment could add empty paragraphs, and a saved script could hold `<!--stray-->`. A closing tag in a script is written as `<\/p>`, so the HTML parser does not remove it. Run `convert` again on content converted with 2.2.2.
- A shortcode with an empty paragraph between its opening and closing tags stays in one block. In 2.2.2, it became several blocks.
- Empty inline elements between two modules give no empty paragraph.
- The columns of a specialty section keep the tablet and phone padding that the section sets on them.
- In a blog grid, the border of a card shows around the featured image also when the card has its own corners of 0.
- With `emptyParagraphs` set to `keep`, an empty paragraph with only a `big`, `label`, `time` or similar inline element stays.

## [2.2.2] - 2026-12-31

### Fixed

- With `emptyParagraphs` set to `keep`, an empty paragraph that takes space on the old site stays: one with an attribute, a comment, a script or an empty inline element, and one from a stray `</p>`. Only a plain `<p></p>`, which `wpautop()` removes, gives no block. Set `emptyParagraphs` to `drop` to leave them all out.
- A `</p>` at the start of a module's text and a `<p>` at its end are removed, as on Divi, so they add no empty line.
- In a blog grid with rounded cards, the border of the card shows around the featured image.
- The option check of `cutover` counts the plugin's own update check (`external_updates-divi-migration`) as a runtime option.

## [2.2.1] - 2026-12-31

### Fixed

- On phones, a padding or margin side without a phone value takes the tablet value, as on Divi. It took the desktop value.

## [2.2.0] - 2026-12-31

### Changed

- The note `filtered on save` names the HTML attributes that the filters removed, such as `attribute size of <span>`.

### Fixed

- A row with a side margin on desktop keeps its place and width. The section's layout set both side margins to `auto`.
- A negative side margin counts as 0 on a row with a side margin on desktop, with the note `side margin <value> set to 0`.
- In the page templates with a sidebar, a row with a side margin spans the content column. A theme that already has the kit needs the new `base/sidebar-layout.css`.
- A global row with its own width or a side margin gets the full width of its section, as other rows do.
- Tables with cell widths shrink to fit their column. The fixed layout of the Table block kept widths in pixels, so the table scrolled.
- The featured image of a blog post with rounded corners has round top corners, in a grid and in a list.

## [2.1.0] - 2026-12-31

### Changed

- `theme-kit` does not copy missing templates and template parts to a theme that already has the kit, so removed files do not come back. It lists them as `skipped`. The new `--templates` option copies them. `--woocommerce=classic` copies the WooCommerce templates when the theme has none of them.
- `convert` moves an old synced pattern of a global module to the trash when the module converts into other blocks. A pattern that was edited stays, and so does one that a post, post meta, an option or a file of an installed theme uses.
- Some Paragraph blocks of blurbs, calls to action, slides, team members and full-width headers have their attributes in another order: `textAlign` is before the other typography values. An empty `"style":[]` is not written. The blocks look the same, but a comparison of the markup shows the change.

### Fixed

- The note `filtered on save` does not show when the filters only change `<img />` to `<img>`.
- Cell widths of tables stay when the post author has no `edit_css` capability. A synced pattern that lost them gets them back in the next `convert` run.
- Headings in the text of calls to action, blurbs, slides, team members and full-width headers take the text alignment of the module. The report notes a list in centered or right-aligned text.
- A button with its own background and no text color gets the customizer's button text color. Without it, a Button module gets Divi's link color. Without color options, button text gets Divi's default `#2ea3f2`.
- A button whose icon always shows keeps Divi's padding for the icon.
- Text modules drop a line height of `1.7em` also when the site's body line height option differs, as Divi does. The value stays when a Global Preset sets the line height.
- Video URLs with HTML entities between their parameters are decoded.
- Gallery grids have Divi's space below the last row, on top of their own bottom padding, and gallery titles have Divi's space below them.
- Project titles in a blog list or grid have the blog's title sizes on phones. In a blog grid, they keep the bottom padding of the heading on desktops.
- A column without inner rows in a specialty section has Divi's top and bottom padding on desktops.
- Slider arrows are at the edge of the slider on phones.

## [2.0.0] - 2026-12-30

### Changed

- **Breaking for a theme with the kit:** the kit's theme.json values move from `settings.custom.diviCompat` to `settings.custom.kit`, and its CSS properties from `--wp--custom--divi-compat--*` to `--wp--custom--kit--*`. Rename the key in the theme's `theme.json`, and the properties in the theme's own CSS, when you copy the new kit files. The rename needs no change in a theme that keeps its old kit files, but newly converted content needs the new files for its module sizes, portfolio links, specialty rows and buttons with a percentage padding.
- Sliders on the Outstand Carousel get 48px chevron arrows, as in Divi.
- A paragraph with no content gives no block, unless it has an ID or a class, or is next to a caption box. A paragraph with a no-break space stays with `emptyParagraphs` set to `keep`.
- The note `filtered on save` names the tags, style properties and block custom CSS that the filters removed.
- The report notes a slider whose slides stack because no carousel block is active.

### Added

- Sizes of Divi's module customizer move to the theme. The blocks hold no customizer sizes: a module that takes one gets a class, such as `has-divi-cta-title-size`, the kit's new `blocks/module-sizes.css` styles it, and `theme-kit` prints the theme.json values. The report notes a customizer size that the kit does not style.
- The filterable portfolio gets a list of links to the project archive and the category archives, in place of Divi's filter buttons. The links and the projects share a Group. The kit's new `blocks/portfolio-filter.css` styles it.
- Cell widths of tables become custom CSS of the core Table block. The `width` attribute of a cell also becomes a style of the Flexible Table block.
- `npm run gallery` lists the pages with cases that did not convert, such as a slider that stacks because no carousel block is active. The gallery scripts also work with the `playwright` or `playwright-core` package.

### Fixed

- `rgb()` and `rgba()` colors stay when the post author may not save unfiltered HTML. They save as hex colors, because kses removes the other notation.
- `cutover` does not stop when the new theme lacks a widget area. It logs the widgets that WordPress moved to the inactive widgets, and a dry run lists the areas that hold widgets. A plugin that is active for the network stays active, with a warning, and loads in a dry run too.
- Specialty sections: the outer row has no padding, and the inner rows have Divi's padding by column type and no space between them.
- A row with Divi's default size and centre alignment gets no size of its own, `max_width="none"` gives no width limit, and a section ignores an inner width of `auto`.
- The top margin of an image in an alignment Group goes on the Group, so it collapses with the space above it, as in Divi.
- A Post Title module follows its `title_level`, and takes the title class and size only as an h1.
- Text modules keep no line height that equals Divi's default.
- Gallery grids without pagination convert only their first page of images, with a note when Divi picks the images at random. In a gallery grid, the title shows in bold on its own line above the caption, below the image.
- Calls to action have 20px above their button. A side image of a blurb without a width is 32px wide, 15px from the text.
- Italic, underlined and struck-through module text keeps its style. A button with its own background and no text color, in a module with a light layout, gets Divi's accent color as text color.
- The categories of portfolios and post type archives have no space above them on tablets and phones, and the grid rows have Divi's space there.
- A Bloom opt-in without a title, a message and an image gives no empty header.
- Theme kit: a percentage in a button's padding is a share of the Buttons block, the space below the content and the sidebar of the sidebar templates follows Divi, and an empty line separates the files in `index.bundle.css`.

## [1.14.4] - 2026-12-29

### Fixed

- The URL of an `[embed]` shortcode with several parameters keeps no HTML entity in the Embed block. The block had `&amp;` in its URL where the address has `&`.

## [1.14.3] - 2026-12-29

### Fixed

- YouTube and Vimeo videos in classic content get the 16:9 classes, as videos from Divi modules do. The player kept a fixed size before: smaller than the text column on a computer, and too tall on a phone. YouTube Shorts keep no classes, because they are portrait videos.
- Theme kit: an embed whose video is not available shows a link with no empty space above it. Add `blocks/embed.css` and its import in `index.css` to a kit that is already in a theme.

### Changed

- Skill: the cutover reference says that a post with a saved embed answer gives no warning.

## [1.14.2] - 2026-12-28

### Fixed

- `convert`, `fixes` and steps 8 and 13 of `cutover` list the post and the URL of each embed whose request failed while the posts were saved. The failure is no longer saved, so WordPress requests the embed again on the next page view. The page kept a plain link before, and the log said nothing.

## [1.14.1] - 2026-12-28

### Changed

- Skill: the header reference says that Divi adds the secondary menu to the end of the open phone menu, and shows how to build it with a navigation overlay part. The parity loop now compares the open phone menu on both sites.

## [1.14.0] - 2026-12-27

### Added

- Theme kit: the new `PageLinks` module redirects the old page links of a post list, such as `/blog/page/2/`, to the same page of the converted list. They showed the first page before. Run `theme-kit` again to get it, or copy `PageLinks.php` and add it to `Kit.php`.
- `site` has a `--skip-verification-tag` option, which leaves out head code that holds only the Google site verification tag.

### Changed

- `cleanup --dry-run` ends with exit code 1, and without a success message, when a real run would stop.

### Fixed

- `cutover` asks for no hand work when the integration code holds only the verification tag that step 10 copies.

## [1.13.1] - 2026-12-27

### Changed

- Sliders converted to the Outstand Carousel fade between slides in 0.7 seconds, as Divi's sliders do. They moved sideways before.
- Each converted slide with content has the class `is-divi-slide`.
- Theme kit: the text of a converted slide moves up and fades in when the slide shows, as on Divi. Visitors who prefer reduced motion see no movement. Convert the sliders again to get the fade and the movement.

### Fixed

- Theme kit: text is drawn antialiased, as on Divi. It looked bolder than on the Divi site on macOS.

## [1.13.0] - 2026-12-27

### Added

- `cleanup` stops before it deletes Divi data while posts still hold Divi shortcodes. `--allow-divi-content` skips the check.
- `cleanup` lists the items that it deletes before it asks for the site URL.
- `cutover` has a `--skip-convert-check` option, which skips the dry pass of the builder content in step 8 of a real run.
- `cutover` checks that `wp eval` works before it changes anything, when a step of the run needs it.
- `cutover --from` warns when the log directory holds no database export of an earlier run.
- `convert` notes each draft, private or trashed Divi Library item whose content is in a converted post.
- `theme-kit` writes `index.bundle.css`, one file with all the kit styles, for a theme without a build.
- Deleting the plugin removes its maintenance option and the update checker state. The content backups and the form map stay.

### Changed

- `gallery seed` needs `--allow-production` on a site whose environment type is `production`, which is also the WordPress default.
- `theme-kit` keeps the templates and template parts that a theme changed, also with `--force`. Delete a file to get the kit's copy.
- Commands that search posts load them in groups of 100, with far fewer database queries, and `reuse` needs less memory.
- Long runs free memory every 100 posts also with a persistent object cache that supports it.
- The maintenance option stays autoloaded, so front-end requests make no extra query for it.
- Theme kit: one query counts the comments of all listed posts, and the Post Excerpt block no longer builds an excerpt that the kit replaces.
- The update checker offers releases and tags only, never the code of the `main` branch.

### Fixed

- `cleanup --export` exports the site that the command runs on. With a WP-CLI alias, inside the folder of another WordPress site, it exported that other site and then deleted from the right one.
- The export of `cleanup` cannot go into the web root of a WordPress in a subfolder, is private from the start, and leaves no partial file when it fails.
- On a multisite network, `cleanup` keeps the folders that every site shares, such as `et-cache`.
- The maintenance page of `cutover` stays during a conversion pass that is longer than one hour.
- A post that was edited after an interrupted conversion keeps the edit. The next `convert` or `reset` used the older backup before.
- Module text stays when a text pattern fails on very large or unusual content. It was lost before.
- Theme kit: a Comments Count block with invalid text settings raises no PHP warning.

### Security

- A link with a disguised protocol, such as `{javascript:`, is removed. It became a working `javascript:` link before, when the post author can save unfiltered HTML. Search the content that earlier versions converted for `javascript:`, or convert it again.
- HTML before and after dynamic content goes through the filter for post content.
- A shortcode in an HTML attribute stays text. It could break out of the attribute before.
- A background image URL cannot add CSS to a Cover block.
- Form labels, options, placeholders and success messages are cleaned of unsafe HTML before they go to WS Form.
- The screen and the log of `cutover` show no line of the Divi integration code.

## [1.12.0] - 2026-12-27

### Added

- `cutover` shows visitors a maintenance page from step 5 to the end of step 8, while the new theme is active and the content is not converted. Visitors saw raw Divi shortcodes before. Administrators see the site. After a stop in these steps, the page stays for up to one hour.

### Changed

- Theme kit: from 480px to 980px, quarter and fifth columns next to each other sit two in a line, and sixth columns three in a line, as on Divi. They stacked before.
- Theme kit: `rowPadding` is 2% of the section below a 1350px viewport, as on Divi. It was 2% of the viewport, so rows in a narrow section were too high. A theme that has the kit already must copy the new value to its `theme.json` and `styles/row.json`.

### Fixed

- An image that its inline style centers (`display: block` with automatic side margins) converts to a centered Image block. It went to the left before.
- A `<span>` with a background color and no text color keeps the text color around it. The text became black before.
- `cutover` exports the database as utf8mb4. With `DB_CHARSET` set to `utf8`, each emoji became a question mark in the export.
- `reset` restores a post that the cutover's site fixes changed through `Cutover\Fixes`. It skipped the post as edited before. A cutover from an earlier version still needs `--force`.
- `Cutover\Fixes::update()` keeps the modified date of a post. It set the current time before.
- Contact forms and Bloom opt-ins become WS Form forms with WS Form 1.12.16, which has no `breakpoint_framework()` method. The Divi module stayed before. The widths of the fields are kept too.
- A cutover that runs again after a database restore uses the WS Form form that exists, also when the restore removed the option with the form IDs. It created a second form before. A form that an earlier version created is not found.

## [1.11.2] - 2026-12-26

### Fixed

- The email of a converted contact form has the visitor's address as Reply-To, from the last required email field, as on Divi. A form with no required email field has no Reply-To. A form that an earlier version created keeps its settings: set the reply address in WS Form, or delete the form and convert again.

## [1.11.1] - 2026-12-26

### Fixed

- The end-to-end test passes again for `[caption]` shortcodes. Fixture specs can state their markup in an `expected` key, and the caption specs do. The converter's output does not change.

## [1.11.0] - 2026-12-25

### Added

- `routes` has a classic feature for an image aligned left or right in a paragraph with text (`floated images`), so the test routes include a post with this shape.
- Theme kit: `img.alignleft` and `img.alignright` inside text float, with 15px at the inner side. A floated Image block keeps the full text width on narrow screens, and a quote after it keeps its own 20px. An image with no link that is not centred or floated sits on the text baseline.

### Changed

- Theme kit: slider dots have Divi's position, at the top of a text line that ends 20px above the bottom, and on phones 7px above 5% of the slider height. Dots that are not active have half opacity.

### Fixed

- An image in a paragraph inside a `<div>` keeps its paragraph in the Custom HTML block, so it has the paragraph's space around it. An image alone in a top-level `<div>` becomes an Image block with no space below it, and leaves no empty `<div>` unless the style of the `<div>` takes space or clears floats.
- A caption box inside a `<div>` splits the `<div>`. The last paragraph of the `<div>` now keeps no space below it.
- Theme kit: a paragraph before an image at the end of the text keeps its 1em of space. A captioned image that floats at the start of post content starts level with a quote after it.

## [1.10.2] - 2026-12-24

### Fixed

- A `[gallery]` shortcode leaves out attachments that are not images, such as PDFs, and images in the trash, as WordPress does.

## [1.10.1] - 2026-12-24

### Fixed

- An image in classic content with a width in percent keeps it as the block width.
- Theme kit: an image width in percent is a percent of the content width, also when the image is aligned or has a link. Text wraps next to an image aligned left or right.
- A `[gallery]` shortcode leaves out IDs that have no attachment, when at least one attachment exists. A shortcode with no size gets thumbnails at their own size, WordPress's default for it.
- Theme kit: a caption below an image outside text, such as in a gallery, keeps the text line height, so its lines do not overlap.

## [1.10.0] - 2026-12-23

### Added

- A Blog module on a site with WP-PageNavi active gets numbered page links, as Divi prints the plugin's links when `wp_pagenavi()` exists: the previous arrow, the page numbers and the next arrow, at the right. Theme kit: `blocks/query-pagination.css` gives these links (`is-divi-pagenavi`) Divi's line above them, 14px gray links and the accent color on the current page. Core cannot print WP-PageNavi's page count text, its first and last page links or its links to every tenth page.
- `CarouselData` has an optional `aspect_ratio` for the slides. The Outstand Carousel target writes it as the carousel's `aspectRatio`.
- Columns get the class `is-divi-column-<type>` with Divi's column type. An inner column of a specialty section takes Divi's type in the whole row, so a half column inside a 3/4 column is `is-divi-column-3-8`.
- Theme kit: the new `base/headings.css` gives headings in a 1/3, 2/5, 1/4, 1/5 or 1/6 column Divi's smaller sizes, from 26px for h1 to 15px for h6. A size that the heading block sets wins, and so do the kit's module title rules.
- The `theme-kit` command prints the slide title sizes for `settings.custom.diviCompat` (`slideTitleSize`, `slideTitleSizeTablet`, `slideTitleSizePhone`) when the Divi site's heading size is not the default. Divi sizes slide titles at 1.53 times the heading size.

### Fixed

- A toggle or accordion without a title color gets Divi's title colors: `#666` when closed and `#333` when open. A state color or a title color still wins.
- A post title module's meta row and its links get Divi's `#666` on the module's default light background.
- A gallery slider on the Outstand Carousel target gets slides with the aspect ratio of its first image, so that image fills the module width as on Divi.
- With classic menus, a menu module shows its own classic menu, also when the menu has no theme location, as Divi shows the module's menu by its ID. The Navigation block gets the class `divi-classic-menu-<term ID>`, and a menu with a location also keeps `__unstableLocation`. Theme kit: `Menus.php` fills a Navigation block with this class with the live items of that menu as it renders, so later menu changes show. The class wins over the location, and a class that names no menu falls back to the location.
- The gallery run (`tests/gallery/run.js`) converts the gallery pages with `--include-classic-editor-types`, so they also convert when the classic editor is on for pages. It runs `convert` as the first administrator, or as the user in the new `--user` option, so WS Form can create the contact forms. It stops when the target has no gallery pages or when `convert` converts none of them, and the restore step skips the pages that have no backup and lists them.
- The gallery run's seed line counts only gallery items, and names the kinds that the seed skipped.
- Headings in a module on a dark background layout stay white when the theme sets a heading color, also when the module sets its own text color. The text, blurb, call to action, counter, number counter, testimonial, team member and full-width header modules and the slides get the class `has-divi-dark-layout`. On the modules, a tablet or phone layout adds `has-divi-<layout>-layout-tablet` or `-mobile`. A color that the heading block sets still wins.
- Theme kit: slide titles read `slideTitleSize`, `slideTitleSizeTablet` and `slideTitleSizePhone`, and keep Divi's 46px when the values are not set. An h1 or h3 slide title keeps its size in a narrow column.
- Blog module grids get the class `is-divi-blog-grid`, and the theme kit gives their h2 post titles Divi's 18px, and 16px at 479px and below, also in a narrow column. A title of another level keeps the theme's size for its level.
- When the Divi site's heading size option is not the default, Blog grid post titles get Divi's customizer size of 0.6 times that size, and Portfolio and Filterable Portfolio grid titles 0.53 times that size, per viewport. Divi's rules select only h2, so a title of another level keeps the theme's size for its level, and the theme kit's 18px for project titles also applies only to h2. A title size that the module sets still wins.
- Blog module list h2 post titles get Divi's 18px at 767px and below and 16px at 479px and below. The theme kit gives these sizes to the titles of a full-width post list (`is-divi-post-list`).
- When the Divi site's heading size option is not the default, Blog list post titles in a 1/3 or 1/4 column get Divi's customizer size of 0.6 times that size, per viewport, as grid titles do. A title size that the module sets still wins.
- Post title module titles get the class `is-divi-post-title`, and the theme kit gives them Divi's 26px, 18px at 767px and below, and 18px in a 1/3, 2/5, 1/4, 1/5 or 1/6 column. When the Divi site's heading size option is not the default, a title outside these columns gets that size at every width. A title size that the module sets still wins.
- Blog post titles keep the theme's heading padding down to 480px and have no bottom padding at 479px and below, as on Divi. The theme kit removes the padding for h2 list and grid titles.
- The Blog and Post Title meta lines print the text that Divi prints, from one shared builder (`Rules\PostMeta`): Divi's "by" text and the author link, the date in the module's date format (`meta_date` or `date_format`, Divi's default `M j, Y`), the categories and the comments count, with "|" between the items. The meta group gets the class `is-divi-post-meta`, and the theme kit (`blocks/post-meta.css`) shows its blocks inline as one line of text. The separator before the categories and the comments count goes in those blocks, so it shows only when they print. When only the categories come before the comments count, the separator shows only for a post with categories.
- Divi's front-end strings ("by %s", "by" and the comments texts) come from Divi's own `et_builder` translation in the site locale. The new `DiviText` class uses the loaded domain, or loads Divi's file when another theme is active: `et_builder-<locale>.mo` in the themes folder of the WordPress language folder, then `<locale>.mo` in `includes/builder/languages` of the Divi or Extra theme. Without a file, the strings stay in English, as on Divi. The gettext filters apply.
- A Blog module with `show_comments` on gets the comments count after a "|", with Divi's translated "%s Comment" and "%s Comments" texts, and the Post Title module's comments count gets Divi's "0 comments", "1 comment" and "% comments" texts and a link to the comment form. The converter writes a Comments Count block with the texts in its `metadata.diviComments`. Theme kit: the new `CommentCounts.php` prints the text for the post's number of comments, and hides the Post Title count of a post with no comments that takes no comments or pings, as Divi does.
- Theme kit: `CommentCounts.php` counts comments as the Divi theme does. On the front end and in AJAX requests, a `get_comments_number` filter at priority 0 returns the number of approved comments without pingbacks and trackbacks, as a numeric string. The Comments Count blocks, the Comments Title block, `comments_number()` and the later `get_comments_number` filters use this number. The admin screens keep core's number, as on Divi. A theme that leaves `CommentCounts` out of `Kit::register()` keeps core's number and texts.
- A contact form without fields gets Divi's default labels, button text and success message from `DiviText`, so they are translated also when Divi is not the active theme during the conversion.
- The `languages/divi-migration.pot` file lists the current strings.
- Gallery check: an inline container, such as a block that the theme kit shows inline in a meta line, is part of the text run of the box around it, and has no run of its own.
- Gallery check: loose text that is all of its container's content takes the container's margins, as a paragraph does, so a converted meta line pairs with Divi's meta paragraph.
- Gallery check: the probe measures loose text, such as the text next to an image in a caption box, by its line boxes: the number of lines times the line height. A text node and a paragraph with the same text now have the same height, also when the glyph boxes of the lines overlap.

## [1.9.3] - 2026-12-23

### Fixed

- A Divi video with a YouTube `/embed/<id>?list=<list>` source keeps the playlist: it converts to `https://www.youtube.com/watch?v=<id>&list=<list>`, with the start time when the source has one. It dropped the playlist before. When a playlist is present, YouTube's oEmbed response can omit the start time, so the player can start at the beginning. Props [@trailwww-cell](https://github.com/trailwww-cell) ([#23](https://github.com/s3rgiosan/divi-migration/pull/23)).

## [1.9.2] - 2026-12-23

### Changed

- `analyze --coverage --map` lists a contact form's settings when the map's `targets.form` names the form target, also when the form plugin is not active yet. `routes --map` reads the same report, so its picks and gaps include these settings. A run on the imported production site lists the same contact form rows as the migrated copy. `convert` still keeps the contact form as a fallback when the form plugin is not active.

### Fixed

- Theme kit: a quote keeps Divi's 20px above and 30px below it in flow and constrained layouts, also as the first or the last block. A theme overrides the margins in CSS with the same selectors. In these layouts, a `core/quote` margin from `theme.json` or Global Styles no longer applies.
- Theme kit: a full-width post list (`is-divi-post-list`) has Divi's 60px below the last post, and 42px at 1100px and below.

## [1.9.1] - 2026-12-23

### Fixed

- A `[caption]` shortcode inside a table cell or a list item stays there in every supported WordPress version, also on its own line, so the table or list stays whole. On WordPress 7.1, and on its own line on 7.2, it split the table or list.

## [1.9.0] - 2026-12-23

### Added

- The map key `excerpts` set to `divi` makes `convert` write Divi's archive excerpt (`truncate_post( 270 )`) into the empty excerpt of each converted post and page, with the modified date kept. A builder post takes Divi's excerpt cache. A manual excerpt stays, products are not touched, and a dry run writes nothing. The notes name a post that gets no excerpt, a line after the table counts the excerpts, and `reset` removes them. Straight quotes and a `...` before the end that Divi left untexturized are stored as character references, so the page shows them as Divi does. A copy of each written excerpt goes in the `_divi_list_excerpt` post meta, which `cleanup` keeps.
- The map key `pageTemplates` sets the page template per kind (`page` or `single`) and Divi page layout, or `default` for the theme's own template, after the stock decision. The convert note names the map. The map loader rejects an unknown kind, layout or template.
- `analyze` warns when the active child theme has `single.php`, `single-post.php`, `page.php` or `single-<type>.php`, and points to `pageTemplates`.
- Theme kit: quotes get Divi's margin, 5px accent line and 20px inner space, with the new `accentColor` value in `theme.json`. A standalone image has 1em below it when a paragraph follows, and a floated image without a caption has 15px at its inner side. An archive, blog or search template can give its post template the class `is-divi-post-list` to get Divi's 42px between posts from 981px to 1100px.
- The migration map accepts an `accepted` list of coverage losses: `{ "module", "family", "variant", "reason" }` entries, where `variant` is optional and `family` may be `*`. `analyze --coverage --map` marks the matching `ignored` and `no-rule` rows `accepted`, with the reason in the note, sorts them with the decided rows and counts them in the totals. A run on a server reads the decisions from the map. The Ready for a full run list in the skill says so.
- A cutover dry run ends with a table check next to the option check. It lists the tables with the site prefix before and after the run and warns with the names of the tables added or removed. With `--preview-plugins` the warning says that the preview plugins can install themselves on load.
- An image or full-width image with a Divi box shadow (`box_shadow_style` `preset1` to `preset5`, and the custom lengths, color and position) gets the Image block shadow (`style.shadow`), with Divi's values per style. Core puts the shadow on the `img` element, where an inner shadow does not show, so an inner shadow (`preset6`, `preset7` or position `inner`) gets the note `not converted: inner box shadow`.
- A menu or full-width menu with an active link color (`active_link_color`) gets the classes `has-divi-current-link-color` and `divi-current-link-color-<value>` (a palette slug or the hex digits). The theme kit's `Menus` module sets the color as the `--divi-current-link-color` custom property, and `navigation.css` colors the links of the current menu item with it. A class stays for every author, also without `edit_css`.

### Changed

- The theme kit's `Excerpts` module shows a post's stored excerpt as it is, without a cut, so the excerpt that `convert` writes with the map's `excerpts` set to `divi` shows. A final `...` stays three dots. A post without an excerpt still gets the 270-character excerpt.
- The theme kit's `Excerpts` module gives the Yoast SEO Open Graph and Twitter descriptions and the feed WordPress's 55-word excerpt of the content while a post has the excerpt that `convert` wrote, as the Divi site does. An excerpt that an editor changed is used everywhere.

### Fixed

- Theme kit: the caption of a caption box has the line height of the text around it in pixels, as on Divi. With a unitless line height in the theme, the 12px caption had shorter lines.
- The gallery diff writes `(no text)` on a `found` row for an empty heading, paragraph, link or list item.
- The gallery diff reports a part's difference on the root only when the root has the same difference within the tolerance. It compared the exact values before, so a rounded inherited value showed on the part too.
- The gallery diff pairs parts by their text before their order. A caption in a `figcaption` pairs with a `wp-caption-text` paragraph, and text outside elements pairs with a paragraph, so a different number of elements no longer shifts the later rows. The probe records figure captions and text outside elements as text parts, and eight text parts per case.
- The gallery case `dmg-text-caption-attribute` is the last text case, so its floated caption box no longer moves the cases after it.
- The theme kit's `theme.json` fragment gives buttons Divi's `1.7em` line height, which Divi forces on every button, custom buttons too. A theme's own button line height in `theme.json` still wins. Merge the fragment again to get it.
- A narrower column alone in its row keeps Divi's width for its column type and the row's gutter width from 981px up, at the row's left edge, and is full width at 980px and below. It converts to a Columns block with one column, as the columns of a full row do.
- A slide button has Divi's 20px space above it, for every carousel target.
- A slide image stacked above the text, in a narrow column or on phones, sits above the text box's top padding, as in Divi. The title, text and button of a slide with an image sit in a Group with the class `is-divi-slide-text`, which holds the top and bottom padding.
- The modules of a column alone in its row count as in a column of its type, so the slide, team member, grid and map rules that depend on the column type apply. A team member in a full-width column inside a narrow column puts its image above the text, as Divi does.
- A slide title gets Divi's default size and weight at each width and in each column width: the heading gets the class `is-divi-slide-title`, with a column class in narrow columns, and the theme kit's new `blocks/slide.css` sets the sizes. A slide with a `button_link` links its title, as Divi does. Slide text is 13px on tablets with Divi's default body size, except in a column of 1/2 or less.
- A slide image sits beside the slide text, as Divi lays it out: at the left of the slide, centered or at the bottom (`alignment`), with the text at the right and left-aligned. In a narrow column the image sits above the text on desktops, and phones hide it unless the slider shows images on phones (`show_image_video_mobile`). The slide gets classes for the layout and the theme kit's `blocks/slide.css` places the image, for the Outstand Carousel and core-cover targets. The image is on the left in right-to-left languages too. With a Divi content width other than 1080px, the slide gets the class `is-divi-slide-image-capped`, which keeps the image inside that width.
- A slide converted with the `core-cover` target is as tall as Divi's slide. The group of Cover blocks gets the class `is-divi-slider`, and the theme kit's `blocks/carousel.css` removes core's 430px cover height and makes every slide as tall as the tallest one, as Divi does. The slides still show one below the other.
- The Blog module's full-width list has 42px between posts from 981px to 1100px, as Divi has. The post template gets the class `is-divi-post-list`, and the theme kit sets the space.
- `convert` sets no page template, and writes no note, on a post type without pages of its own, such as Divi Library items and Theme Builder layouts.
- The last line of a cutover dry run no longer says that the command changed nothing when the option check or the table check found changes.
- A `[caption]` shortcode with a width and a caption converts to an Image block with the `wp-caption` class, and the theme kit's `blocks/image.css` draws Divi's caption box around it: a grey background, a 1px border, 8px padding and a 12px caption. The image showed without the box before.
- A code module with a single shortcode converts to a Shortcode block in a Group. When the shortcode printed nothing, the module had no element, so the module before it lost the space below it.
- A stacked column in a row with its own width (a row Group around a Columns block) keeps 30px below it when the columns after it are hidden on that viewport. The theme kit's `blocks/columns.css` matched only a Columns block with the row class.
- A `[caption]` shortcode keeps the classes of its image, or of the link around the image, on that element. The figure got them as custom classes before.
- A `[caption]` shortcode with a `caption` attribute takes its caption from the attribute, as WordPress does. The converter read only the text after the image before.
- A `[caption]` shortcode with a `caption` attribute keeps the text before and after its image, as WordPress prints the whole shortcode content. With the caption box, the box is a Group with the `wp-caption` classes that holds the content, the image and a `wp-caption-text` paragraph, and the theme kit's `blocks/image.css` styles it as the image box. The converter dropped the text before.
- A `[caption]` shortcode's `class` attribute goes to the caption box, as WordPress prints it.
- A `[caption]` shortcode keeps the text that shares an element with its image, such as a `<span>` around the text and the image. The element splits at the image, and the text before and after the image stays on its side. The converter dropped that text before.
- A `[caption]` shortcode with block elements in it, such as the paragraphs `wpautop()` adds around its parts, converts as WordPress renders it. The caption is the text up to the end of the first paragraph after the image, and the other paragraphs stay as paragraphs in the caption box, which becomes a Group. An empty paragraph that a stray `</p>` makes stays when it adds space. The shortcode text stayed in paragraphs before. On WordPress 7.2, a shortcode inside a table cell or a list item stays there, so the table or list stays whole.
- A `[caption]` shortcode without a width shows the image with no caption, as WordPress prints it. The caption text becomes a paragraph after the image, with the note `not shown on Divi: caption of a caption shortcode without a width`.
- Text before the image in a `[caption]` shortcode without a `caption` attribute becomes blocks before the image, with the note `not shown on Divi: text before the caption image`, as WordPress does not print it. It was part of the caption before.
- The caption box of a `[caption]` shortcode is the shortcode width plus 10px wide, as WordPress prints it. The Image block gets the shortcode width less 8px, and the box fits it. The box took the width of the image file before.
- A caption box in a text module paragraph gets the empty paragraphs a browser makes around it: one before the box when the shortcode starts the paragraph, and one after it when the shortcode ends the paragraph. The empty paragraph before the box adds Divi's 1em of space above it. The map's `emptyParagraphs: drop` leaves them out.
- Classic content converts after `shortcode_unautop()`, as WordPress displays it, so a shortcode on its own line is not in a paragraph. A caption box there gets no empty paragraphs.
- Theme kit: the caption box keeps the shortcode width plus 10px, up to 96%, when it floats in a narrow column or its caption is longer than the image is wide. The 30px side margin of a floated box made it narrower, and a long caption made it wider.
- An empty code module converts to an empty Group, as Divi prints its element too. The module before it keeps the space below it. The empty module converted to nothing before.
- A slide without its own `background_enable_image` takes the slider's value, as in Divi, so a slider's `off` hides that slide's background image. A slide that sets the switch keeps its own value.
- A slide takes every background setting that Divi passes from the slider: color, gradient, image, size, position, repeat, blend, parallax and video, per viewport and on hover. A setting passes when the slide's value is empty or the slide's default and the slider's value is neither, so a slide's `background_size="cover"` gives way to the slider's `contain`. The slider's background rows are `handled` or `noted`, and a slide's background video is noted.
- A global module whose Library item has no `_et_pb_excluded_global_options` meta takes the Library item's content only when the page module's `saved_tabs` holds `general` or is `all`, as Divi renders it. Before, an empty `saved_tabs` took the Library content. A global section without the meta also took the Library content in every case. The synced pattern still holds the Library item's content.
- A global row inside a specialty section converts from the Library row, read as an inner row with inner columns, as Divi renders it. It converted from the page copy before.
- `analyze --coverage` counts a global module as Divi renders it: the Library item's settings and content, and the page's own value of each setting that the item leaves out of the sync or does not set. It counted the page copy before. The settings that a Library item leaves out of the sync give no use on the item's own module only, also on a section or row, and no longer on the modules inside it.
- `analyze --coverage` counts a slider's `background_enable_image` only when it hides an image: the slider's own background image, or that of a slide without its own switch value. A row's `title_text` is builder meta, and the `title_text` of a section, row or column gives no use, because Divi does not read it.
- `analyze --coverage` counts fewer values that Divi does not render: an accordion item's `open`, a slide's `sticky_transition`, a slider's `background_enable_color`, the old builder's `*_font_select` helpers, a tablet or phone gradient value while the gradient is off on that viewport, the icon size switch without an icon size, a video's play icon and overlay settings without an overlay image, a blog's date format with the date hidden, a sticky transition without a sticky option, the old border settings and the old slider and sidebar names on modules saved after Divi's migrations, and the settings that a global module's Library item leaves out of the sync. It also knows more Divi defaults: a section's inner shadow, the background switches, the sticky transition, the testimonial, sidebar, menu and slider defaults, and the A/B test bounce rate limit.
- A slide without a background color setting, on a slider without one, gets the theme's accent color, as in Divi. A slide's own background value counts as the slide's default, and gives way to the slider's, only when it matches the default exactly, case included, as in Divi.
- With the `outstand-carousel` target, a slide keeps its tablet, phone and hover background color, its tablet and phone background image, size, position and repeat, and its parallax as a fixed image, and takes the slider's values when it has none. The `core-cover` target keeps the desktop background only, and the coverage report says so.
- `analyze --coverage` counts a slide's settings with the background settings it takes from its slider, as the converter merges them. A slide's tablet, phone or hover value now counts when the slider's `background_last_edited` or `background__hover_enabled` turns it on.

## [1.8.1] - 2026-12-22

### Fixed

- A Divi video with a YouTube `/embed/videoseries?list=<id>` source converts to the playlist URL `https://www.youtube.com/playlist?list=<id>`. It converted to `watch?v=videoseries` before. Props [@trailwww-cell](https://github.com/trailwww-cell) ([#20](https://github.com/s3rgiosan/divi-migration/pull/20)).

## [1.8.0] - 2026-12-22

### Added

- `npm run lint:css` lints `kit/css/**/*.css` with the `@wordpress/stylelint-config/scss-stylistic` rules that `@wordpress/scripts` uses, and the Lint workflow runs it.

### Changed

- `package.json` requires Node `^22.22.2 || ^24.15.0 || >=26.0.0`, the range that stylelint 18 and `@wordpress/stylelint-config` 28 support.

### Fixed

- The kit CSS passes the `@wordpress/scripts` stylelint rules: the rules after an `@media` line in `gallery.css` and `post-template.css` follow an empty line, and the form fields in `post-comments-form.css` use `line-height: 1`.

## [1.7.0] - 2026-12-22

### Added

- `npm run gallery` (`tests/gallery/run.js`) runs the whole module gallery check in one command: it seeds and captures the Divi site, converts and captures the gallery pages on the converted copy, and prints the differences per module case, width, element and property. On one site, `--theme` names the block theme; the command restores the gallery pages and the Divi theme at the end.
- The map key `woocommerce` (`classic` or `blocks`) and `theme-kit --woocommerce=<classic|blocks>` choose between WooCommerce's classic and block templates and pages. `classic`, the default, keeps the cart, checkout and account shortcodes, and `theme-kit` writes theme templates for the shop, products, product categories, tags and attributes, and product search with the `woocommerce/legacy-template` block, so WooCommerce's classic templates render. With `blocks`, `convert` replaces a cart or checkout shortcode that stands alone with the Cart or Checkout block that WooCommerce writes for a new store, and puts the account shortcode in a Shortcode block, as WooCommerce does; `theme-kit` writes no template, so WooCommerce's block templates render, and names the theme templates that still hold the legacy block. `theme-kit --map` reads the map's value and stops when `--woocommerce` differs. WooCommerce templates the theme already has stay, also with `--force`, and the command never touches the theme's `woocommerce/` overrides. `analyze --coverage` lists the three shortcodes as `handled`, with the mode in the note.
- Gallery cases for a full-width header with right-aligned text and a header image, a header with an overlay color over a gradient over the image, a text module paragraph that holds only an image, a stack of modules in a 1/3 column and in a 1/4 column with gutter width 2, a toggle and an accordion with long titles, and video modules with an empty tablet source and an empty phone source.

### Changed

- `analyze --coverage` lists a bracketed name that no code registers as a shortcode with the status `text`, since the page shows it as text. `no-rule` now lists only shortcodes that run, and the count of posts without a rule leaves these names out.

### Fixed

- A paragraph that holds only an image, alone or in a link, gives an Image block and no empty Paragraph block after it.
- A converted blog, portfolio, filterable portfolio or post type archive that includes a category or term also lists its child terms, so the Query Loop shows the posts of child terms as Divi does. Without the taxonomy, the children come from the term parents in the database.
- A full-width header with right-aligned text and a header image keeps the content first and reverses the row, so the image shows first side by side and the content comes first when the columns stack, as in Divi.
- A full-width header with an overlay color and a gradient that overlays the background image shows both: the Cover gradient layers the overlay color over the gradient.
- The kit's page templates give the page title 20px below it, as Divi's `.main_title` does.
- The kit's comment form makes the name, e-mail and site fields full width at 767px and below, as in Divi.
- The text and image columns of a full-width header stay side by side down to 768px and stack at 767px, as in Divi: they get the kit class `is-divi-header-columns`, which the kit's 980px stacking rule leaves out and which overrides core's stacking from 768px to 781px.
- `site` no longer asks for `--theme` when it was given and the theme assigns no menu to a location: the warning says so. Without `--theme`, the warning names the theme it read.
- The kit spaces the modules of a column at one of Divi's grid widths as Divi does on desktops: a percentage of the column width per column type and gutter width, taken from Divi's stylesheet, so the space follows the row's width and gutter, also in a section with side padding or a row with its own gutter width. Gutter width 1 gives no space at any width. `moduleGap` still sets the space in one-column rows, full-width columns, inner rows and other column widths.
- The kit keeps 50px on the right of each accordion and toggle title for its icon, as Divi does, so the title text wraps at the same width. The icon sits in that space at the right edge, on the Outstand Accordion and the core Accordion.
- A video module follows its tablet and phone sources: each source shows only on its viewports, and the video is hidden on a viewport where Divi shows none, such as a tablet with an empty source.
- A blog grid card has 30px below its image, as Divi's collapsed image margins give, and the grid rows are Divi's 16.21% of a column apart on tablets.
- An image in a heading, alone or in a link, stays inline in the heading, as Divi shows it. The raw handler wrapped it in a figure inside the heading, and the figure's bottom margin added space below the image.
- A site fix saves through `Cutover\Fixes::update()` with the content filters of the post author, as `convert` does, so kses no longer strips a fix's markup when WP-CLI runs without `--user`.

## [1.6.0] - 2026-12-21

### Added

- The converter applies Divi's settings migrations to content saved with older Divi versions, as Divi does before it renders: the old row and specialty section width (`use_custom_width`, `custom_width_px`, `custom_width_percent`, `width_unit`, `make_fullwidth`) becomes a row width, the column settings that an old row keeps per column (`bg_img_2`, `padding_top_1`, `parallax_1`) move to the columns, with the hover color under the column's `background__hover_enabled` switch, an old transparent section has no background color, and old image settings (`sticky`, `always_center_on_mobile`) become the bottom space and the tablet alignment.
- The inner width of a specialty section (`inner_width`, `inner_max_width`, `inner_module_alignment`, per viewport) sizes its columns as a row width.
- An image with another alignment on tablets or phones sits in a flex Group that places it per viewport.
- An image without bottom space (`show_bottom_space`) has no bottom margin, and the tablet and phone values give 30px or no bottom margin, as in Divi.
- A parallax background image is fixed to the viewport, covers the block and sits at the top centre. Coverage marks the parallax method partial, because Divi's default method moves the image with a script.
- The custom CSS of a section, a row, a column or a module (`custom_css_main_element`, `custom_css_before`, `custom_css_after`) becomes the block's custom CSS. The custom CSS of a module part, such as a title, is noted.
- The theme kit's `ColumnBackground` module lets the Column block show a background image.
- Theme kit page templates (page with title, page and post with left or right sidebar, post without sidebar, full-width post), sidebar, post header and comments parts, and the sidebar layout stylesheet.
- `convert` sets the page template from Divi's page layout setting, backs up the original template, and notes the page settings it does not convert; `reset` restores the template.
- A module link (`link_option_url`) makes the whole module clickable: the converter adds a link paragraph at the end of the module's Group, named after the module's first heading or the link's host, and the kit's `blocks/module-link.css` stretches it over the module. The team member module uses it too, in place of links on the name and the image. A module that converts to a Cover gets a new Group around the Cover for the link, and a single wide or full-width block passes its alignment to that Group.
- Text shadows (`*_text_shadow_*`) convert into the kit classes `has-divi-text-shadow-preset1` to `preset5`, with the color and changed lengths in the block's custom CSS. The kit's `base/text-shadow.css` holds the shadows, and puts a button's shadow on its link, so the em lengths use the button text size. This covers text module headings and text, buttons, call to action, blurb, slide and full-width header texts.
- Text module headings take their own text alignment per viewport (`header_text_align`, `header_2_text_align` and so on).
- A dark button (`background_layout="dark"`) gets the kit class `has-divi-dark-layout`: white text and Divi's lighter hover background.
- Slides convert their text overlay (`use_text_overlay`) into a Group with the overlay color, padding and corner radius, and their background overlay (`use_bg_overlay`) into the Cover overlay with the core-cover target. A slide takes the slider's overlay and background image settings when it has none. Arrow and dot colors come from the first slide.
- The blog module converts the meta font settings, the title level, the card shadow of older content and the border of posts in the list layout.
- A toggle saved before Divi 3.0.87 takes its border from the older border settings.
- Button hover values of content saved before Divi 3.16 (`button_*_hover`) convert.
- The Post Type Archive module of the Custom Modules for Divi plugin (`post_type_archive`) converts into a Query Loop of the module's post type, laid out like the portfolio: a grid with Divi's posts per row and 400 by 284 images, or a list, with the featured image, the title, the terms of each included taxonomy and the pagination. The included terms filter the query. The parser now reads the module as a module, so `analyze --coverage` lists its settings and `shortcodes` and `reuse` leave it out. The report notes a post type that the site does not register, a taxonomy setting without terms, the overlay settings, and the module's actions and image size filters when code hooks into them. The kit gives the titles Divi's portfolio sizes.
- `markup --widget-area` converts a Widgetify Divi Layouts widget into the blocks of its Divi Library layout, with the same map as the rest of the area, and warns when the layout is missing or empty.
- `wp divi-migration routes` picks few test routes for the parity checks: published posts that together show every module type, every setting family and variant with a use that changes the page, every page setting and shortcode, every post type with classic content and every classic feature (images, captions, galleries, embeds, lists, tables, headings, quotes, shortcodes). A Theme Builder layout counts at the URL where its template applies. The route with the most new families comes first, then the one with fewer modules, then the most recent. The table lists the families each route adds, then the families without a route with the posts that hold them, such as drafts and Library items. `--max` caps the routes, `--gaps` prints only the families without a route, and `--format=paths` prints a `routes.txt` file.
- The skill's `references/parity.md` has a "Test routes" section, and the "Ready for a full run" checklist names `wp divi-migration routes`.
- The skill has a `version` field in its front matter, and its manifest version follows the plugin version. A test fails when `SKILL.md`, the skill manifest, `package.json` and `plugin.php` have different versions, so a release bump includes the skill. The skill prints its version at the start of a run report.

### Changed

- In a row without equal column heights (`make_equal`), a column with a background, a border, a shadow or custom CSS is aligned to the top, so it is as tall as its content, as in Divi.
- A row that sets only its width or only its maximum width keeps Divi's default of the other (80% wide, at most the site's content width), so a 750px row is `min(80%, 750px)` wide. The specialty inner width does the same.
- A right-aligned image sits at the right of a flex Group, and a left-aligned image has no alignment, so neither floats beside the next blocks. An image module with a width sits on the side of its alignment, and on the left without one, as in Divi.
- Coverage marks `_et_pb_page_layout` handled, `_et_pb_product_page_layout` partial, and `_et_pb_post_hide_nav` and `_et_pb_show_title` noted; page setting notes keep their value counts.
- Coverage counts `_et_pb_show_title` only when it hides the title, the old row width settings only when they apply, and the parallax method only with a parallax image.
- The report notes entrance animations (`not converted: entrance animation`), the custom CSS of module parts and CSS filters on every module. Entrance animations are an accepted loss.
- The report notes changed button icons, image hover overlays, the testimonial quote icon style, job title and company fonts, and the slide image alignment, gradients, blend modes and parallax.
- The version warning depends on the installed Divi version only. With Divi 4.9.11 installed, content with an older or newer `_builder_version` gives no warning. Divi 5 content still warns.
- A shortcode that wraps top-level sections is dropped, and the report notes it, as for a shortcode that wraps modules in a section, row or column. Its closing tag no longer stays as visible text.

### Fixed

- The background color hover of a module now applies: Divi turns it on with `background__hover_enabled`.
- Hover styles of blocks other than buttons now render: the converter writes them in the block's custom CSS as an `&:hover` rule, because WordPress renders `style[':hover']` for buttons and navigation links only.
- The blog module's border goes on each grid card, as in Divi, and no longer on the Query block.
- The buttons of a call to action, a slide and a full-width header on a dark background get white text and the lighter hover background.
- A heading with its own class in a text module keeps that class and gets the text shadow class: applied class names and custom CSS now join the block's own.
- A dry run of `wp divi-migration cutover` now shows the result of the real run. Its converter passes and its site fixes run in processes that see the site as the real run leaves it: the new theme loads, Classic Editor does not (Bloom neither for step 13), and the pages read the template of step 7. The database does not change. By default the preview does not load the plugins of step 3, and the log names them, because a plugin can install itself on load; `--preview-plugins` loads them, for a copy or for production plugins that do not install on load, and then the converter counts match a real run on the same database.
- Step 13 of a cutover dry run runs `wp divi-migration fixes --dry-run --preview` and lists each change that the fixes would make. Fixes get a `Cutover\Fixes` object as the second argument of the `s3s_divi_migration_cutover_fixes` action: `content()` returns the content that step 8 would save, and `update()` records each change and saves it only in a real run.
- A cutover dry run ends with an option check that names each option added, removed or changed during the run. Transients, `cron`, `rewrite_rules`, `action_scheduler_lock_*` and `woocommerce_tracker_*` are not counted, because WordPress and WooCommerce write them on ordinary requests and cron runs. The `runtime_options` site value adds more patterns. The check also runs when the dry run stops on a failed step.
- A `width` or `height` of `undefined`, `null` or `NaN` on an image in text content is removed, so the converted markup has no invalid size.
- A row saved with Divi 3.25 or later no longer gives its columns the padding of its old per-column settings (`padding_top_1`), because Divi ignores them. Specialty sections keep that padding.
- The gallery's old row cases (`dmg-row-old-*`) are saved with Divi 3.0.47, so Divi and the converter both run the settings migrations on them. The probe moves the mouse away and clears the focus before it measures a page, so no hover or focus state changes a capture.

## [1.5.0] - 2026-12-21

### Added

- The gallery module (`et_pb_gallery`) converts into a Gallery block with the module's images in their order, as many per row as Divi shows for the column, cropped to Divi's landscape (400 by 284) or portrait (400 by 516) shape, with their captions and the lightbox. A random order stays random. The slider layout becomes a carousel of the carousel target, one image per slide; with the `core-cover` target it stays a one-column Gallery, and the report notes it. The report also notes the pagination, the image titles, the overlay settings and the IDs that are not images.
- The search module (`et_pb_search`) converts into a Search block with the button inside the field, Divi's gray button and border, and the placeholder. Excluded pages make it search posts only, and excluded categories leave the search results. The report notes a search of pages only, which a search form cannot do, and the placeholder color.
- The social media follow module (`et_pb_social_media_follow`) converts into Social Icons with one icon per network, in the networks' colors, opening in a new tab unless the module says otherwise. Twitter uses the X icon and RSS the feed icon. The report notes Google+, MySpace and Skype links, unknown networks, colors that differ per network, icon sizes set per network, and the follow button.
- The portfolio and filterable portfolio modules (`et_pb_portfolio`, `et_pb_filterable_portfolio`) convert into a Query Loop of Divi's projects, as a grid with Divi's projects per row and 400 by 284 images, or as a list, with the featured image, the title, the project categories and the pagination. Included categories filter the query. The report notes that the site must register the `project` post type and the `project_category` taxonomy once Divi is gone, and the filterable portfolio's category buttons.
- The map and full-width map modules (`et_pb_map`, `et_pb_fullwidth_map`) convert into an OpenStreetMap map: an iframe in a Custom HTML block, in a Group with Divi's map height per viewport. The map shows the area that Divi shows at the module's center and zoom, with a marker on the first pin. The report notes other pins, pin titles and text, the map controls and the grayscale filter. The iframe stays only when the post author has the `unfiltered_html` capability.
- `wp divi-migration theme-kit <theme-dir> --namespace=<namespace>` copies the Divi compatibility kit into a block theme: PHP modules, stylesheets and the `section`, `section-fullwidth`, `row`, `row-inner` and `text` style variation partials. The PHP files get the namespace `<namespace>\DiviCompat`, the theme's text domain and its hook prefix, so the theme does not need the plugin at runtime. `--dry-run` lists the files, and the command writes nothing when a file exists with other contents, unless `--force` is passed. It prints the lines that the theme must add and the theme.json fragment to merge.
- The kit (`kit/` in the plugin) reproduces Divi 4.9.11's defaults on the converted blocks: section, row and module spacing per viewport, text and list spacing, stacked columns at 980px, the Image block line height, the menu button up to 980px, the comment form, toggle titles and slider controls. Its PHP modules register Divi's post image crops with a fallback to the Divi files, build 270-character excerpts, fill location-bound Navigation blocks with the classic menus, let the tablet and phone justification of Buttons apply, set Divi's comment form texts and register the opt-in block styles.
- The kit's styles give Social Icons Divi's square icons (twice the icon size, 3px corners), show Divi's gallery images per row on tablets and phones (3, 2, then 1) without growing the last row, and remove the bottom padding of project titles in a grid on desktops.
- The kit's theme.json fragment holds Divi's breakpoints, fixed type sizes, the root block gap, heading and button spacing, the tablet and phone variation styles, and `settings.custom.diviCompat` values for the site's spacing caps, gutter and tablet and phone body sizes.
- The skill's `references/theme-kit.md` lists each kit file, the Divi behaviour it reproduces and the Divi default it uses.
- The skill has a "Ready for a full run" checklist: the settings coverage decisions, the module gallery check, the theme kit, test routes for every module and setting family, and the site plugin decisions.
- The skill has a "Lesson loop" rule: every finding from a run closes with a converter unit test, a skill line or a theme kit entry, and open items stay in the task tracker.
- The skill documents `wp divi-migration cutover` in `references/cutover.md`: when to run it, the site values, the flags and the 13 steps.
- The skill's layout model covers the 1em space below lists in a text module, `img.aligncenter` as a block, the margin of the last visible stacked column, Divi's 270-character excerpts and the legacy `et-pb-post-main-image*` crops as a fallback.
- `wp divi-migration gallery seed` creates the module gallery on a copy: a page of fabricated Divi content per module family under the page `dm-gallery`, with placeholder media, three posts for the blog modules, four projects for the portfolio modules and a menu for the menu modules. The projects need Divi's `project` post type and `project_category` taxonomy; without them, `seed` skips the projects with a warning. Each module case has the CSS class `dmg-<module>-<case>`, which the converted blocks keep, and covers the module's common settings: alignment, text colors, font sizes, padding and margin, backgrounds, borders, button styles, and tablet and phone values. A second run creates only the missing items, so converted pages stay converted.
- `wp divi-migration gallery list` lists the gallery items, and `--kind=page --format=ids` gives the page IDs for `convert`. `list` stops with an error for an unknown kind, and for `--format=ids` with no matching item, so `ids=$(…) && convert $ids` never runs `convert` without IDs. `wp divi-migration gallery remove` deletes exactly the items that `seed` created, found by their `_s3s_divi_migration_gallery` meta, with their files and menu items.
- `tests/gallery/probe.js` captures the gallery of one site with Playwright at 1440, 900 and 390px: the box and computed styles of each module case and of its headings, paragraphs, links, images, list items, form fields and media, matched by role and order. `tests/gallery/diff.js` compares the Divi capture with the converted one, prints the differences per case, width and element beyond the rounding tolerances, writes a Markdown and a JSON report, and exits with 1 when the captures differ or no case was compared.
- The skill's `references/gallery.md` gives the gallery procedure (seed, probe the Divi copy, convert, probe the converted copy, diff, remove) and how to read the diff.

### Changed

- The skill's module map has recipes for the gallery, search, social media follow, portfolio, filterable portfolio, map and full-width map modules, and no longer lists them under "No rule".
- The README's target table lists the gallery's slider layout under the carousel targets.
- The cutover notes in `references/parity.md` point to the `cutover` command and keep only the steps that the command does not do.

### Fixed

- Portfolio grid titles keep the theme's h2 size between 768 and 980 px, as in Divi. The theme kit sets 18px from 981 px up and at 767 px and below, and the rule no longer writes a title size.
- A centered full-width header's content is 80% of the container and at most 800px wide, padding included, as in Divi. The width now goes on a Group around the content, so the title and text fill the content box. Before, the title and text each got that width with auto side margins, 20px wider than in Divi.
- A button module's padding comes only from `custom_padding`, as in Divi. Convert also applied `button_custom_padding`, which Divi does not read on the button module, and the coverage report now lists it as `ignored-meta`.
- The skill's testimonial line says that the space below the last paragraph applies only when the text has more than one paragraph, because Divi leaves text on one line without a paragraph.
- The skill's list spacing line says that lists in a text module have 1em of space below, and lists in other content have 23px.

## [1.4.1] - 2026-12-21

### Added

- The skill's parity loop says how to run the editor check in the background when it can take longer than the time limit of the tool that starts it: remove the old exit code file, start the check detached, wait for the new exit code file, and read it.

## [1.4.0] - 2026-12-21

### Added

- `wp divi-migration analyze --coverage` lists each Divi setting the content uses and how the converter handles it: `handled`, `partial`, `noted`, `ignored-meta` or `ignored`, with one row per responsive, hover and sticky variant. A module without a rule, or whose rule has no target and falls back, is `no-rule`, and Divi's page settings (`_et_pb_*` post meta) have their own rows. With `--map`, a module that the map skips or replaces is `handled`, and the modules and text inside it have no rows. `--map` works only with `--coverage`.
- The coverage report lists the other shortcodes in the modules' text, such as those of other plugins, and says in which modules convert keeps them and in which it drops them. Divi's `[button]` and the shortcodes that the map replaces are `partial`, because convert replaces them only when they stand alone.
- The coverage report counts only the values that change the page in `uses`, and every value in `uses_all`. A value equal to Divi's default, or one that its hover, sticky, responsive or shadow switch turns off, counts in `uses_all` only. A row with only such values is `default-only` and comes last.
- Each conversion rule declares the Divi settings it reads through the `Rules\Covered` interface, so the coverage report follows the rules. A rule that converts into a target implements `Rules\Targeted`, so the report lists as `ignored` the settings that the picked target drops, such as autoplay and navigation with the `core-cover` carousel target and the title line height with the `core-accordion` target.
- The full-width header module (`et_pb_fullwidth_header`) converts into a full-width Cover when it has a background image or video or fills the screen, and into a full-width Group otherwise. It keeps the logo, the title, the subtitle, the text, both buttons and the header image, with Divi's text and image positions, padding, colors, gradient and overlay. The scroll down icon is not converted, and the report notes it. The coverage report lists `parallax_method` and `background_size` as `ignored`, because the Cover block has one parallax mode and always covers.
- The person module (`et_pb_team_member`) converts into a Group with the image beside or above the text, as in Divi, then the name, the position, the text and Social Icons for the Facebook, Twitter and LinkedIn links. A Twitter link uses the X icon. The report notes a Google+ link, because Social Icons has no Google+ service. A module without text holds the image only, and an image above the text is 320px wide when its width is not known. A justified name, position or text is left-aligned. The text settings go on a Group, so the lists and headings in the text get them too. A transparent icon color becomes Divi's gray.
- The serializer writes the Social Icons block (`core/social-links`).

### Fixed

- A call to action's justified title is left-aligned, with the note `justified text set to left`. It had a `justified` text alignment, which blocks do not support.
- Text and shortcodes placed in a section, row or column outside any module stay in their place, as Divi prints them. Convert dropped them. A shortcode alone there becomes a Shortcode block, or what the map's `shortcodes` puts in its place.
- Text between modules that shows no content gives no block: white space, no-break spaces, empty paragraphs, line breaks, HTML comments, and the paragraph tags that automatic paragraphs leave next to modules.
- In a row or specialty section with several columns, text before the first column goes before the Columns block, and other text goes after it. Text between two columns gets the note `text between columns: placed after the columns`. In a row, the text and the Columns block sit in a Group that keeps the row's class, anchor, visibility and styles.
- A shortcode that wraps modules in a section, row or column gives no block, and the modules inside it convert. The note `wrapping shortcode dropped: [<tag>]` names it.
- The coverage report says that convert keeps the shortcodes in the text of sections, rows and columns, and that it drops a shortcode that wraps modules there. It said that convert drops them all.
- The reuse report counts two sections or rows apart when their text sits in different places among their modules.
- The skill's module map names Divi's post navigation module `et_pb_post_nav`, its real shortcode tag. It said `et_pb_posts_nav`.

## [1.3.1] - 2026-12-21

### Fixed

- A row's side margins on tablets and phones apply again in a section that holds a row with its own width. Such a row now sits in a wide-aligned Group, because the section's centring of its rows replaced the margins.
- Blog grid cards have the height of their content, and their titles keep the theme's heading padding, as in Divi. The cards filled their grid cell, and the titles had 6px of bottom padding.
- Modules in a row with its own width have Divi's space between them on desktop: half the row's column gap, as a share of the row's width. The theme's space between modules follows the theme's content width, so these modules were too far apart.

### Changed

- The skill's layout model and module map say when a row sits in a wide-aligned Group to keep its side margins on tablets and phones.
- The skill's layout model and module map say that modules in a row with its own width get their space as a bottom margin.

## [1.3.0] - 2026-12-20

### Added

- `wp divi-migration reuse` lists the content that repeats across posts: the global modules with their posts, the sections and rows that are the same in several posts, and the shortcodes with the same attributes in several posts. These are the candidates for synced patterns and template parts.
- The map key `globals`: `synced` (default) or `inline`.

### Changed

- A Divi global module now becomes a synced pattern. `convert` saves the Library item's blocks as a `wp_block` post, and each page whose copy converts into the same blocks refers to it, so an edit reaches every page. A page that keeps its own settings, a dry run and `markup` keep inline copies. The pattern belongs to the Library item's author and saves with that author's content filters.

## [1.2.3] - 2026-12-20

### Fixed

- A map `shortcodes` entry now also replaces a shortcode that stands alone in a classed `<div>` or on a line, or that is the whole of a code module, and it wins over the converter's own replacement. A Bloom opt-in that the map replaces, for example with a template part, no longer creates a form.
- A map `shortcodes` entry whose HTML holds the shortcode it replaces no longer makes the conversion run without end. Inside the entry, the shortcode keeps the converter's handling.

## [1.2.2] - 2026-12-20

### Fixed

- A Bloom opt-in with the form beside the header follows Bloom's layout. Its image is 40% of the header's inner width at every screen width, the header and the text keep Bloom's padding, also when they stack (on phones, or from tablets down when the form is below), the heading has no bottom padding, the paragraphs have Bloom's 0.5em top margin, a font-kerning style in the text stays, and spans and strong text in the header get Bloom's fonts. The form column is centred vertically and the header columns sit at the top; core aligns columns by the class of each column, so each column now gets its alignment.
- Quotes in the text of a code module stay straight, as in Divi, which turns wptexturize off for code modules. The converter escapes them in the Custom HTML block, except in tags, scripts and the content of registered shortcodes that wptexturize skips.

### Changed

- The skill's module map says that a testimonial keeps the space below its last paragraph.

## [1.2.1] - 2026-12-20

### Fixed

- A row with its own width stays inside its section's side padding. The row is now wide-aligned, and its section sets the wide size to 100%.
- A blurb's content is centred and at most 550px wide, as in Divi, or the blurb's content width.

### Changed

- The skill's layout model explains how to space the modules of a row with its own width, whose Columns block sits in a Group.

## [1.2.0] - 2026-12-19

### Added

- `wp divi-migration leftovers` reports the data that Divi, Bloom, Monarch and the Elegant Themes core leave on a site, in groups by product, and scans the theme and given paths for code that still uses it.
- `wp divi-migration cleanup` deletes those leftovers, with a dry run, a database export or `--skip-export`, and a typed confirmation. It keeps the data of an active product, the `reset` backups and, on a multisite network, user meta. It stops when the code scan finds a hit.
- The `s3s_divi_migration_leftovers`, `s3s_divi_migration_leftovers_scan_paths` and `s3s_divi_migration_leftovers_code_patterns` filters extend the groups, the scanned paths and the code patterns.

## [1.1.0] - 2026-12-19

### Added

- `wp divi-migration cutover` moves a live site from Divi to the block theme in 13 steps, with a dry run, a typed confirmation, `--from` to resume, and a private log directory.
- The `s3s_divi_migration_cutover_config` filter sets the site values of the cutover.
- `wp divi-migration fixes` fires the `s3s_divi_migration_cutover_fixes` action, where a site plugin hooks its content fixes. Step 13 of the cutover runs it.
- The `include_classic_editor_types` site value passes `--include-classic-editor-types` to the cutover's `convert` passes, so post types without the block editor also convert.
- The cutover refuses a log directory inside ABSPATH, wp-content or the web root above a WordPress in its own directory. It does not change a log directory that exists already, and refuses one that other users can open.

## [1.0.3] - 2026-12-19

### Added

- Each release also has `divi-migration.zip`, so `releases/latest/download/divi-migration.zip` always gives the latest release.

## [1.0.2] - 2026-12-19

### Changed

- The skill's set-up step clears Divi's static CSS cache on the Divi site and on the copy before the reference capture, when the files came from another server.

## [1.0.1] - 2026-12-18

### Changed

- The skill's cutover notes save the JSON output of each `convert` pass in the cutover log folder, because its `fallback` and `notes` columns are the only record of what needs a manual check.
- The skill notes that WooCommerce filters the shop page's `_wp_page_template` in a block theme, and reads the stored value with SQL.

## [1.0.0] - 2026-12-18

### Added

- WP-CLI commands `analyze`, `list`, `preview`, `convert`, `classes`, `shortcodes`, `markup`, `site` and `reset` inspect Divi 4 content, convert it to blocks, and restore converted posts.
- `convert` converts a whole site, or the post IDs passed, on the server. It backs up each post first, keeps its status, dates and terms, and skips posts edited after their conversion unless `--force` is passed. `--dry-run` reports without saving.
- `convert --classic` converts classic editor content, such as blog posts.
- `reset` restores the original content from the backup.
- One rule per Divi module converts sections, rows, columns, text, images, buttons, code, menus, sliders, blurbs, calls to action, testimonials, counters, video, post titles, blog lists, sidebars, accordions, toggles and contact forms. A module without a rule becomes a fallback block that keeps its attributes.
- Divi's tablet and phone settings become per-viewport block styles, and global Library modules, Global Presets and dynamic content resolve.
- Static blocks get the markup their `save()` writes in the editor, so converted posts open without block validation errors.
- Raw HTML from text modules and classic content goes through a port of the editor's raw handler, which follows the running WordPress version (7.1 or 7.2).
- A migration map (`--map`, JSON) holds the project decisions: layout class names, presets, targets, menus, modules and shortcodes to skip or replace, and class name translations.
- Targets convert sliders, accordions, tables and forms to core blocks or to block plugins: Outstand Carousel and Outstand Accordion, Flexible Table Block and WS Form. Each falls back to a core block or keeps the module.
- `site` sets the site logo from Divi's logo, carries menus to the block theme, and prints Divi's integration code to move by hand.
- `markup` prints block markup for Theme Builder layouts, Library items, widget areas and Divi content in a file, and `--portable` makes it ready for theme files.
- `analyze` and `shortcodes` inventory the site: module counts, settings, builder versions and the shortcode tags in use with the code that registers each one.
- The commands warn when the installed Divi version or the content differs from the tested version, Divi 4.9.11. With the tested version installed, the warning names the content version and does not say that the versions differ.
- An agent skill in `skill/` guides a full Divi to block theme migration with the plugin.
- The `s3s_divi_migration_rules`, `s3s_divi_migration_targets`, `s3s_divi_migration_settings` and `s3s_divi_migration_block_saves` filters extend the converter.

[Unreleased]: https://github.com/s3rgiosan/divi-migration/compare/2.3.2...HEAD
[2.3.2]: https://github.com/s3rgiosan/divi-migration/compare/2.3.1...2.3.2
[2.3.1]: https://github.com/s3rgiosan/divi-migration/compare/2.3.0...2.3.1
[2.3.0]: https://github.com/s3rgiosan/divi-migration/compare/2.2.4...2.3.0
[2.2.4]: https://github.com/s3rgiosan/divi-migration/compare/2.2.3...2.2.4
[2.2.3]: https://github.com/s3rgiosan/divi-migration/compare/2.2.2...2.2.3
[2.2.2]: https://github.com/s3rgiosan/divi-migration/compare/2.2.1...2.2.2
[2.2.1]: https://github.com/s3rgiosan/divi-migration/compare/2.2.0...2.2.1
[2.2.0]: https://github.com/s3rgiosan/divi-migration/compare/2.1.0...2.2.0
[2.1.0]: https://github.com/s3rgiosan/divi-migration/compare/2.0.0...2.1.0
[2.0.0]: https://github.com/s3rgiosan/divi-migration/compare/1.14.4...2.0.0
[1.14.4]: https://github.com/s3rgiosan/divi-migration/compare/1.14.3...1.14.4
[1.14.3]: https://github.com/s3rgiosan/divi-migration/compare/1.14.2...1.14.3
[1.14.2]: https://github.com/s3rgiosan/divi-migration/compare/1.14.1...1.14.2
[1.14.1]: https://github.com/s3rgiosan/divi-migration/compare/1.14.0...1.14.1
[1.14.0]: https://github.com/s3rgiosan/divi-migration/compare/1.13.1...1.14.0
[1.13.1]: https://github.com/s3rgiosan/divi-migration/compare/1.13.0...1.13.1
[1.13.0]: https://github.com/s3rgiosan/divi-migration/compare/1.12.0...1.13.0
[1.12.0]: https://github.com/s3rgiosan/divi-migration/compare/1.11.2...1.12.0
[1.11.2]: https://github.com/s3rgiosan/divi-migration/compare/1.11.1...1.11.2
[1.11.1]: https://github.com/s3rgiosan/divi-migration/compare/1.11.0...1.11.1
[1.11.0]: https://github.com/s3rgiosan/divi-migration/compare/1.10.2...1.11.0
[1.10.2]: https://github.com/s3rgiosan/divi-migration/compare/1.10.1...1.10.2
[1.10.1]: https://github.com/s3rgiosan/divi-migration/compare/1.10.0...1.10.1
[1.10.0]: https://github.com/s3rgiosan/divi-migration/compare/1.9.3...1.10.0
[1.9.3]: https://github.com/s3rgiosan/divi-migration/compare/1.9.2...1.9.3
[1.9.2]: https://github.com/s3rgiosan/divi-migration/compare/1.9.1...1.9.2
[1.9.1]: https://github.com/s3rgiosan/divi-migration/compare/1.9.0...1.9.1
[1.9.0]: https://github.com/s3rgiosan/divi-migration/compare/1.8.1...1.9.0
[1.8.1]: https://github.com/s3rgiosan/divi-migration/compare/1.8.0...1.8.1
[1.8.0]: https://github.com/s3rgiosan/divi-migration/compare/1.7.0...1.8.0
[1.7.0]: https://github.com/s3rgiosan/divi-migration/compare/1.6.0...1.7.0
[1.6.0]: https://github.com/s3rgiosan/divi-migration/compare/1.5.0...1.6.0
[1.5.0]: https://github.com/s3rgiosan/divi-migration/compare/1.4.1...1.5.0
[1.4.1]: https://github.com/s3rgiosan/divi-migration/compare/1.4.0...1.4.1
[1.4.0]: https://github.com/s3rgiosan/divi-migration/compare/1.3.1...1.4.0
[1.3.1]: https://github.com/s3rgiosan/divi-migration/compare/1.3.0...1.3.1
[1.3.0]: https://github.com/s3rgiosan/divi-migration/compare/1.2.3...1.3.0
[1.2.3]: https://github.com/s3rgiosan/divi-migration/compare/1.2.2...1.2.3
[1.2.2]: https://github.com/s3rgiosan/divi-migration/compare/1.2.1...1.2.2
[1.2.1]: https://github.com/s3rgiosan/divi-migration/compare/1.2.0...1.2.1
[1.2.0]: https://github.com/s3rgiosan/divi-migration/compare/1.1.0...1.2.0
[1.1.0]: https://github.com/s3rgiosan/divi-migration/compare/1.0.3...1.1.0
[1.0.3]: https://github.com/s3rgiosan/divi-migration/compare/1.0.2...1.0.3
[1.0.2]: https://github.com/s3rgiosan/divi-migration/compare/1.0.1...1.0.2
[1.0.1]: https://github.com/s3rgiosan/divi-migration/compare/1.0.0...1.0.1
[1.0.0]: https://github.com/s3rgiosan/divi-migration/releases/tag/1.0.0
