# WooCommerce

## Products built with Divi

Divi's product builder replaces a product's `post_content` with a layout made of `et_pb_wc_*` modules (title, images, price, add to cart, tabs, related products), and keeps the real description in `_et_pb_old_content`. Converting that layout would put the product page into the description.

When a product's builder content holds only sections, rows, columns and `et_pb_wc_*` modules, restore `_et_pb_old_content` as the description (after the usual backup) and let the theme's product template render the page. `wp divi-migration convert` does this for such products, and keeps the description as classic content: products open in WooCommerce's classic product screen, not the block editor. A product layout with other modules (a text block, an image) needs a decision: move that content into the description, or into a template for those products. `convert` skips such a product (status `skipped: no block editor`), because editors would edit block markup in the classic product screen. `--include-classic-editor-types` converts it to blocks; use it only when the owner accepts that.

## Templates

The site owner decides the WooCommerce templates (SKILL.md, step 4). The inventory lists the `woocommerce/` overrides and the extensions that hook into the classic templates (inventory.md, "Child theme").

The shop and product pages (`single-product`, and `archive-product` for the shop, product categories and product search) use one of two options:

- **Legacy templates.** Theme templates hold the `woocommerce/legacy-template` block, which renders WooCommerce's classic templates. Extensions that hook into those templates (booking and appointment forms, add-ons, checkout fields) keep working, the markup matches what Divi showed, and the child theme's WooCommerce CSS ports as it is. The theme keeps its own copy of these templates, so WooCommerce changes to its block templates do not reach these pages.
- **WooCommerce's block templates.** The theme adds no shop or product templates. It changes the layout with CSS scoped to WooCommerce's body classes and with hooks: `render_block_{name}` filters and the Block Hooks API. WooCommerce updates keep reaching these pages. Every extension on these pages must support the block templates.

The legacy templates are the default. `wp divi-migration theme-kit` writes them with `--woocommerce=classic` (the default when WooCommerce is active), and writes none with `--woocommerce=blocks` (theme-kit.md, "WooCommerce templates"). Name each extension on these pages that hooks into the classic templates: with such an extension, keep the legacy templates.

Each classic override in `woocommerce/` (emails, cart and checkout parts, shop and product parts) stays, moves to a hook, or goes. In a block theme, overrides of `single-product.php` and `archive-product.php` never render, and with WooCommerce's block templates, overrides of `content-product.php` and `content-single-product.php` do not render on the shop and product pages. A kept copy of these files changes nothing, so do not suggest that they stay:

- **Stays:** copy the file unchanged into the block theme (child-theme.md, "Template overrides → the block theme").
- **Moves to a hook:** move the change to an action or filter in the site plugin, and delete the file.
- **Goes:** WooCommerce's own template renders.

Suggest the hook when one covers the change. Otherwise, suggest that the file stays.

The shop page reports a template that it does not store. In a block theme, WooCommerce filters `get_post_metadata`: for `_wp_page_template` on the shop page, `ProductCatalogTemplate::handle_get_post_metadata` returns `archive-product` (the Product Catalog template), or `array( 'archive-product' )` when the call is not `single`. The stored value stays as it is. So `wp post meta get <shop page id> _wp_page_template` and `get_post_meta()` show `archive-product` whatever the page stores (WooCommerce 11.3.2 and 11.4.1; the 11.2.1 source has no such filter). Read the stored value with SQL:

```bash
wp db query "SELECT meta_value FROM <prefix>postmeta WHERE post_id=<shop page id> AND meta_key='_wp_page_template'" --skip-column-names
```

### Cart, checkout and account pages

Cart, checkout and account pages hold shortcodes (`[woocommerce_cart]`, `[woocommerce_checkout]`, `[woocommerce_my_account]`), sometimes inside a Divi text module. The map's `woocommerce` value chooses what `convert` does with them:

- **`classic` (default):** the shortcodes stay. A shortcode alone in a text module or in classic content goes in a Shortcode block. Checkout fields added through classic hooks work only with the shortcodes.
- **`blocks`:** a cart or checkout shortcode that stands alone becomes the Cart or Checkout block, with the markup that WooCommerce writes for a new store's pages (`WC_Install::get_cart_block_content()` and `get_checkout_block_content()`, so the blocks follow the site's WooCommerce version). The account shortcode goes in a Shortcode block, as WooCommerce writes the account page: no block shows the account pages. A shortcode inside other text stays. Shortcode attributes get the note `<tag> attributes not kept`; WooCommerce reads none for the cart and checkout. Without WooCommerce active, the cart and checkout shortcodes stay with the note `<tag> kept: WooCommerce is not active`.

