# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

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

[Unreleased]: https://github.com/s3rgiosan/divi-migration/compare/1.5.0...HEAD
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
