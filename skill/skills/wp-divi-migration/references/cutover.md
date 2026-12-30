# Cutover command

`wp divi-migration cutover` moves a site from Divi to the block theme in 13 steps, on the copy and on production. It replaces a hand-run list of commands with one command that logs each step, stops on a failure and can resume. Run it after the parity loop has reached parity on the copy (`parity.md`), and run it on production with the same site values.

## When to run it

- Run it on production, after the deploy: the block theme, the site plugin, the block plugins and Divi Migration are installed, and Divi and its child theme are still the active theme. Install the plugins as part of the deploy, because the command does not install anything.
- Run it on the copy first with `--dry-run`, then for real, to rehearse the production run. Compare the counts of the copy run with the production run.
- Do not use it to iterate on the converter or the theme. Use `convert`, `reset` and the parity loop for that.

## Site values

The command has no site values of its own. A disposable site plugin sets them with the `s3s_divi_migration_cutover_config` filter. Without valid values the command stops before step 1 and names the missing ones (`includes/Cutover/Config.php`).

| Key | Type | Use |
|---|---|---|
| `old_theme` | string, required | The theme that is active before the cutover. A child theme of it is also valid. `site` reads its settings (`--theme`). |
| `new_theme` | string, required | Theme that step 5 activates and step 11 checks. |
| `map` | string, required | Absolute path of the migration map. |
| `plugins` | string[] | Plugins that must be installed. Step 3 activates them. |
| `required_files` | string[] | Paths relative to `ABSPATH` that must exist (step 4). |
| `page_template_ids`, `page_template` | int[], string | Pages that get this template in step 7. `page_template` is required when the list is not empty. |
| `builder_types` | string[] | Post types of the builder pass. Default: `post`, `page`, `product`, `et_pb_layout`, `et_header_layout`, `et_body_layout`, `et_footer_layout`. |
| `classic_types` | string[] | Post types of the classic pass. Empty skips the pass. |
| `include_classic_editor_types` | bool | Adds `--include-classic-editor-types` to the convert passes. Default `false`. Set it only when the owner chose blocks for builder products (SKILL.md, step 5). |
| `form_shortcode` | string | Shortcode that step 9 turns into form markup. Empty skips step 9. It holds one shortcode. |
| `verification_option` | string | Option that receives the site verification token in step 10. Empty skips step 10. |
| `runtime_options` | string[] | More option name patterns (`*` matches any text) that the option check of a dry run does not count, such as a plugin's notice options. |

The site plugin also hooks its content fixes to the `s3s_divi_migration_cutover_fixes` action, which receives the dry-run flag and a `Cutover\Fixes` object (hook it with 2 accepted arguments). Step 13 runs them through `wp divi-migration fixes [--dry-run]`, which a site can also run alone. Fixes read post content with `$fixes->content( $id )` and write it with `$fixes->update( $id, $content, $note )`: a real run saves the post with its status and dates, a dry run saves nothing. As `convert` does, the save applies the content filters of the post's author, not of the WP-CLI user: kses strips markup when the author lacks `unfiltered_html`, and custom CSS goes when the author lacks `edit_css`. Step 13 runs `fixes` with the cutover's `--user` (each step passes the `url`, `path` and `user` globals on), and a lone `wp divi-migration fixes` saves the same markup with or without `--user`. In a cutover dry run, `content()` returns the content that step 8 would save, so the dry run shows the changes on the converted content. `reset` restores a post that `update()` changed; a post that a fix saves in another way counts as edited and needs `reset --force`. A fix that reads the database directly sees the unconverted content in a dry run. Fixes log other output with `WP_CLI::log()` and stop the run with `WP_CLI::error()`.

## Command

```bash
wp divi-migration cutover --user=<admin login> [--from=<step>] [--dry-run] [--yes] [--skip-export] [--skip-media] [--skip-convert-check] [--preview-plugins] [--log-dir=<dir>]
```

| Flag | Effect |
|---|---|
| `--user` | The administrator. It is WP-CLI's global parameter, and the command stops when the user is not an administrator. |
| `--from=<step>` | Start at this step (1 to 13). Use it to resume after a stop. |
| `--dry-run` | Print every step and command. Run only read-only checks, the converter's dry runs (step 8) and the fixes' dry run (step 13), in preview processes. End with the option check. See "Dry run" below. |
| `--yes` | Skip the typed confirmation. |
| `--skip-export` | Skip step 1. |
| `--skip-media` | Skip step 12. |
| `--skip-convert-check` | In a real run, skip the builder dry pass of step 8. Use it after you reviewed the output of `--dry-run`. |
| `--preview-plugins` | With `--dry-run`, also load the plugins of step 3 in the preview processes. Use it on a copy, or on production only when those plugins do not install themselves on load. The option check and the table check at the end name any database change. |
| `--log-dir=<dir>` | Log directory. Default `$HOME/divi-cutover-<home host>`. |

A run that includes step 2, or step 10 with `verification_option` set, first checks that `wp eval` works, and stops when it does not. A run with `--from` later than 1 warns when the log directory holds no database export. A real run asks for the site URL and changes nothing until it is typed. The log directory must be outside the web root, the WordPress directory and `wp-content`. A new one gets mode 700 and every file in it mode 600; an existing one must belong to the user and give no access to other users. It holds the log, the database export, the converter reports (`convert-*.json`), the `site` output, the markup output and the state file. Each step runs its WP-CLI calls in new processes, so the new theme is loaded for the conversion in step 8. The log and the screen hide the `content="…"` values and the administrator login.

