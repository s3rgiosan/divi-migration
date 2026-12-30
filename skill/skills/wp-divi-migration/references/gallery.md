# Module gallery and style probe

The gallery checks every converter rule against Divi in minutes: one page of fabricated Divi content per module family, rendered on the Divi copy and on the converted copy, with the box and the computed styles of each module case compared side by side. Run it after each converter release and on each site before a full run. Most findings of a full run are one element's computed style or one page's render, and the gallery finds them without a full run.

## What the gallery holds

`wp divi-migration gallery seed` creates, on the site where it runs (a site whose environment type is `production`, the WordPress default, needs `--allow-production`):

- the page `dm-gallery` and, under it, one published page per fixture in the plugin's `gallery/fixtures/` folder (`dm-gallery/text`, `dm-gallery/button`, ...);
- the placeholder media in `gallery/media/` (three images and a short video), in the media library, which the image, gallery and other modules show;
- three posts in the category `dm-gallery`, which the blog modules list;
- four projects in the project category `dm-gallery-projects`, each with a featured image, which the portfolio and filterable portfolio modules list;
- the menu `DM Gallery menu`, which the menu modules show.

Each module without a `_builder_version` gets Divi 4.9.11, as Divi saves it, so Divi's settings migrations do not run. A case for an old settings format sets an older version on its modules (the `dmg-row-old-*` rows and their columns use 3.0.47), so Divi and the converter both migrate it.

### Site requirement: the project post type

Divi registers the `project` post type and the `project_category` taxonomy. The projects need them on both sites:

- On the source, Divi is active, so `seed` creates the projects.
- On the target, the block theme or the site plugin must register both, with the same names, as the site needs after the migration anyway (`module-map.md`, portfolio). Without them, the converted Query Loops list nothing. `seed` on a site without them skips the projects with a warning, and `remove` cannot delete the project category.

Every module case has the CSS class `dmg-<module>-<case>` in Divi's CSS Class setting (`module_class`), such as `dmg-text-styled` or `dmg-button-responsive`. Divi prints the class on the module's element, and the converter keeps it in the `className` of the block that holds the module, so the probe finds the same case on both sites. A module that falls back (such as the contact form without a form plugin) loses the class, and the diff reports it as not found. The cases cover each module that has a converter rule, with the common settings: alignment, text colors, font sizes and weights, padding and margin, backgrounds, borders and radii, button styles, and tablet and phone values. `structure` holds sections, rows and columns.

Each item has the post or term meta `_s3s_divi_migration_gallery`. `wp divi-migration gallery remove` deletes exactly the items with that meta, with their files and menu items. Posts that `convert` creates from the gallery pages, such as synced patterns or Navigation posts, are not gallery items and stay.

`seed` leaves existing items as they are, so a second run creates only what is missing and keeps converted pages converted. To load changed fixtures, run `remove`, then `seed`. The pages and posts get the current user as author when that user may post unfiltered HTML, or else the first administrator. `convert` saves with the author's filters, so this keeps the markup as a real page keeps it.

Seed only copies. Never seed production. Remove the gallery from both copies before a copy goes live.

## Tools

The probe, the diff and the one-command run are Node scripts in the plugin repository: `tests/gallery/probe.js`, `tests/gallery/diff.js` and `tests/gallery/run.js`. The release ZIP leaves `tests/` out, so run them from a checkout of the plugin at the same version as the plugin on the sites. They use the first of `@playwright/test`, `playwright` and `playwright-core` that is installed, and its Chromium. The repository has `@playwright/test` as a dev dependency:

```bash
npm install
npx playwright install chromium
```

## One command

`tests/gallery/run.js` (`npm run gallery -- <options>`) runs steps 1 to 5 of the procedure below in one command and prints the diff. Use it for each converter release and for each new site.

Two sites, the Divi copy (source) and the converted copy (target):

```bash
npm run gallery -- --source=<source URL> --source-wp="wp @source" \
  --target=<target URL> --target-wp="wp @target" --map=<map path on the target> --out=./capture/gallery
```