Choose `blocks` only after you check the checkout extensions: payment gateways and fields that hook into the classic checkout do not show in the Checkout block. Pass the same map to `theme-kit` (theme-kit.md, "WooCommerce templates"). `convert` changes only Divi content and classic content: a page that already holds blocks, such as WooCommerce's own `<!-- wp:shortcode -->` account page, stays as it is.

PHP writes an empty object in a block's attributes as `[]`: the Cart block's `"taxQuery":{}` comes out as `"taxQuery":[]`. The block editor opens the page without a validation error or a change.

## What Divi changes

Divi changes the WooCommerce output with hooks and CSS. The block theme does not get these changes, so port them:

- Hooks in `functions.php`: no shop sidebar (`remove_action( 'woocommerce_sidebar', 'woocommerce_get_sidebar', 10 )`), no add-to-cart button in product lists (`remove_action( 'woocommerce_after_shop_loop_item', 'woocommerce_template_loop_add_to_cart', 10 )`), and the number and columns of related products and up-sells (`et_divi_woocommerce_output_related_products_args()`: 3 when the product page has a sidebar, 4 on a full-width page).
- CSS: the WooCommerce block in `style.dev.css` (from the `/* WooCommerce */` comment to the `/* Project Post Type */` comment).
- Buttons: the customizer `all_buttons_*` values also apply to WooCommerce buttons (`.woocommerce a.button`, `.woocommerce button.button.alt` and the other selectors in `functions.php`). Without them, a button of an extension form (for example a booking form) shows as a browser button.

WooCommerce loads `woocommerce-blocktheme.css` for block themes. Override these rules:

- `.woocommerce-account|cart|checkout .wp-block-post-title` and `main .woocommerce` get `max-width: 1000px`.
- Form labels get `margin-bottom: .7em` (`.woocommerce-page label`, `.woocommerce-page form .form-row label`). This makes the account page taller.

## Cart in the header

Divi's header cart (icon and "N items") becomes the Mini Cart block; size its button to fit the top bar.

WooCommerce hooks blocks into header parts through the Block Hooks API. When the site switches from a classic theme to a block theme, WooCommerce sets the option `woocommerce_hooked_blocks_version`, and the hooks start. On each part whose area is `header`, WooCommerce then inserts `woocommerce/customer-account` and `woocommerce/mini-cart` after every Navigation block. It skips a block type that the part already holds. The new header then shows an account icon after each menu, and a mini cart after each menu when the part holds no Mini Cart block.

Add the hooked blocks to `metadata.ignoredHookedBlocks` on each Navigation block in a header part. Core does not insert a hooked block that the anchor block lists there:

```html
<!-- wp:navigation {"metadata":{"ignoredHookedBlocks":["woocommerce/customer-account","woocommerce/mini-cart"]}} /-->
```

Keep the other attributes of the block. Check the header in the parity loop: a part from `markup` output needs the same metadata on each of its Navigation blocks.

## Product grid on phones

Divi and WooCommerce use different product columns on small screens (Divi `style.dev.css`, "Responsive Styles"):

| Width | Divi | WooCommerce `woocommerce-smallscreen.css` |
|---|---|---|
| 768px to 980px | 3 per row (`width: 28.333%`) | the desktop columns, 2 per row at 768px |
| 480px to 767px | 2 per row (`width: 45.25%`) | 2 per row (`width: 48%`) |
| 479px and below | 1 per row (`width: 100%`) | 2 per row (`width: 48%`) |

WooCommerce loads `woocommerce-smallscreen.css` for `max-width: 768px` (filter `woocommerce_style_smallscreen_breakpoint`). On a phone, the shop and the related products show two columns, and the page gets much shorter than on the Divi site. Reproduce Divi's columns in the theme stylesheet. `:nth-child(n)` raises the specificity above WooCommerce's `width: 48%` rule:

```css
@media (max-width: 479px) {
	.woocommerce ul.products[class*="columns-"] li.product:nth-child(n) {
		float: none;
		margin-right: 0;
		width: 100%;
	}
}
```

## REST access

The Mini Cart and cart blocks use the Store API (`/wc/store/`). A security plugin or must-use plugin that requires login for REST requests breaks them for visitors: allowlist the Store API, and any form plugin routes (Contact Form 7 submits to `/contact-form-7/`).
