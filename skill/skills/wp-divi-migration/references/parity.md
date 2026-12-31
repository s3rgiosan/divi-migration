# Parity loop

## Setup

- **Before:** the Divi site, untouched.
- **After:** a copy with its own database (a branch environment), where the theme is active and content is converted. Iterate there; restart from the Divi content when a rule changes (the converter re-converts from its backup).

## Guard the copy

The copy holds the live site's settings, so it can send mail to customers and call live services. Stop both with a must-use plugin before you work on the copy (workflow step 0). Copy `assets/copy-guard.php` from this skill, as it is, to `wp-content/mu-plugins/copy-guard.php`:

```bash
cp <skill dir>/assets/copy-guard.php wp-content/mu-plugins/copy-guard.php
```

- `pre_wp_mail` receives `null` and the `wp_mail()` arguments. Any value other than `null` stops `wp_mail()`, which returns that value.
- `pre_http_request` receives `false`, the request arguments and the URL. Any value other than `false` stops the request: return a `WP_Error` to block it, and return `$response` to let it run.
- The allowlist holds the copy's own host (cron and loopback requests), `*.wordpress.org` (updates and translations) and the oEmbed hosts that the content embeds. Add a host only when the copy needs it. Core fetches YouTube and Vimeo embeds from `www.youtube.com` and `vimeo.com`.

An SMTP catcher such as Mailpit is not enough. It catches only mail that PHP sends through SMTP or `sendmail`. A mail plugin with an API mailer sends each message over HTTPS to the provider's API. WP Mail SMTP's Gmail mailer, for example, uses the Google API client with its own HTTP library, so `pre_http_request` does not see it either. `pre_wp_mail` stops it, because WP Mail SMTP keeps core's `wp_mail()`. A plugin that replaces the pluggable `wp_mail()` skips `pre_wp_mail`: disable its mailer in its settings instead.

Also remove the live keys from the copy (payment, mail, analytics, form services). A service SDK with its own HTTP library goes around `pre_http_request`.

## Test routes

Pick the routes from the content, not by hand. A route list of a few builder pages misses the classic posts and most setting families, so a theme fix tuned on those pages can break the rest of the site. Run `routes` with the migration map on the Divi site, or on the copy while Divi is active: it reads converted posts from their backup, and Divi's `project` post type has routes only while Divi registers it.

```bash
wp divi-migration routes --map=divi-migration.json
wp divi-migration routes --map=divi-migration.json --format=paths > routes.txt
```

- A family is a module type, or a row of `analyze --coverage` with a use that changes the page: a module, setting family and variant (desktop, tablet, phone, hover, sticky), a page setting or a shortcode. Classic content (no Divi modules, no blocks) adds a family per post type with classic posts, and one per feature: `images`, `floated images` (an image aligned left or right in a paragraph with text), `captions`, `galleries`, `embeds`, `lists`, `tables`, `headings`, `quotes`, `shortcodes`.
- A route is a published post without a password, of a viewable post type, other than the posts page. `--post_type` defaults to every viewable public post type except attachments, products included.
- A Theme Builder layout adds its families to the URL where its template applies: the first published URL that a condition of the template matches. The default template's layouts use the 404 page, unless another template claims it. Divi picks one template per URL by priority, so check that each layout route shows its layout. A Library item has no route of its own: its families count where a post holds the module.
- The pick takes the route with the most families that no route shows yet, then the route with fewer modules, then the most recent one. The `covers` column lists the families each route adds.
- The table format ends with the families without a route and the posts that hold them (drafts, private posts, Library items, unused layouts). Decide each one: publish a sample on the copy, check it in the module gallery (`gallery.md`), or accept it. `--gaps` prints that list alone.
- `--max=<n>` caps the routes; the families it leaves out say `over the route limit (--max)`.

Add the site-wide routes that no post gives by hand: an archive, search, 404, and the WooCommerce shop, cart, checkout and account pages. Run `routes` again after the content changes.

## Each pass