One site, with Divi active and the block theme installed with the theme kit:

```bash
npm run gallery -- --source=<URL> --source-wp="wp --path=<WordPress path>" --theme=<block theme> --out=./capture/gallery
```

- `--source-wp` and `--target-wp` are the commands that run WP-CLI on each site: an alias, `--path`, `--ssh` or a container wrapper. No shell runs them; quotes group words. The target values default to the source values.
- Two sites: the command seeds and captures the source, seeds the target (a copy made after the source seed already has the pages), converts the gallery pages on the target with `--map`, captures the target and compares.
- One site: give `--theme`. The command seeds and captures the site with its active theme (Divi), activates the block theme, converts and captures, compares, then restores the gallery pages (`reset --force`) and the theme it found. It stops when the block theme is already active. The restore skips the gallery pages that have no backup (pages that `convert` did not convert) and prints their IDs.
- `convert` runs with `--include-classic-editor-types`, so the gallery pages convert also on a site where the classic editor is on for pages (Classic Editor with `classic-editor-replace` set to `replace`). It runs as the user in `--user` (ID, login or email), by default the first administrator by ID, which is also the author that `gallery seed` gives the gallery. WS Form creates the contact forms only for a user who may.
- The command stops with exit code 2 when the target has no gallery pages, and when `convert` converts none of them; `convert.csv` gives the status of each page. It prints how many pages converted, and as which user.
- A warning lists the pages with cases that did not convert, with the reason: a page that `convert` skipped, a block type that is not registered, a module without a plugin, or slides that stack because no carousel block is active. The comparison cannot check those cases. Activate the plugins of the site's targets (carousel, accordion, forms, tables) on the target, then run again.
- `--skip-source` reuses `<out>/source.json`, for a new converter version while the source and the fixtures stay the same.
- It passes the probe options (`--widths`, `--pages`, `--hide`, `--auth`, `--concurrency`, `--timeout`) and the diff options (`--tolerance`, `--box-tolerance`, `--ignore`) on.
- The seed line counts only gallery items. A kind that the seed skips, such as the projects on a site without Divi's `project` post type, is named after the counts.
- It writes `source.json`, `target.json`, `convert.csv` and `diff.md`/`diff.json` in `--out` (default `gallery-run`), prints the time of each step, and exits with the diff's code (0 when the captures match, 1 when they differ), or 2 when a step fails.

The 27 gallery pages at the three default widths take about a minute and a half on a local site.

## Run it for a site

The gate item "module gallery check" runs `run.js` in one-site mode against the site's converted theme. It needs:

- A checkout of the plugin at the version that runs on the site (`tests/` is not in the release ZIP), with `npm install` and `npx playwright install chromium` done on the machine that runs the command. The probe drives a real browser, so that machine needs Chromium and its system libraries (`npx playwright install --with-deps chromium` on Debian or Ubuntu).
- A copy of the site (never production) where the Divi theme or the child theme is active, the plugin is active, and the block theme built on the theme kit is installed. The copy must also register the `project` post type and `project_category` taxonomy (see "Site requirement" above).
- The URL the browser reaches and a WP-CLI command that runs on that copy, such as `ddev wp` from the project folder or `wp --path=<WordPress path>`.

Run it from the plugin checkout:

```bash
wp theme activate <divi or child theme>     # skip when it is active already
npm run gallery -- --source=<site URL> --source-wp="wp --path=<WordPress path>" \
  --theme=<block theme slug> --map=<map path on the site> --out=./capture/gallery
wp divi-migration gallery remove
```

The first command makes Divi the active theme, as the run requires. The run seeds, captures with Divi, activates the block theme, converts the gallery pages with the site map, captures again, diffs, then restores the Divi pages and the theme it found. It prints the time of each step. The default widths take about a minute and a half for the 27 pages on a local site; the seed, convert and theme steps add to that.