## Steps

1. Export the database into the log directory, as utf8mb4, so emoji stay when `DB_CHARSET` is `utf8`.
2. Clear Divi's static CSS cache (a warning when Divi is not loaded).
3. Log the Divi Migration version, check that the `plugins` are installed, and activate them.
4. Check the deploy: the new theme is installed, the `required_files` exist, the map is valid JSON. It logs whether site fixes are hooked.
5. Show visitors a maintenance page (status 503, administrators see the site) until step 8 ends, and activate the new theme. The command stops when `sidebars_widgets` differs after the switch (the before and after values stay in the log directory). One difference is accepted: widgets of an area that the new theme does not register, which WordPress moves to the inactive widgets. The log lists them in a warning, and a dry run lists the areas that hold widgets.
6. Deactivate Classic Editor. A plugin that is active for the network stays active here and in step 11, with a warning, because its deactivation changes every site of the network.
7. Set the page template of the listed pages and read the stored value with SQL, because WooCommerce filters the value of the shop page.
8. Convert: `site` (its full output, with the integration code, goes only to a file), a builder dry run, the builder pass, then the classic pass. Each pass uses the map, so its `woocommerce` value decides whether the cart and checkout shortcodes become blocks (woocommerce.md, "Cart, checkout and account pages"). The command stops when a real pass reports a failed post; a failure in a dry pass is a warning. Visitors see the site again after this step.
9. Create the form markup from `form_shortcode` with `markup --portable`, and log the `form_id` values.
10. Copy the Google site verification token from Divi's integration code to `verification_option`. The token never reaches the log.
11. Deactivate Bloom and check that the active theme is the new one.
12. Regenerate the missing image sizes: `wp media regenerate --only-missing --skip-delete --yes`.
13. Run the site fixes.

After a stop in steps 5 to 8, the maintenance page stays for up to one hour. Continue with `--from=<step>`, or show the site with `wp option delete s3s_divi_migration_maintenance`. A conversion pass renews the page every 100 posts. The page covers front-end pages only: the REST API answers during a cutover.

## Failed embeds

A plugin can render each post when it is saved, which requests the post's embeds. Steps 8 and 13 warn for each request that failed: `Post <id>: the embed request failed for <url>`, then a total. The lines come last in the output of the command, also when a site fix stops the run. `Unknown post` means that the plugin rendered without a current post: search the content for the URL. The failure is not saved, so WordPress requests the embed again on the next page view. If that request fails too, WordPress saves the failure and the page keeps a plain link.

For each URL, check that the server can reach the provider and that the video exists, then open the page and look for the player. If the page shows a link after the cause is fixed, run `wp embed cache clear <id>` and purge the page cache. A dry run saves no posts, so it does not find failed embeds. A post that already has a saved answer for the URL makes no request, so it gives no warning. This happens in a second cutover on the same database: check the provider with `wp embed fetch <url> --raw` first.

## Dry run

A dry run changes no content, theme or plugin, and shows what the real run does:

- Steps 8b and 8d run `convert --dry-run` in a preview process that sees the site after step 7: the new theme loads, Classic Editor does not load, and the pages of step 7 read the new template. The plugins of step 3 load only with `--preview-plugins`. Without it, the log says once which plugins were not loaded, and the counts can differ from a real run for content that needs them (for example blocks that only those plugins register). Filters in the process do this (`includes/Cutover/Preview.php`); the database does not change. The counts (`converted`, `skipped`, `failed`, `fallback`) and the `convert-*-dry-run-*.json` reports match the real passes 8c and 8d on the same database. A save that fails, a form that the save pass cannot create, or code that needs an activation hook or the `site` command, can make the real pass differ. Step 8c only prints its command: the real builder pass converts the posts that 8b reports as converted.
- Step 13 runs `fixes --dry-run --preview` in a preview process that sees the site after step 12 (Bloom does not load either). Each fix that uses `$fixes->content()` and `$fixes->update()` sees the converted content, and the log lists each change: `Would change post <id>: <note> (<before> to <after> characters).`, then the total.
- The preview does not run activation hooks, theme switch hooks or `site` (8a). With `--preview-plugins`, a plugin that installs itself on its first load can write to the database in the preview process: the option check names such writes. Use the flag on a copy, or on production only when the plugins do not install on load.
- The run ends with `== Option check ==`. It compares every option before and after the run and names each option that was added, removed or changed. `No option changed during the dry run.` is the expected result. Options that WordPress and WooCommerce write on ordinary requests and cron runs are listed apart and not counted: transients, `cron`, `rewrite_rules`, `action_scheduler_lock_*` and `woocommerce_tracker_*`. Add site-specific runtime options with `runtime_options`. A named option is a finding: find what wrote it before the real run.

On the copy, run the dry run with `--preview-plugins`, then the real run, and compare the counts and the step 13 changes. They must match.

## After the run

The command does not install anything, does not run the parity checks and does not deactivate Divi-only plugins other than Bloom. Do these by hand (`parity.md`, "Cutover notes"). With a real run that wrote an export, move the export to the backup store and delete it from the log directory.
