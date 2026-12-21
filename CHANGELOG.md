# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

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

[Unreleased]: https://github.com/s3rgiosan/divi-migration/compare/1.4.1...HEAD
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