Outputs, in `--out`: `source.json`, `target.json`, `convert.csv`, `diff.md` and `diff.json`. Exit code 0 means the captures match, 1 means they differ, 2 means a step failed. Read `diff.md` with "Reading the diff" below. The gate passes when each remaining difference has a decision: a rule fix, a theme kit entry, or an accepted loss in the map's `accepted` list or the tracker.

Run `gallery remove` before the copy goes live: the gallery pages and media are not site content.

## Procedure

Use the two copies of the parity loop (`parity.md`, "Setup"): the Divi copy (source) and the copy where the block theme is active and content converts (target). Run the plugin version under test on both.

1. On the source, with Divi active, create the gallery:

   ```bash
   wp divi-migration gallery seed --allow-production
   ```

2. Capture the source:

   ```bash
   node tests/gallery/probe.js --url=<source URL> --out=./capture/gallery-source.json
   ```

3. Convert the gallery on the target. When the target was copied from the source after step 1, the gallery pages are Divi content there, and the normal `wp divi-migration convert` run converts them with the rest. Otherwise seed the target, then convert only the gallery pages, with the block theme active and the same map as the site run:

   ```bash
   wp divi-migration gallery seed --allow-production
   ids=$(wp divi-migration gallery list --kind=page --format=ids) && wp divi-migration convert $ids --map=<file> --include-classic-editor-types --user=<admin>
   ```

4. Capture the target:

   ```bash
   node tests/gallery/probe.js --url=<target URL> --out=./capture/gallery-target.json
   ```

5. Compare:

   ```bash
   node tests/gallery/diff.js ./capture/gallery-source.json ./capture/gallery-target.json --out=./capture/gallery-diff
   ```

6. When the work on the copies is done, remove the gallery from both:

   ```bash
   wp divi-migration gallery remove
   ```

After a converter change, run the `convert` command of step 3 again on the target, then repeat steps 4 and 5. Each conversion starts over from the Divi content that the first one kept. The source capture stays valid while the source and the fixtures do not change.

In zsh, `$(...)` does not split words: write `${=IDS}` for a variable that holds the IDs, or run the command in bash.

### Probe options

- `--widths=1440,900,390`: viewport widths (the default). 900 sits between Divi's 767px and 980px breakpoints. Use the same widths on both sites.
- `--pages=text,button`: capture only these gallery pages.
- `--hide=<selectors>`: also hide the site's own overlays. The probe hides common cookie banners and the admin bar.
- `--auth=<user:password>`: HTTP basic authentication.
- `--concurrency=4`, `--timeout=60000`: pages loaded at the same time, and the page load timeout in milliseconds.

The probe loads each page from `<URL>/?pagename=dm-gallery/<page>`, which works with any permalink structure. It stops animations and transitions, shows Divi's scroll-triggered elements, scrolls through the page so lazy images load, and waits for the fonts and the images before it measures. It prints one line per page and width with the number of cases found and the markers not found.

For each case and width, the probe records the first visible element with the marker class (its `root`): its box (`x`, `width`, `height`) and a fixed list of computed properties (display, colors, background image file, font family, size, weight and style, line height, letter spacing, text transform and decoration, text alignment, padding, margin, border widths, styles, colors and radii, box shadow, opacity). It records the same for the first five visible elements of each role inside the root (eight for `text`): `heading` (h1 to h6), `text` (p, figcaption, and text outside elements), `link` (a, button, submit input), `image` (img, with its file name), `item` (li), `field` (form fields) and `media` (video, iframe). The root itself is the first part of its role when it has one: Divi prints a button's class on its link, and the block on the Buttons wrapper. Text outside elements, such as the text next to the image in Divi's caption box, is a `#text` part: a browser puts it in an anonymous block box, so the part has the content box of its container, no padding, margin, border or background, and the container's inherited styles. When the text and its inline elements are all of the container's content, the container is the box of the text, as a paragraph is, and the part takes the container's margins: a converted meta line (a group of inline blocks and plain text) pairs with Divi's meta paragraph. A container shown inline is part of the run of the box around it and has no run of its own. Its height is the height of its line boxes, as for a paragraph: the number of lines times the container's line height (the glyph box height with `line-height: normal`). Parts match by role and text first: a part pairs with the first part of its role on the other side with the same text (or a text that starts with it, from 10 characters). The other parts match by role and order, because Divi's wrappers and the block markup differ. The vertical position is not recorded: headers and page titles differ between the themes.

