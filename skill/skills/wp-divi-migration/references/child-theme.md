# The child theme

Switching to the block theme turns the child theme off, and everything in it stops: hooks, shortcodes, field groups, template overrides, styles. Inventory it (inventory.md), then sort each item.

## Behaviour → a site plugin

Hooks that change what the site does (checkout fields, order meta, payment texts, redirects, booking tweaks, field group registrations, shortcodes, head scripts) are not presentation. Move them to a site plugin or must-use plugin, so the next theme change keeps them:

- Keep every meta key, option name, field key and shortcode tag exactly as it is: existing orders, posts and settings depend on them.
- Register on the same hook the child theme used (often `after_setup_theme`); the order against other plugins' callbacks can matter.
- Prefer current APIs where the old ones are deprecated (order meta through the order object works with and without HPOS), and keep the result identical.
- Template helpers called from template overrides stay global functions.
- Verify each hook is registered at runtime, and exercise the flows that matter (a checkout with a custom field, a shortcode on a page).
- Order meta: `$order->update_meta_data()` and `$order->save_meta_data()` write only the meta, as `update_post_meta()` did, and work with and without HPOS. `$order->save()` also saves the order and fires `woocommerce_update_order`, which starts the callbacks of other plugins.
- Field groups: ACF's `register_field_group()` (the ACF 4 API, still in ACF 6) makes a key from the title when a group has no `key` (`group_<title>`). A title in `__()` gives a different key per locale. Give every group and field an explicit `key`.

### Build the plugin before the activation

Workflow step 3 activates the block theme, and step 6 moves the child-theme code. Between the two steps the child theme is off, so its checkout fields, order meta, shortcodes and field groups stop. Build the site plugin in step 3, before the activation, so the copy keeps working through the parity loop.

The plugin and the child theme then load together while Divi is active. They declare the same global helpers, and PHP stops with a fatal error (`Cannot redeclare`). Guard the plugin: on `after_setup_theme`, when the theme's `functions.php` has loaded, do nothing if a child-theme function exists.

```php
add_action(
	'after_setup_theme',
	static function (): void {
		// The child theme declares the same helpers and hooks.
		if ( function_exists( '<child_theme_helper>' ) ) {
			return;
		}

		require_once __DIR__ . '/includes/helpers.php';
		// Register the modules.
	}
);
```

To test the plugin without a theme switch, run WP-CLI without the theme: `wp --skip-themes eval 'var_dump( has_action( "<hook>" ) );'`.

### Text domain and translations

`load_child_theme_textdomain()` stops with the child theme. Keep the text domain of each string that moves to the plugin, so the existing translations stay valid. Move the `.mo` and `.po` files to the plugin, and load them with `load_plugin_textdomain()` (or `load_muplugin_textdomain()` in a must-use plugin). A theme names its files by the locale only (`pt_PT.mo`). A plugin loads `<domain>-<locale>.mo`, so rename the files.

Skip what the platform already does (head cleanup, emoji, heartbeat) only after checking the site's must-use plugins really do it; list what is dropped and why.

## Template overrides → the block theme

WooCommerce (and other plugins) load template overrides from the active theme's folder. Copy into the block theme only the overrides that the owner keeps in step 4 (woocommerce.md, "Templates"), unchanged. Compare each kept file's `@version` with the plugin's own copy and report outdated ones; updating them is a separate task. An override without an `@version` header cannot be compared: report it as outdated, and compare it with the plugin's current template by hand.

## Templates → block templates

PHP templates (`single-post.php`, page templates) become block templates. A template that builds Divi shortcodes at render time converts like content (site-parts.md).

Such a template often puts dynamic values into the shortcode string: a meta value, the permalink, the title. A block template holds no PHP, so give each value a block that reads it at render time:

- The title, the featured image, the date, the terms: the core post blocks (`core/post-title`, `core/post-featured-image`).
- A meta value: a block with a binding to the `core/post-meta` source. Register the meta key with `show_in_rest`.
- A value that no block or binding source gives (a share link with the permalink in its URL): a small block, or a shortcode in the site plugin in a Custom HTML block (site-parts.md, "Forms in templates and parts").

## CSS → the block theme

Read the child stylesheet rule by rule:

- Rules for Divi structure (`#main-content`, `.et_pb_row`, `.et_pb_text_inner`) usually become theme.json or variation values, or vanish.
- Rules for site components (a styled section heading, quote marks, a callout box, card grids) move to the theme stylesheet, rewritten against the block markup. Content classes (`module_class` values) do not carry over as they are: move each component rule to CSS on `.is-style-<slug>`, and translate the class through the map's `classes` (converter.md, "Class names").
- Rules for plugins (forms, WooCommerce, opt-in forms) move with their selectors, re-scoped where Divi wrappers disappear.
- Inline `data:` images in the CSS become files in `assets/images`.
