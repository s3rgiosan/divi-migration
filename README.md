# Divi Migration

> Convert Divi Builder content to blocks.

Divi Migration turns the `[et_pb_*]` shortcodes of a Divi site into blocks, so the site can run on a block theme with Divi switched off. Each Divi module has a conversion rule. A WP-CLI command converts the whole site on the server: each block gets the markup its own `save()` writes in the editor, so blocks open valid. Divi's tablet and phone settings become per-viewport block styles.

Use it on a copy of the site during a migration, and deactivate it afterwards: converted content does not need it.

It does not build the theme. Build the block theme first, by hand or with the [agent skill](#agent-skill).

> [!WARNING]
>
> `convert` rewrites the content of every post it converts.
>
> - **Back up the database first.** Run `wp db export` before the first `convert`.
> - **Run it on a copy of the site,** not on production, until the result is checked.
> - **`reset` restores a post** from the original content that `convert` keeps in post meta. It needs the plugin active.

## Requirements

- WordPress 7.1 or higher
- PHP 8.2 or higher
- [WP-CLI](https://wp-cli.org/)
- The Divi theme files on the site (Divi 4 shortcode content). Divi 4.9.11 is the tested version. `analyze`, `preview` and `convert` warn when the installed version or the content's `_builder_version` is another Divi 4 version, or when no Divi theme is found, and carry on. They also warn that Divi 5 is not supported when the installed version or the content is Divi 5 or later; the converter reads Divi 4 shortcode content only.
- A block theme for the site, built before the migration. `site` writes the menus into the active theme, so activate it first.
- Optional block plugins for some targets: see [Target blocks](#target-blocks).

`analyze`, `convert` and `preview` warn when the installed Divi version differs from the tested version. The `_builder_version` of the content gives a warning only for Divi 5 content: with the tested version installed, older content gives none. The installed version is the builder version that the Divi or Extra theme bundles (`ET_BUILDER_PRODUCT_VERSION` in `includes/builder/functions.php`), read from the theme files, so an inactive theme counts.

## Installation

### Manual Installation

1. Download the latest release ZIP from the [Releases page](https://github.com/s3rgiosan/divi-migration/releases/latest).
2. Go to Plugins > Add New > Upload Plugin in your WordPress admin area.
3. Upload the ZIP file and click Install Now.
4. Activate the plugin.

To install from the command line, pass the ZIP path or URL to WP-CLI. This URL always gives the latest release:

```bash
wp plugin install https://github.com/s3rgiosan/divi-migration/releases/latest/download/divi-migration.zip --activate
```

### Install with Composer

To include this plugin as a dependency in your Composer-managed WordPress project:

1. Add the plugin to your project using the following command:

```bash
composer require s3rgiosan/divi-migration
```

2. Run `composer install`.
3. Activate the plugin from your WordPress admin area or using WP-CLI.

### Uninstall

Deleting the plugin removes the options `s3s_divi_migration_maintenance` and `external_updates-divi-migration` (the update checker state), on every site of a network. It keeps the post meta, with the backups that `reset` needs, and the `s3s_divi_migration_forms` option, so `convert` reuses its forms.

### Clone the repository

```bash
git clone https://github.com/s3rgiosan/divi-migration.git wp-content/plugins/divi-migration
```

## Quick start

Run these on a copy of the site.

1. Count the Divi modules in use, then list the settings the converter drops:

   ```bash
   wp divi-migration analyze
   wp divi-migration analyze --coverage
   ```

2. Activate the block theme.
3. Set the logo and carry over the menus. Pass the Divi theme or its child theme:

   ```bash
   wp divi-migration site --theme=<divi-theme-or-child>
   ```

4. Check the result without saving:

   ```bash
   wp divi-migration convert --dry-run
   ```

5. Convert the posts:

   ```bash
   wp divi-migration convert
   ```

The [migration map](#migration-map) is optional. Pass it with `--map=<file>` to `convert` when the defaults do not fit.

## Commands

| Command | Does |
|---|---|
| `wp divi-migration analyze [--post_type=<types>] [--coverage] [--map=<file>] [--format=<format>]` | Counts the Divi modules in use, the posts that use them, and their settings. `--post_type` defaults to `post,page,product,et_pb_layout,et_header_layout,et_body_layout,et_footer_layout`. `--format` is `table` (default), `json` or `csv`. Also prints the installed, tested and content builder versions. `--coverage` lists each setting in use, per variant, with its status: `handled`, `partial`, `noted`, `ignored-meta`, `ignored` (no rule reads it) or `no-rule` (module without a rule, or whose rule has no target and falls back), or `accepted` (an `ignored` or `no-rule` row that the map's `accepted` list covers, with its reason in the note), plus Divi's page settings as `(page)` rows and a row per other shortcode in the modules' text, whose note says where convert keeps or drops it. A bracketed name that no code registers as a shortcode is `text`: the page shows it as text. A slider, accordion or toggle lists only the settings that its target keeps; a setting the target drops is `ignored`, with a note that names the target. A contact form lists its settings when the map's `targets.form` names the form target, also when the form plugin is not active; with `auto` it lists them only when the form plugin is active, else it has one `no-rule` row. Divi's `[button]` is `partial`: convert turns it into a Button block only when it stands alone in a paragraph. Columns: `module`, `family`, `variant`, `status`, `uses` (values that change the page), `uses_all` (every value), `posts`, `sample` (lowest post ID), `note`. A value equal to Divi's default, or one its switch turns off (a shadow style `none`, a hover, sticky or responsive switch off), counts in `uses_all` only. A global module counts as Divi renders it, with its Library item's settings and content. `ignored` and `no-rule` rows come first; rows without such values come last, noted `default-only`. `--map` works only with `--coverage`. A module that the map skips or replaces is `handled`, and the modules and text inside it have no rows. A shortcode that the map replaces is `partial`, because the map replaces it only when it stands alone, and its `attrs` match when the entry has them. The table format ends with totals per status, the default-only total, the posts that use ignored settings, and the posts with modules or shortcodes without a rule. |
| `wp divi-migration routes [--post_type=<types>] [--map=<file>] [--max=<n>] [--gaps] [--format=<format>]` | Picks few test routes for the parity checks: published posts that together show every module type, every coverage row with a use that changes the page (module, setting family and variant, page setting, shortcode), every post type with classic content and every classic feature (images, images floated in text, captions, galleries, embeds, lists, tables, headings, quotes, shortcodes). Theme Builder layouts count at the URL where their template applies. It picks the route with the most new families first, then fewer modules, then the most recent. Columns: `url`, `ID`, `post_type`, `kind` (`builder`, `classic`, `layout`), `modules`, `new`, `covers`, `note`. The table format then lists the families without a route and the posts that hold them. `--gaps` prints only that list. `--format` is `table` (default), `json`, `csv` or `paths` (one path per line, for `routes.txt`). |
| `wp divi-migration list [--post_type=<types>] [--status=<statuses>] [--format=<format>]` | Lists posts with Divi content, and posts converted from Divi content, with a `converted` column. `--post_type` defaults to `post,page,product`, `--status` to `publish,draft,private,future,pending`, `--format` to `table` (`json` and `csv` also work). Posts converted from classic content are not listed. |
| `wp divi-migration preview <id> [--tree] [--map=<file>]` | Prints the block specs and the conversion report for a post. `--tree` prints only the parsed Divi tree. It creates no forms. |
| `wp divi-migration convert [<id>...] [--classic] [--dry-run] [--force] [--include-classic-editor-types] [--post_type=<types>] [--status=<statuses>] [--map=<file>] [--format=<format>]` | Converts posts and saves the blocks. `--post_type` defaults to `post,page,product` (`post,page` with `--classic`), `--status` to `publish,draft,private,future,pending`, `--format` to `table` (`json` and `csv` also work). `--dry-run` reports without saving. `--force` saves posts with missing blocks, empty results and posts edited after conversion. `--include-classic-editor-types` also converts post types that do not use the block editor, such as products. With a form target, run it with `--user=<admin>`. |
| `wp divi-migration classes [<id>...] [--post_type=<types>] [--include-classic-editor-types] [--status=<statuses>] [--map=<file>] [--format=<format>]` | Lists the classes the converted markup keeps that the map does not translate, with their uses and posts. It reads Divi content (default post types `post,page,product`) through the rules and classic content (`post,page`) through the HTML conversion, and warns about a post ID whose post type or status is not selected. It skips the posts that `convert` skips because their post type does not use the block editor, unless `--include-classic-editor-types` is set. `--status` defaults to `publish,draft,private,future,pending`, `--format` to `table` (`json` and `csv` also work). |
| `wp divi-migration shortcodes [--post_type=<types>] [--status=<statuses>] [--format=<format>]` | Lists the shortcode tags in content and widgets (Divi `et_pb_*` modules left out), with their uses, places and the code that registers each tag on this site. An empty `registered_by` means the tag does not render on this site. Run it on the Divi site, or on the copy before the theme switch, to see the tags that Divi or its plugins register: those stop rendering without them. A tag that no code registers is listed when it has a `name=value` attribute, when the text closes it (`[/tag]`), or when its name has two or more lowercase letters, digits, underscores or hyphens (`[some-feed]`). A tag right after a letter, digit or underscore (`items[i]`, `a[href]`) is not listed. The table format names the other bracketed text (`[i]`, `[Note]`) in one line after the table. |
| `wp divi-migration markup [<id>] [--content=<file>] [--widget-area=<id>] [--specs=<file>] [--portable] [--map=<file>]` | Prints block markup without saving: a post (`<id>`), Theme Builder layout or Library item; `--content=<file>` for Divi content in a file; `--widget-area=<id>` for a widget area (an error when the area is unknown or has no widgets); `--specs=<file>` for a JSON list of block specs, which prints a JSON list with the markup of each spec. `--portable` drops attachment IDs from media blocks and makes upload URLs root-relative, for theme files; it applies to every source, `--specs` included. With a form target it creates forms: run it with `--user=<admin>`. |
| `wp divi-migration site [--theme=<theme>] [--map=<file>] [--menus=<mode>] [--force] [--skip-verification-tag]` | Sets the Site Logo from Divi's logo and carries the menus over (see [Menus](#menus)). It also prints Divi's integration code (the head, body, single post top and single post bottom fields) to move by hand; with `--skip-verification-tag`, not when the head code is only the Google site verification tag. It keeps a logo and menu locations that are already set and reports them; `--force` replaces the logo and, with classic menus, the menus of locations already set. `--theme` is required when the active theme is not Divi: the command stops with an error without it. `--menus` is `classic` or `navigation` and defaults to the map's `menus` setting. |
| `wp divi-migration reset [<id>...] [--all] [--force]` | Restores the original content of converted posts. It needs IDs or `--all`, which restores every post with a backup. Posts keep their status, dates and modified dates. A post edited after conversion is skipped; `--force` restores it and discards the edits. Changes that the site fixes save through `Cutover\Fixes` do not count as edits. The backup stays when the restored content does not match it. |
| `wp divi-migration cutover --user=<admin> [--from=<step>] [--dry-run] [--yes] [--skip-export] [--skip-media] [--skip-convert-check] [--preview-plugins] [--log-dir=<dir>]` | Moves a live site from Divi to the block theme in 13 steps. See [Cutover](#cutover). |
| `wp divi-migration fixes [--dry-run] [--preview]` | Runs the site fixes hooked to `s3s_divi_migration_cutover_fixes` and lists the changes they make through `Cutover\Fixes`. Step 13 of `cutover` runs it. With `--dry-run --preview`, the fixes read the content that step 8 would save. |
| `wp divi-migration theme-kit <theme-dir> --namespace=<namespace> [--text-domain=<domain>] [--prefix=<prefix>] [--php-dir=<dir>] [--css-dir=<dir>] [--woocommerce=<classic\|blocks>] [--dry-run] [--force] [--templates]` | Copies the Divi compatibility kit into a block theme. See [Theme kit](#theme-kit). |
| `wp divi-migration gallery seed [--allow-production] [--pages=<names>] [--format=<format>]`, `gallery list [--kind=<kinds>] [--format=<format>]`, `gallery remove [--format=<format>]` | Creates, lists and deletes the module gallery: pages of fabricated Divi content, one per module family, with the media, posts, projects, categories and menu that they show. `list` takes a comma-separated `--kind` and a `--format` of `table` (default), `json`, `csv` or `ids`; `--format=ids` is an error when no item matches. `seed` needs `--allow-production` when the environment type is `production`, which WordPress reports when none is set. See `skill/skills/wp-divi-migration/references/gallery.md`. |
| `wp divi-migration leftovers [<path>...] [--skip-scan] [--format=<format>]` | Reports the data that Divi and the other Elegant Themes products leave on the site, and the code that still uses it. See [Leftovers](#leftovers). |
| `wp divi-migration cleanup [<path>...] [--dry-run] [--group=<groups>] [--include-backup] [--allow-divi-content] [--export=<file>] [--skip-export] [--yes]` | Deletes those leftovers after the owner accepts the migration. See [Leftovers](#leftovers). |

Run `wp help divi-migration <command>` for the options.

## Converting posts

`convert` converts every post with Divi content, or the post IDs passed. Every conversion backs up the original content first. The backup stays in post meta: converting again starts from it, and `wp divi-migration reset` restores it. Each post keeps its status, its dates and its modified date: a scheduled post whose date has passed stays scheduled. The save hooks of WPML do not run, here and in `reset` and the site fixes, so a save does not change the translations of the post. WPML reads the new content at the next normal save. A post keeps its terms: the save adds no default category and no default term. When a save fails, the backup made in that run is deleted; a backup from an earlier run stays. A run that stops before it marks a post converted leaves the backup: when the post is then edited and holds no blocks, the edited content is the original, and the next `convert` or `reset` backs it up again. A save that throws after it wrote the content marks the post converted, with the error as a note. Products built only from WooCommerce modules get their original description back, as classic content.

`convert --classic` converts classic content: posts without Divi modules or blocks, such as blog posts written in the classic editor, through the same HTML conversion as text modules. A post with an empty content is not classic content, and a post whose backup holds classic content counts as classic. It converts posts and pages by default. To include products, add `product` to `--post_type` and pass `--include-classic-editor-types`.

A post whose post type does not use the block editor is skipped with the status `skipped: no block editor`, in both passes. WordPress decides this per post type with `use_block_editor_for_post_type()`: WooCommerce products open in the classic editor, so editors would edit block markup there. A post type that is not registered, such as a Divi post type after the theme switch, converts: no editor is known for it yet. Register it for the block editor (`show_in_rest`) before editors use it. The skip comes before the conversion, so a skipped post cannot fail. A warning names each skipped post type with its post count. A product built only from WooCommerce modules still gets its description back, because the description stays classic content. `--include-classic-editor-types` converts the skipped posts too.

A post ID is skipped when its content is not Divi content (or not classic content with `--classic`), when its post type or status is not selected by `--post_type` and `--status`, and when it is a revision. A converted post edited after its conversion is skipped, and so is a post whose conversion is empty.

A post is skipped when its blocks need a block type that is not registered, or a static block the converter has no save for (see Block markup). The table lists, per post, the modules that left a fallback marker (`fallback`): modules without a rule, and modules that a rule kept, such as a contact form without a form plugin. It also lists the missing blocks, and in `notes` each outcome of the conversion report that needs a check, such as `et_pb_text not converted: list text alignment`, with its count when it occurs more than once.

The summary line (`Converted N posts, skipped N, failed N.`) is a WP-CLI success message on STDOUT only with the table format and when no post is skipped or failed. Otherwise it is a warning on STDERR, with any format. With `--dry-run` it starts with `Would convert`. With `--format=json` or `--format=csv`, STDOUT holds only the rows; a warning about skipped or failed posts goes to STDERR.

`--force` saves these posts too: a missing block becomes a hidden placeholder, an empty conversion is saved, and a post edited after its conversion is converted again, which discards the edits.

A post saves unfiltered when its author has the `unfiltered_html` capability, and block custom CSS saves when the author has `edit_css`. The posts of other authors go through the editor's filters, and a post whose saved content differs from the markup gets the note `filtered on save`, with the removed tags, HTML attributes, style properties and block custom CSS: `filtered on save: removed <iframe> (2), attribute size of <span>, style display, block custom CSS`. The attributes of a tag are not listed when no tag of that name is left. A bare note means that something else changed, such as the value of an attribute. The kses filters drop `rgb()` and `rgba()` colors, so these save as hex colors for such an author, which is not a difference.

A post that fails gets the status `failed: <reason>`. The other posts still convert, and the command exits with code 1.

`reset` needs post IDs or `--all`. It skips a post edited after its conversion unless `--force` is passed, and exits with code 1 when a post is not found or fails to restore.

Deactivating or deleting the plugin keeps the backups, so the original content stays recoverable. Each converted post keeps the `_s3s_divi_migration_content`, `_s3s_divi_migration_converted_at` and `_s3s_divi_migration_markup_hash` meta (and `_s3s_divi_migration_fix_hash` when a site fix changed it), and a post converted from Divi content also keeps `_s3s_divi_migration_builder`. The `s3s_divi_migration_forms` option stays too (see [Uninstall](#uninstall)). `reset` removes a post's meta when it restores the post. Delete the rest by hand once the migration is final.

### Migration map

Project decisions live in a JSON file passed with `--map`. All keys optional:

```json
{
  "gutter": 3,
  "classNames": { "section": "is-style-section", "row": "is-style-row" },
  "imageSizes": { "card": "post-card", "wide": "post-wide" },
  "sidebarPart": "sidebar",
  "targets": { "carousel": "auto", "accordion": "core-accordion", "table": "flexible-table", "form": "ws-form" },
  "menus": "classic",
  "emptyParagraphs": "keep",
  "woocommerce": "classic",
  "colors": { "#336699": "accent" },
  "fonts": { "Open Sans": "body" },
  "modules": {
    "et_pb_social_media_follow": "skip"
  },
  "shortcodes": {
    "et_bloom_inline": [
      { "attrs": { "optin_id": "optin_4" }, "markup": "<!-- wp:shortcode -->[mc4wp_form id=\"1\"]<!-- /wp:shortcode -->" },
      { "attrs": { "optin_id": "optin_5" }, "skip": true },
      "skip"
    ]
  },
  "classes": {
    "big-button": "is-style-big",
    "/^(big|small)[A-Za-z0-9]+$/": "",
    "card card--dark": "is-style-card-dark",
    "highlight": { "backgroundColor": "accent" },
    "/^(p|s|li|ul)\\d+$/": ""
  }
}
```

- `gutter`, `classNames`, `imageSizes`, `sidebarPart`, `targets`, `menus`: the settings (see Settings). `gutter` is a whole number from 1 to 4, `classNames`, `imageSizes` and `sidebarPart` take strings, and `targets` takes `auto` or a registered target name for each known kind (`carousel`, `accordion`, `table`, `form`). The map is rejected with an error otherwise. `accepted` is a list of `{ "module", "family", "variant", "reason" }` objects that mark coverage rows as accepted losses (`variant` is optional, `family` may be `*`); it changes only the coverage report. `imageSizes` accepts only the keys `card` and `wide`. A key that is not listed here is an error too (`Unknown map keys`).
- `emptyParagraphs`: `keep` (default) or `drop` the empty paragraphs classic content uses as spacers. Keep them while matching the old site. With `keep`, only a plain `<p></p>` gives no block, because `wpautop()` removes it from the page. An empty paragraph with an attribute, a comment or an empty inline element such as a `<span>` stays, and so do the ones around a caption box. `drop` leaves out all of these and the paragraphs with only a no-break space. A paragraph with a line break stays in both modes.
- `excerpts`: `keep` (default) leaves the excerpts as they are. `divi` makes `convert` write Divi's archive excerpt into the empty excerpt of each converted post and page.
- `globals`: `synced` (default) turns each Divi global module into a synced pattern, and each page gets a reference to it. When a module converts into other blocks in a later run, `convert` moves the old pattern to the trash, unless it was edited or is still in use. `inline` gives each page its own copy.
- `pageTemplates`: the page template per kind (`page`, `single`) and Divi page layout (`et_right_sidebar`, `et_left_sidebar`, `et_no_sidebar`, `et_full_width_page`, `none` for a post without a layout): a kit template slug, or `default` for the theme's own template. It replaces the template that `convert` picks from Divi's layout, for a child theme whose templates differ from Divi's. `analyze` warns when the active child theme has `single.php`, `single-post.php`, `page.php` or `single-<type>.php`.
- `woocommerce`: `classic` (default) keeps the WooCommerce cart, checkout and account shortcodes. `blocks` replaces a cart or checkout shortcode that stands alone with the Cart or Checkout block, with the markup WooCommerce writes for a new store's pages, and puts the account shortcode in a Shortcode block, as WooCommerce does. Without WooCommerce active, the cart and checkout shortcodes stay, with a note. `theme-kit --map` reads the same value.
- `colors`, `fonts`: palette and font family slugs for Divi values the theme does not match exactly. Exact matches need no entry. Values are strings.
- `modules`: per shortcode tag, `"skip"` drops the module, `{ "markup": … }` puts block markup (or HTML) in its place.
- `shortcodes`: per shortcode tag, what replaces a shortcode that stands alone in a paragraph, or alone in the text of a section, row or column between its modules: `"skip"`, `{ "markup": … }`, `{ "skip": true }`, or a list of those, each with an optional `attrs` object the shortcode's attributes must match. A `{ "skip": true }` entry drops the shortcodes it matches, so `{ "attrs": { … }, "skip": true }` skips only those. For shortcodes that stop working without Divi or its plugins. Bloom's `[et_bloom_inline]` converts on its own through the `form` target.
- `classes`: per class, class set (all classes present) or pattern (between slashes), the classes that replace it, `""` to drop it, or block attributes to merge with an optional `className`. A block keeps one block style: a mapped `is-style-*` replaces the one it had. `wp divi-migration classes` lists what is left to translate. A key cannot be empty; `{}` is a valid value.

### Markup for templates and patterns

Theme Builder layouts, Library items, widget areas and child theme templates become template parts and patterns, not posts. `wp divi-migration markup` prints their block markup:

```bash
wp divi-migration markup 123 --portable > parts/footer.html
wp divi-migration markup --widget-area=sidebar-1 --portable > parts/sidebar.html
```

A widget area converts widget by widget. Text and Black Studio TinyMCE widgets go through the raw handler, a custom HTML widget becomes a Custom HTML block, a search widget a Search block, and a Block widget its blocks. Any other widget becomes a Legacy Widget block. The block of a registered multi-instance widget carries its settings signed with the salts of the site, so it renders only on that site. The block of any other widget renders only while the widget sits in a widget area of the active theme. `markup` warns for each such widget.

## Menus

Divi uses classic menus. The `menus` setting decides how they carry over:

- `classic` (default): the menus stay classic, edited under Appearance → Menus. `wp divi-migration site` assigns each one to the same location in the active theme and lists the locations the theme must register. Menu modules convert into Navigation blocks that name their classic menu in the class `divi-classic-menu-<term ID>`, also when the menu has no location, and that keep the menu's location (`__unstableLocation`) when it has one. Core renders that attribute only with the Gutenberg plugin, so the theme fills each of these Navigation blocks with its classic menu as it renders (`render_block_data`), and returns false from `wp_navigation_should_create_fallback`, so the editor does not turn the classic menus into Navigation posts.
- `navigation`: each menu is copied once into a Navigation post (a block menu, edited in the Site Editor). Menu modules point to it with `ref`. Running `site` again overwrites those posts.

Run `wp divi-migration site` with the block theme active and before converting content, so menu modules find their location or Navigation post. Set the mode with `--menus`, or with `menus` in the map.

## Target blocks

Rules target core blocks. Sliders, accordions and tables can convert into different block plugins; each has **targets**:

| Module | Targets, in order of preference | Map value |
|---|---|---|
| Sliders (`et_pb_slider`, `et_pb_fullwidth_slider`) | [Outstand Carousel](https://github.com/pixelalbatross/outstand-carousel), Cover (one per slide, stacked) | `outstand-carousel`, `core-cover` |
| Gallery sliders (`et_pb_gallery` with `fullwidth="on"`) | [Outstand Carousel](https://github.com/pixelalbatross/outstand-carousel); with `core-cover`, a one-column Gallery | `outstand-carousel`, `core-cover` |
| Accordions and toggles (`et_pb_accordion`, `et_pb_toggle`) | [Outstand Accordion](https://github.com/pixelalbatross/outstand-accordion), Accordion | `outstand-accordion`, `core-accordion` |
| Tables in module HTML | Table, [Flexible Table Block](https://wordpress.org/plugins/flexible-table-block/) | `core-table`, `flexible-table` |
| Contact forms (`et_pb_contact_form`) and Bloom opt-ins (`[et_bloom_inline]`) | [WS Form](https://wordpress.org/plugins/ws-form/) | `ws-form` |

The `ws-form` target creates one WS Form form per source form, with its fields, button text, success message, recipient and the visitor's address (the last required email field) as Reply-To, and reuses it when the conversion runs again (the `s3s_divi_migration_forms` option keeps the IDs, and each form keeps its source key, so it is found again after a database restore). Bloom opt-ins keep their title, text, image, layout, fonts and colors as blocks around the form, whose block gets the `optin` or `optin-light` block style. WS Form creates forms only for a user who may: run `convert` and `markup` with `--user`. The forms keep their submissions; connect them to the email service list by hand.

By default (`auto`) the first target whose blocks are registered wins, so a site without the block plugin gets the core target. The conversion report names the target used for each module.

Tables convert to the core Table block unless the map picks `flexible-table`. Core keeps each cell's content, tag, spans and text alignment, as the editor does, plus the caption the editor drops. Cell widths (a `width` style or attribute) become custom CSS of the block, also when the post author has no `edit_css` capability, from the first row with a width and no cell over several columns. In a table with spans, the CSS selects only that row. A table with cell widths has no fixed layout, so its columns shrink to fit, as on Divi. Flexible Table keeps the inline styles of the table, its cells and its caption, each cell's class, ID, headers and scope, and the automatic layout of HTML tables.

The layout blocks carry the class names `is-style-section`, `is-style-section-fullwidth`, `is-style-row`, `is-style-row-inner`, `is-style-text` and `is-style-testimonial` (the Testimonial module's group). Register block style variations with those names in the theme to give them Divi's spacing.

Blog posts show their featured image in the `post-card` size (grid lists) or the `post-wide` size (full-width lists). The `imageSizes` map key (`card` and `wide`) sets other slugs. The theme registers the sizes with Divi's dimensions and crop:

```php
add_image_size( 'post-card', 400, 250, true );
add_image_size( 'post-wide', 1080, 675, true );
```

Run `wp media regenerate --only-missing --skip-delete --yes` once, so uploads that exist already get these sizes and keep their other thumbnail files. Until then WordPress serves the full image.

## Block markup

Blocks are written on the server. Static blocks get the markup their `save()` writes in the editor, block support classes and inline styles included; dynamic blocks get their comment delimiters. A registered static block that has no save in `Saves` makes the post skip, so each such block needs a save; the save may return empty markup around the inner blocks. Raw HTML from text modules and classic content goes through a port of the editor's raw handler: paragraphs, headings, lists, images, quotes, separators, tables, videos and embeds become their blocks, and shortcodes on their own line too: `[caption]` an Image, `[gallery]` a Gallery, `[audio]`, `[video]` and `[embed]` their blocks, any other a Shortcode block. The classic `<!--more-->` (with custom text and `<!--noteaser-->`) and `<!--nextpage-->` comments become More and Page Break blocks. Anything else becomes a Custom HTML block. Gallery images get their URL, alternative text, caption and link from the attachment, as the editor sets them when it opens the gallery.

Beyond the editor:

- Inline styles on paragraphs, headings and list items become block attributes. Colors, font sizes and font families that match the theme's presets become their preset attributes (`has-*` classes); other values go to the block's styles.
- A `<span>` that only colors text becomes the editor's text color format (`<mark class="has-inline-color">`), with the palette color's class when the color is in the palette.
- Divi's `[button]` shortcode becomes a Buttons block with Divi's button classes (`big-button`, `bigpink`), for the theme to style.
- Global modules merge like Divi: the page's settings, with the Library item's synced settings on top. When the Library item is not published, such as a draft, private or trashed one, its content still converts and `convert` notes the item's ID and status.
- Divi's Global Presets (`builder_global_presets` in the `et_divi` option) fill the settings a module does not set: each module uses the preset its `_module_preset` names, or its module type's default preset when that preset does not exist.
- Divi's minimum heights and tablet and phone background images carry over.
- Divi's defaults apply when a module does not set a value: blog author and pagination, post title image, author and comments link, slider centered text and inherited button styles, the call to action's accent background, light text on dark background layouts, toggle and accordion title settings and default border, number counter title level, and each counter's track color. An image's lightbox applies before its link, blurb links open in a new window when Divi says so, and justified text becomes left-aligned text with a note in the report. Width and max-width settings use the smaller value, and a single-column row keeps its column attributes.
- Block markup inside a Divi text module stays as blocks, and text outside modules stays in place. Linked images in figures become Image blocks with their link, an image in a heading stays inline in the heading with no figure, an `id` becomes the block's anchor, list text before a nested list is kept, tables with several sections convert, and entities in top-level text are kept.
- On its own in a paragraph, a video with `<source>` elements or other content, an `<object>` or an `<embed>` becomes a Custom HTML block. A classed `<div>` becomes a block with its ID and styles, or a Custom HTML block. Comments inside shortcodes are dropped. On WordPress 7.1, a `[caption]` inside a paragraph converts. From WordPress 7.2, shortcodes split as the 7.2 editor splits them: the start and end of the text count as line ends, a shortcode at only the start or end of a line converts only when it is aligned left, center or right, and a shortcode inside a line stays in the text.
- Separator colors, drop cap alignment, the button text alignment class, cover gradients and cover videos save as the editor writes them, and a column width of zero sets no flex basis.
- Presets match colors after normalizing them, and a transparent tablet or phone color is kept when it differs from the desktop color.

The converter ships saves for the static core blocks its rules and targets use. A block plugin whose blocks save markup adds a save per block with `s3s_divi_migration_block_saves`: a callable that takes the block's attributes (with defaults) and its `Serializer\Supports`, and returns the markup before and after the inner blocks.

```php
use S3S\WP\DiviMigration\Serializer\Html;
use S3S\WP\DiviMigration\Serializer\Supports;

add_filter(
	's3s_divi_migration_block_saves',
	function ( array $saves ): array {
		$saves['my/card'] = fn( array $attributes, Supports $supports ) => [
			Html::open( 'div', $supports->props( $attributes ) ),
			'</div>',
		];
		return $saves;
	}
);
```

## Cutover

`wp divi-migration cutover` moves a live site from Divi to the block theme in 13 steps:

1. Export the database to the log directory.
2. Clear the Divi static CSS cache.
3. Check that the site plugins are installed, then activate them.
4. Check the deploy: the new theme, the required files and the map.
5. Activate the new theme. Stop if the sidebar widgets change, except for widgets that WordPress moves to the inactive widgets because the new theme does not have their area: the log lists them in a warning. A dry run lists the areas that hold widgets. When the switch turns off the WooCommerce store notice, the step turns it on again. A later run leaves a notice that you turned off.
6. Deactivate Classic Editor. A plugin that is active for the network stays active, here and in step 11, with a warning.
7. Set the page template of the listed pages.
8. Convert the site settings and the content: builder dry run, builder pass, classic pass.
9. Create the form markup from the form shortcode.
10. Copy the site verification token from Divi's integration code to an option.
11. Deactivate Bloom and check the active theme.
12. Regenerate the missing image sizes.
13. Run the site fixes (`wp divi-migration fixes`).

Each WP-CLI call runs in a new process, so the conversion runs with the new theme loaded. Each process gets the global parameters of the command line, plus `--url`, `--path` and `--user` with the values that the command runs with. These values can come from the command line, a WP-CLI config file or an alias such as `wp @prod divi-migration cutover`.

Install and activate Divi Migration before the cutover: the command runs inside it. It registers only WP-CLI commands, so the front end does not change.

```sh
wp divi-migration cutover --user=<admin> --dry-run
wp divi-migration cutover --user=<admin>
```

- `--user` must be an administrator. The log shows its ID only.
- Steps 2 and 10 use `wp eval`, which some hosts block. A run that needs one of these steps checks `wp eval` first, and stops before it changes anything when it does not work.
- A real run makes a dry pass of the builder content in step 8 before the real pass. `--skip-convert-check` skips it, when you reviewed the output of `cutover --dry-run`.
- A run with `--from` later than 1 warns when the log directory holds no `pre-cutover-*.sql` export, unless `--skip-export` is passed.
- A real run asks for the site URL before it changes anything. `--yes` skips the question.
- The log directory defaults to `$HOME/divi-cutover-<home host>` and must be outside the web root, the WordPress directory and wp-content. When WordPress has its own directory, the web root is the directory above it. The log directory holds the log, the database export, the converter reports, the full `site` output, the form markup and the state file. Files get mode 600.
- The command creates a missing log directory with mode 700. It does not change a directory that exists already: that directory must belong to the user that runs the command and give no access to other users (`chmod 700`). A directory from an earlier run passes, so `--from` works.
- The log hides every `content="…"` value and the administrator login. The full `site` output, with the verification token, goes only to its file: the screen and the log hide the integration code.
- The command stops at the first failure with the step number. Run it again with `--from=<step>`.
- Visitors see a maintenance page (status 503) from step 5 to the end of step 8, because the new theme shows raw Divi shortcodes until the content is converted. Administrators see the site. The page covers front-end pages only: the REST API answers during a cutover. A conversion pass renews the page every 100 posts. After a stop in these steps, the page stays for up to one hour: continue with `--from`, or show the site with `wp option delete s3s_divi_migration_maintenance`.
- Steps 8 and 13 warn with the post and the URL of each embed whose request failed during a save, also when a site fix stops the run. A plugin that renders without a current post gives `Unknown post` and the URL. The failure is not saved, so WordPress requests the embed again on the next page view, and shows a plain link if that fails too. Check that the server can reach the provider and that the video exists.
- The export of step 1 uses utf8mb4, so emoji stay when `DB_CHARSET` is `utf8`.
- When step 5 starts and the new theme is active already, an earlier run activated it. The step then compares `sidebars_widgets` with the newest `sidebars-widgets-before-*.json` snapshot in the log directory and logs a warning when they differ or when no snapshot exists. When only empty widget areas differ, the log has no warning. The run continues.
- A dry run changes no content, theme or plugin. Its converter passes (step 8) and site fixes (step 13) run in processes that see the site as a real run leaves it: Classic Editor does not load (step 6), the new theme loads (step 5), the pages read the template of step 7, and for step 13 Bloom does not load (step 11). A plugin that is active for the network loads, because a real run keeps it active. Filters do this in the process only, so the database does not change, and the converter counts match a real run. The plugins of step 3 load only with `--preview-plugins`, because a plugin can install itself on load and write to the database; use the flag on a copy, or on production only when the plugins do not install on load. Without it, the log names the plugins that were not loaded, and counts can differ for content that needs them. A save that fails, a form that the save pass cannot create, or code that needs an activation hook or the `site` command, can make the real pass differ. Activation and theme switch hooks do not run, and `site` (8a) only prints its command.
- A dry run ends with an option check and a table check: they list by name each option that was added, removed or changed, and each table with the site prefix that was added or removed, while it ran. A table change with `--preview-plugins` says that the preview plugins can install themselves on load. The last line says whether either check found a change. Options that WordPress and WooCommerce write on ordinary requests and cron runs are not counted: transients, `cron`, `rewrite_rules`, `action_scheduler_lock_*` and `woocommerce_tracker_*`. The `runtime_options` site value adds more patterns.
- A real run that wrote the export ends with a reminder: move the export to the backup store, then delete it from the log directory.

### Site values

A site plugin sets the site values with the `s3s_divi_migration_cutover_config` filter. The command stops before step 1 when a required value is missing or has the wrong type.

```php
add_filter(
	's3s_divi_migration_cutover_config',
	fn() => [
		'old_theme'           => 'old-theme',
		'new_theme'           => 'new-theme',
		'map'                 => WP_CONTENT_DIR . '/divi-migration.json',
		'plugins'             => [ 'ws-form', 'outstand-carousel', 'outstand-accordion', 'divi-migration' ],
		'required_files'      => [ 'wp-content/mu-plugins/site-support/plugin.php' ],
		'page_template_ids'   => [ 12, 34 ],
		'page_template'       => 'page-with-title',
		'classic_types'       => [ 'post', 'page' ],
		'form_shortcode'      => '[et_bloom_inline optin_id="optin_1"]',
		'verification_option' => 'site_google_site_verification',
	]
);
```

| Key | Required | Use |
|---|---|---|
| `old_theme` | yes | Theme active before the cutover. A child theme of it also passes. |
| `new_theme` | yes | Theme that step 5 activates. |
| `map` | yes | Absolute path of the migration map. |
| `plugins` | no | Plugins that step 3 activates. Each must be installed. |
| `required_files` | no | Files that step 4 checks, relative to `ABSPATH`. |
| `page_template_ids`, `page_template` | no | Pages that get the template in step 7. |
| `builder_types` | no | Post types of the builder pass. Default: `post,page,product,et_pb_layout,et_header_layout,et_body_layout,et_footer_layout`. |
| `classic_types` | no | Post types of the classic pass. Empty skips it. |
| `include_classic_editor_types` | no | `true` passes `--include-classic-editor-types` to every `convert` pass of step 8, so posts whose post type does not use the block editor, such as WooCommerce products, also convert. Default: `false`, which skips them with the status `skipped: no block editor`. |
| `form_shortcode` | no | Shortcode for step 9. Empty skips the step. |
| `verification_option` | no | Option for step 10. Empty skips the step. |
| `runtime_options` | no | More option name patterns (`*` matches any text) that the option check of a dry run does not count, such as a plugin's notice options. |

### Site fixes

Content fixes that the conversion cannot do go on the `s3s_divi_migration_cutover_fixes` action. Step 13 fires it in a new process, after the conversion. The callback gets `$dry_run` and a `Cutover\Fixes` object. Read post content with `$fixes->content( $id )` and change it with `$fixes->update( $id, $content, $note )`. In a real run `update()` saves the post and keeps its status and dates. In a dry run it saves nothing, and the next `content()` call returns the changed text. In a cutover dry run, `content()` returns the content that step 8 would save, so the fixes see the converted content. The command lists each change with the post ID, the note and the length before and after. Log other output with `WP_CLI::log()`, and stop the run with `WP_CLI::error()`. Make each fix safe to run twice.

```php
add_action(
	's3s_divi_migration_cutover_fixes',
	function ( bool $dry_run, \S3S\WP\DiviMigration\Cutover\Fixes $fixes ): void {
		$content = (string) $fixes->content( 123 );
		$fixes->update( 123, str_replace( 'Lorem', 'Ipsum', $content ), 'replace the old name' );
	},
	10,
	2
);
```

`wp divi-migration fixes --dry-run` runs the fixes alone without saving. A fix that reads the database without `$fixes->content()` sees the content as it is now: before the conversion in a dry run.

## Theme kit

The `kit/` folder holds the theme parts that every converted Divi site needs: stylesheets with Divi 4.9.11's layout and text defaults for the blocks that `convert` writes, the style variation partials it names (`section`, `section-fullwidth`, `row`, `row-inner`, `text`), a theme.json fragment, and PHP modules for post image crops, 270-character excerpts, classic menus in Navigation blocks, Buttons justification, the comment form, old page links of post lists, WooCommerce's classic cart, checkout and notices, and the opt-in block styles. `theme-kit` copies it into a theme, so the theme keeps working after the plugin is removed:

```sh
wp divi-migration theme-kit wp-content/themes/acme-theme --namespace='Acme\Theme' --dry-run
wp divi-migration theme-kit wp-content/themes/acme-theme --namespace='Acme\Theme'
```

- PHP files go to `includes/DiviCompat/` (`--php-dir`) in the namespace `<namespace>\DiviCompat`, with the theme's text domain (`--text-domain`, default the `Text Domain` header of style.css) and hook prefix (`--prefix`, default the text domain with underscores).
- Stylesheets go to `assets/css/divi-compat/` (`--css-dir`), partials to `styles/`. The copy also writes `index.bundle.css`, one file with all the imported styles, for a theme without a build.
- `--woocommerce=classic` (the default when WooCommerce is active) writes theme templates for the shop, products, product categories, tags and attributes, and product search. They hold the `woocommerce/legacy-template` block, which renders WooCommerce's classic templates. `--woocommerce=blocks` writes none, so WooCommerce's block templates render. The theme's `woocommerce/` overrides stay. With `--map`, the map's `woocommerce` value is the default mode, and a different `--woocommerce` stops the command. The map's value also sets what `convert` does with the cart, checkout and account shortcodes.
- The command writes nothing when a file exists with other contents, unless `--force` is passed. A file with the same contents is `unchanged`. A template or template part of the theme with other contents is `kept`: the copy leaves it, also with `--force`. To get the kit's copy, delete the file and run the command again with `--templates`.
- In a theme that already has the kit, a missing template or template part is `skipped`, so a removed file does not come back. Pass `--templates` to copy it. When the theme has none of the WooCommerce templates, `--woocommerce=classic` copies them without `--templates`.
- It does not change `functions.php` or `theme.json`. It prints the lines to add, and the path of `kit/theme.json` to merge. Set the fragment's `settings.custom.kit` values to the Divi site's options. The command prints the values of the slide titles and of Divi's module customizer: the converted blocks hold no customizer sizes, only classes such as `has-divi-cta-title-size`, and `blocks/module-sizes.css` styles them with these values.

The skill's `references/theme-kit.md` lists each file and the Divi default it uses.

## Leftovers

A converted site still holds the data of Divi and of the other Elegant Themes products: post meta, options, user meta, the Divi Library and Theme Builder posts, their taxonomies, tables, cron events and the `et-cache` folder. `leftovers` reports it, and `cleanup` deletes it once the owner accepts the migration.

```sh
wp divi-migration leftovers
wp divi-migration cleanup --dry-run
wp divi-migration cleanup --export=$HOME/pre-cleanup.sql
```

The report puts each stored name in a group:

| Group | Holds | Kept while |
|---|---|---|
| `monarch` | Monarch options, share counts and its stats table | the Monarch plugin is active |
| `bloom` | Bloom options, among them the email provider accounts, and its stats table | the Bloom plugin is active |
| `divi` | Builder and theme meta, options, theme mods (also of child themes), Library and Theme Builder posts and terms, the split test table, cron events, `et-cache` and `uploads/et_temp` | the Divi or Extra theme, or the Divi Builder plugin, is active |
| `et-core` | Elegant Themes account, update, support center and safe mode data, and `et_` transients | any Elegant Themes product is active |
| `other` | `et_` names that no other group lists | any Elegant Themes product is active |
| `backup` | The original content that `convert` keeps for `reset`, and the form map that lets `convert` reuse its forms (`s3s_divi_migration_forms`) | always, unless `--include-backup` |

Each row of the report has the action that `cleanup` takes: `delete`, or `keep:` and the reason. Read the `other` group before a cleanup: a site can hold `et_` names that the list does not know. Add them, or a group of your own, with the `s3s_divi_migration_leftovers` filter. A name with a trailing `*` matches a prefix (post meta, user meta and options only). A group that comes before another one wins the names both match.

```php
add_filter(
	's3s_divi_migration_leftovers',
	function ( array $groups ): array {
		$groups['divi']['option'][] = 'et_custom_setting';

		return $groups;
	}
);
```

The code scan finds code that still reads Divi data or styles Divi markup: quoted `et_` names, Divi functions, Divi taxonomy names, Divi CSS classes and Divi layout IDs such as `#main-content`. It reads the active theme and its parent, the paths that the `s3s_divi_migration_leftovers_scan_paths` filter adds, and the paths given to the command. It follows symlinked folders and reads each folder once. It skips `node_modules`, `vendor` and hidden folders, folders it cannot read, source maps and files over 2 MB. Add more patterns with the `s3s_divi_migration_leftovers_code_patterns` filter.

`cleanup`:

- Stops before it deletes anything when the code scan finds a hit. Change that code first. A dry run lists the hits and goes on, and ends with exit code 1.
- Needs `--export=<file>`, which exports the database to a new file with mode 600 outside the web root, the WordPress directory and the content directory, or `--skip-export` when a backup of the site exists. The folder of the file must exist; symlinks and `..` in it are resolved before the check.
- Stops a real run before it deletes Divi data while posts still hold Divi shortcodes (`[et_pb_`), and lists the first post IDs. Revisions, trashed posts, auto-drafts and the Divi post types do not count. A dry run warns and ends with exit code 1. `--allow-divi-content` skips the check.
- Lists the items that it deletes, then asks for the site URL. `--yes` skips the question.
- Deletes in this order: Divi posts (with their meta and terms), Divi terms, post meta, user meta, options, cron events, tables and folders. A Divi taxonomy is registered for the time of the deletion, because `wp_delete_term()` needs it.
- Checks after each meta key and option that no row is left. A row that is left counts as a failure, and the command ends with exit code 1.
- Keeps user meta on a multisite network, and the folders outside `uploads/` such as `et-cache`, because every site of the network shares them.
- `--group` limits the run to some groups. `--include-backup` also deletes the backups and the form map. After that, `reset` cannot restore a post, and `convert` creates new forms.

## Customization

### Conversion rules

The `s3s_divi_migration_rules` filter receives the rules, keyed by shortcode tag. A rule implements `S3S\WP\DiviMigration\Rules\Rule`:

```php
add_filter(
	's3s_divi_migration_rules',
	function ( array $rules ): array {
		$rules['et_pb_slider'] = new My_Slider_Rule();
		return $rules;
	}
);
```

A rule that also implements `S3S\WP\DiviMigration\Rules\Covered` declares the settings it reads, for `analyze --coverage`. Without it, the report lists the module's settings as `ignored`. A rule that converts into a target can also implement `S3S\WP\DiviMigration\Rules\Targeted`, so its declarations follow the target that the converter picks.

### Targets

Pick a target per kind with `targets` in the map, or through the settings:

```php
add_filter(
	's3s_divi_migration_settings',
	function ( $settings, array $options ) {
		$settings->targets = [
			'accordion' => 'core-accordion',
		];
		return $settings;
	},
	10,
	2
);
```

Or add a target for another block plugin. The rule reads the Divi module into data (`CarouselData` with its `Slide`s, or `AccordionData` with its `AccordionItem`s), with the content blocks of each slide or item ready-made; the target only builds the outer blocks. A carousel target implements `S3S\WP\DiviMigration\Targets\CarouselTarget`:

```php
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Targets\CarouselData;
use S3S\WP\DiviMigration\Targets\CarouselTarget;

class My_Carousel_Target implements CarouselTarget {

	public function blocks(): array {
		return [ 'my/carousel', 'my/slide' ];
	}

	public function build( CarouselData $carousel ): array {
		$slides = [];

		foreach ( $carousel->slides as $slide ) {
			$slides[] = Spec::block( 'my/slide', [ 'style' => $slide->style ], $slide->blocks );
		}

		return [ Spec::block( 'my/carousel', [ 'autoplay' => $carousel->autoplay ], $slides ) ];
	}
}

add_filter(
	's3s_divi_migration_targets',
	function ( array $targets ): array {
		// Put the target first, so `auto` prefers it when its blocks are registered.
		$targets['carousel'] = [ 'my-carousel' => new My_Carousel_Target() ] + $targets['carousel'];
		return $targets;
	}
);
```

An accordion target implements `AccordionTarget` the same way, and a table target `TableTarget`, which builds one block from `TableData` (sections of `TableCell`s, the table and caption attributes). A form target implements `FormTarget` and registers under the `form` kind: its `build( FormData $form, bool $create = true )` method rebuilds a `FormData` (key, label, fields, submit text, success message, email addresses, label visibility and submit button width) in the form plugin and returns the block that shows it, or `null` when it cannot create the form; its `error()` method returns why the last form could not be created. `Targets\Css::color()` turns a preset reference into CSS, and `Targets\Css::accordion_states()` writes the closed and open state colors for an item.

### Settings

The `s3s_divi_migration_settings` filter receives two arguments: the settings and `$options`, Divi's `et_divi` theme options array. The settings come after the map: the default gutter, the class names of the layout blocks, the image size slugs of blog post images, the sidebar template part slug, the target per kind (`carousel`, `accordion`, `table` and `form`) and the menu mode.

## Agent skill

The `skill/` folder holds `wp-divi-migration`, a Claude Code skill that guides a whole Divi to block theme migration and runs the commands of this plugin. It needs the `wp-design-to-block-theme` skill from [s3rgiosan/wp-skills](https://github.com/s3rgiosan/wp-skills). The plugin ZIP leaves it out.

See [skill/README.md](skill/README.md) to install it.

## Tests

`npm run test:gallery` runs the unit tests of the gallery tools (`tests/gallery/*.test.js`), and `npm run test:kit` the tests of the theme kit styles (`tests/kit/*.test.js`), with Node's test runner. The browser tests start headless Chromium and skip when it cannot.

`tests/e2e/serializer.spec.js` checks the server markup against the block editor for a set of fabricated block specs: each must parse valid, into the same blocks and attributes as the editor's markup. A spec with an `expected` key is compared with that markup instead: the `[caption]` specs, which follow what WordPress prints. It runs against an existing site with the plugin active:

```bash
npm install && npx playwright install chromium-headless-shell
WP_BASE_URL=https://example.test WP_CLI="wp --path=/path/to/wordpress" npm run test:e2e
```

Environment variables:

- `WP_BASE_URL`: the site URL (default `http://localhost:8888`).
- `WP_USERNAME`, `WP_PASSWORD`: the administrator login (default `admin` / `password`).
- `WP_CLI`: the command that runs WP-CLI on the site (default `wp`), such as `wp --path=/var/www/html` or a container wrapper.
- `DIVI_MIGRATION_SPECS`: the fixtures path as WP-CLI reads it (default `wp-content/plugins/divi-migration/tests/e2e/fixtures/specs.json`, relative to the WordPress root).
- `DIVI_MIGRATION_SKIP_BLOCKS`: comma-separated block names whose specs may be skipped because the editor does not register them.

A spec for a block the editor does not register fails the test, unless the block is in `DIVI_MIGRATION_SKIP_BLOCKS`. The fixtures use `outstand/*` blocks (Outstand Carousel and Outstand Accordion), `flexible-table-block/table` and the `core/accordion` blocks. Install those plugins, or list the blocks to skip:

```bash
DIVI_MIGRATION_SKIP_BLOCKS="outstand/carousel,outstand/slides,outstand/slide,outstand/carousel-navigation,outstand/carousel-pagination,outstand/accordion,outstand/accordion-item,outstand/accordion-header,outstand/accordion-icon,outstand/accordion-panel,flexible-table-block/table" npm run test:e2e
```

The PHPUnit tests in `tests/phpunit/` run the `convert` and `reset` commands, the raw handler and the Divi parser against fabricated content. They need a test database and the WordPress test library. The `wp-phpunit/wp-phpunit` development package provides the library. Install the development dependencies, then run the tests on a WP Container site, or point `WP_PHPUNIT__TESTS_CONFIG` to a `wp-tests-config.php` that sets `ABSPATH` to a WordPress core directory and defines the database constants. `.github/workflows/tests.yml` shows a complete config. `WP_TESTS_DIR` points to another test library and takes priority.

```bash
composer install
wpc test <site>
# or
WP_PHPUNIT__TESTS_CONFIG=/path/to/wp-tests-config.php composer test
```

The tests need the development packages in `vendor/`. After the tests, restore a runtime-only `vendor/` before you commit it:

```bash
composer install --no-dev -o
```

If development packages remain in `vendor/`, remove them:

```bash
git clean -fd vendor && git checkout -- vendor/composer/
```

The stylelint check for the kit CSS runs with `npm run lint:css`. It uses the rules of `@wordpress/scripts`, and the Lint workflow runs it.

## Changelog

All notable changes to this project are documented in [CHANGELOG.md](https://github.com/s3rgiosan/divi-migration/blob/main/CHANGELOG.md).

## License

This project is licensed under the [GPL-3.0-or-later](https://spdx.org/licenses/GPL-3.0-or-later.html). See the [LICENSE](LICENSE) file for details.