## Reading the diff

The console output has one block per case and one line per width and element. Each line lists the properties that differ, as `<property> <source> -> <target>` (lines shortened here):

```
dmg-text-styled (text)
  1440  root         x 180px -> 397.5px; width 1080px -> 645px; text-align center -> start; margin-top 0px -> 19.2px
  1440  heading#1 h2 width 996px -> 561px; line-height 36px -> 40.5px; letter-spacing 1px -> -0.1px; padding-bottom 10px -> 0px
   900  heading#1 h2 font-size 36px -> 29.9882px
dmg-contact-form-default (contact-form)
  1440  case         found yes -> no
```

- `root` is the case's element. `heading#1 h2` is the first visible heading in it, an `h2` on the source. `text#3 p (target text#2 figcaption)` names both parts when their labels or tags differ.
- A part's `x` is measured from its root, so a case that moves as a whole reports the move once. A part's difference that the root has with the same values, within the tolerance (an inherited font family, color or line height), is reported on the root only.
- `found yes -> no` on `case`: the target has no element with the marker. The module converted into a block without the class, or into a fallback. Without a form plugin, the contact form becomes a hidden placeholder and reports this.
- `found` on a part: the part has no partner on the other side, by text or by order. The value shows the part's text, or `(no text)` for an empty heading, paragraph, link or list item. Parts without text (empty paragraphs, images) pair in their order, so a missing one can shift the later ones of its role.
- `visible yes -> no`: the element shows on the source and is hidden on the target at this width. Compare Divi's `disabled_on` setting with the block's viewport visibility.
- `tag h2 -> h3`: a heading level changed.
- `src`: the image file differs. Size suffixes (`-300x200`, `-scaled`) are ignored.
- `text-align` treats `start` as `left` and `end` as `right`, because the gallery pages are left to right.
- Colors print as hex, with the alpha as `#rrggbbaa`, and a fully transparent color as `transparent`.
- The map cases (`dmg-map-*`, `dmg-fullwidth-map`) compare the map box only. Divi draws its map with the Google Maps API and the site's key, and the converted page loads an OpenStreetMap iframe, so the tiles differ.

The summary at the end counts the case captures, the cases that differ and the missing ones, and lists the most frequent properties. A property that differs in every case (a font family, a base font size, the content width) is a theme setting: fix it in theme.json or the stylesheet, not in a rule. A difference in only the cases with a given setting (`dmg-text-styled` but not `dmg-text-basic`) points to the rule that converts the setting.

`--out=<path>` writes `<path>.md`, a table per case grouped by page, and `<path>.json`, every difference with its page, case, width, element, property and both values (default `gallery-diff`). The diff exits with 0 when the captures match, 1 when they differ, a page did not load or no case was compared, and 2 on a usage or read error.

### Diff options

- `--tolerance=1`: pixels and color channel steps that count as equal, for rounding.
- `--box-tolerance=2`: pixels of box position and size that count as equal.
- `--ignore=<properties>`: leave out properties, such as `--ignore=font-family,letter-spacing` while the theme's fonts are still open, or `--ignore=x,width,height` to read styles only.
- `--pages=<names>`: compare only these gallery pages.

Two captures of the same site match with the default tolerances, so every reported difference comes from the site or the conversion, not from the probe.

## Limits

- The gallery checks module settings, not a site's content. A site's own child-theme CSS, Global Presets and custom code still need the full parity loop (`parity.md`).
- Each case is one element and its first parts. Pseudo-elements (Divi's icons and toggle arrows) and hover states are not measured.
- A Divi slider shows only its active slide, so the later slides are not measured on the source.
- The cases use fabricated text and placeholder media. Their values are typical settings, not a site's values: add a fixture with the site's own settings when a finding needs them.