1. Capture before and after for each route with core `scripts/capture.mjs`, at desktop, tablet and phone widths with `--breakpoints 1440,900,390` (the script's default is `390,768,1280`; 900 sits between Divi's 767px and 980px breakpoints). Use the same breakpoints on both sites. The script scrolls each page before it captures. Hide cookie banners and other overlays in both. Run these from the working folder outside the theme:

   ```bash
   node <core>/scripts/capture.mjs --routes routes.txt --base <divi-url> --breakpoints 1440,900,390 --out ./capture/before \
     --header "#top-header, #main-header" --main "#main-content"
   node <core>/scripts/capture.mjs --routes routes.txt --base <copy-url> --breakpoints 1440,900,390 --out ./capture/after
   ```

   Sites on `.test`, `.localhost`, `localhost` and `127.0.0.1` need no flag for HTTPS certificates. For a remote HTTPS site with an untrusted certificate, add `--insecure`.

   Divi has no `<main>`, and its top bar (`#top-header`) is a `div` beside `<header id="main-header">`. `--main` and `--header` (core 1.6.0 or later) give the Divi capture the same sections as the block theme: one header, the content sections, the footer. Without them, `compare.mjs` reports a wrong section count and a short header on every route. A child theme or a Theme Builder header can use other elements: check the selectors on the Divi page first.

   An image can be blank in a screenshot while `network-<w>.json` lists no failed request. The cause is not known. Before you record a missing image as a difference, capture that route again and compare the two screenshots. When the image is blank again, look for its URL in `dom-<w>.html` and open it.

   At 980px and below, Divi pads `#main-header` (20px). A block header that pads an inner group reports a header padding difference with the same height. Accept it when the heights match.

2. Compare with core `scripts/compare.mjs`. Pair route folders whose slugs differ with `--map before=after`. Read the screenshots side by side as well: a missing section shows as a height difference long before a pixel diff makes sense.

   ```bash
   node <core>/scripts/compare.mjs ./capture/before ./capture/after
   ```
3. For each difference, find its layer:
   - a theme default (spacing, type, color) → theme.json, a variation or the stylesheet;
   - one module's setting not carried over → the converter rule; re-convert;
   - a child-theme style → port it (child-theme.md);
   - content that never converted → the report's fallback list.
4. Measure, don't guess: read computed boxes (`getBoundingClientRect`) and styles of the same element on both sites. Header height, logo box, content column x and width, and the first section's y catch most layout errors.
5. Check the editor: every converted page reopens with no invalid blocks (converter.md, "Checking the result"), and the canvas matches the front end (core `references/editor-parity.md`). Capture the editor and compare it with the front end, then check the cascade order of the theme stylesheet:

   ```bash
   WP_USER=<admin> WP_PASSWORD=<password> node <core>/scripts/capture-editor.mjs --routes routes.txt --base <copy-url> --breakpoints 1440,900,390 --out ./capture/editor
   node <core>/scripts/compare.mjs ./capture/after ./capture/editor --editor
   node <core>/scripts/cascade-order.mjs --routes routes.txt --base <copy-url> --breakpoints 1440,900,390
   ```

   `capture-editor.mjs` follows the same certificate rule as `capture.mjs`: a remote HTTPS site with an untrusted certificate needs `--insecure`.

   On a large site the editor check can run longer than the time limit of the tool that starts it, for example an MCP `exec` call. Remove the exit code file of an earlier run, start the check in the background, and wait for the new file:

   ```bash
   rm -f capture-editor.exit
   nohup sh -c 'WP_USER=<admin> WP_PASSWORD=<password> node <core>/scripts/capture-editor.mjs --routes routes.txt --base <copy-url> --breakpoints 1440,900,390 --out ./capture/editor > capture-editor.log 2>&1; echo $? > capture-editor.exit' > /dev/null 2>&1 &
   ```

   When `capture-editor.exit` exists, read it. `0` means that the capture is complete: run `compare.mjs` and `cascade-order.mjs` as above. Another value means that the capture did not finish: the gate is FAIL, and `capture-editor.log` has the reason.

6. Compare the open phone menu ("Open phone menu", below).

Each gate reports PASS, FAIL or NOT RUN. NOT RUN is never a pass: list it in the hand-over notes with the reason.

## Open phone menu

The captures show each page with its menu closed, so `compare.mjs` does not report a link that is missing from the open menu. Do this check on both sites, at 390px and at 900px, on one route for each header:

1. Open the menu.
2. Run this code in the browser console. It lists the visible links in order:

   ```js
   [ ...document.querySelectorAll( '#mobile_menu a, .wp-block-navigation__responsive-container.is-menu-open a' ) ]
     .filter( ( link ) => link.checkVisibility( { visibilityProperty: true, opacityProperty: true } ) )
     .map( ( link ) => link.textContent.trim() );
   ```

3. Compare the two lists. The links, their order and the submenu items must match. On Divi, the links of the secondary menu come after the primary links (site-parts.md, "Phone menu").
4. Take a screenshot of the open menu on both sites, and compare the colors, the spacing and the text.
5. Close the menu, and check that the page scrolls again.

The phone menu of a menu module, for example in a Theme Builder header, has a number in its ID: `#mobile_menu1`, `#mobile_menu2`. Change the first selector to that ID. With the `slide` and `fullscreen` header styles, the ID is `#mobile_menu_slide`.

## Accepted differences

Some differences are deliberate: animations (counters, entrance effects) dropped, a Divi icon font replaced by an SVG, the mobile menu's "Select Page" label. List each with the reason and show the list to the site owner. Log them in the project's task tracker.

## Hand-over notes

Write `CONVERSION-NOTES.md` in the theme, as the core workflow does (core SKILL.md, step 10). It lists:

- the route and template map;
- the migration map's decisions and who made each one (module replacements, targets, menus, forms);
- the differences accepted at the gates, with the reason;
- each module left as a fallback, and the copy still to supply;
- the gate results, including every NOT RUN and why.

## Cutover notes

`wp divi-migration cutover` does most of the production steps (`cutover.md`: when to run it, its site values, flags and the 13 steps). Hand over these steps, in order:

1. Install and activate the block theme, the site plugin that sets the cutover values (`cutover.md`, "Site values"), the block plugins the content uses and Divi Migration (converter.md; the same ZIP or Composer package as on the copy). The command installs nothing.
2. Check that production runs WordPress 7.1 or later and PHP 8.2 or later (`wp core version`, `wp cli info`), the plugin's minimum versions.
3. Run `wp divi-migration cutover --user=<admin> --dry-run`, read the log, then run it without `--dry-run`. It backs up the database, clears Divi's static CSS cache, activates the plugins, switches the theme, sets the page templates (list the pages without the builder first and put their IDs in the site values: site-parts.md, "Page titles"), runs `site` and `convert` (builder and classic passes, with their reports saved in the log directory), creates the form markup, sets the verification option, deactivates Classic Editor and Bloom, regenerates the missing image sizes and runs the site fixes. Run `wp divi-migration markup` by hand for each opt-in after the first (`cutover.md`: `form_shortcode` holds one shortcode). Block menus are an exception to the core rule of no database IDs in theme files: their Navigation `ref` IDs differ per database, so remap them in the parts.
4. With a form target, `convert` creates the forms. The theme's form helper finds each form by its label (site-parts.md, "Forms in templates and parts"), so check the labels on production. Connect the forms to the email service list.
5. Move the rest of the enabled integration code (site-parts.md, "Integration code"). The command moves only the site verification token.
6. Deactivate Divi, the child theme and the Divi-only plugins and editor switches that the command does not (inventory.md, "Plugins tied to Divi" and "Editor switches"). Production gets the replacements the owner chose on the copy.
7. Run the parity checks against production URLs. Read the shop page's `_wp_page_template` with SQL, not `wp post meta get`: WooCommerce filters the value in a block theme (woocommerce.md, "Templates").
8. After the owner accepts the result, remove the Divi leftovers (converter.md, "Leftovers"): `wp divi-migration leftovers` with the site plugins as paths, then `cleanup --dry-run`, then `cleanup --export=<file outside the web root>`. Delete or change the code that the scan finds first: the site's migration plugin is one such place, so remove it before the real run.
9. Deactivate Divi Migration only after the cleanup.

Deactivating or deleting the plugin keeps the `_s3s_divi_migration_*` post meta (the backups). Deleting it removes its state options and keeps the form map. `reset` is a command of the plugin, so it needs the plugin active: keep it active until the owner accepts. `cleanup --include-backup` deletes this data once the migration is final. It keeps the `_divi_list_excerpt` post meta, which the theme kit reads.
