<?php

/**
 * The site the specs run against, printed as JSON. Runs again and again on the
 * same database. Its first argument is the shop to set up: `blocks` (a block
 * theme with the Cart and Checkout blocks) or `classic` (Storefront with the
 * shortcodes).
 */
$mode = $args[0] ?? 'blocks';

$pages = [];
$page = function (string $slug, string $content) use (&$pages): int {
    $existing = get_page_by_path($slug);

    return $pages[$slug] = wp_insert_post(wp_slash([
        'ID' => $existing->ID ?? 0,
        'post_type' => 'page',
        'post_status' => 'publish',
        'post_name' => $slug,
        'post_title' => $slug,
        'post_content' => $content,
    ]));
};

$themes = array_keys(wp_get_themes());
switch_theme(current(preg_grep($mode === 'classic' ? '/^storefront/' : '/^twentytwentyfive/', $themes)));

foreach ([
    'woocommerce_coming_soon' => 'no',
    'woocommerce_currency' => 'EUR',
    'woocommerce_default_country' => 'SE',
    'woocommerce_calc_taxes' => 'yes',
    'woocommerce_prices_include_tax' => 'yes',
    'woocommerce_tax_display_shop' => 'incl',
    'woocommerce_tax_display_cart' => 'incl',
    'woocommerce_enable_guest_checkout' => 'yes',
    'woocommerce_enable_ajax_add_to_cart' => 'yes',
    'woocommerce_cart_redirect_after_add' => 'no',
    'woocommerce_cod_settings' => ['enabled' => 'yes', 'title' => 'Cash on delivery', 'enable_for_methods' => []],
    'woocommerce_cheque_settings' => ['enabled' => 'yes', 'title' => 'Cheque'],
] as $option => $value) {
    update_option($option, $value);
}

foreach (['' => '25.0000', 'reduced-rate' => '12.0000'] as $class => $rate) {
    if (! WC_Tax::get_rates_for_tax_class($class)) {
        WC_Tax::_insert_tax_rate([
            'tax_rate_country' => '', 'tax_rate_state' => '', 'tax_rate' => $rate, 'tax_rate_name' => 'VAT',
            'tax_rate_priority' => 1, 'tax_rate_compound' => 0, 'tax_rate_shipping' => 1, 'tax_rate_order' => 1, 'tax_rate_class' => $class,
        ]);
    }
}

$zone = new WC_Shipping_Zone(0);
if (! $zone->get_shipping_methods()) {
    foreach (['Standard' => '10', 'Express' => '20'] as $title => $cost) {
        $id = $zone->add_shipping_method('flat_rate');
        update_option("woocommerce_flat_rate_{$id}_settings", ['title' => $title, 'tax_status' => 'taxable', 'cost' => $cost]);
    }
}

$simple = wc_get_product(wc_get_product_id_by_sku('COVER')) ?: new WC_Product_Simple;
$simple->set_name('Cover');
$simple->set_sku('COVER');
$simple->set_regular_price('125');
$simple->save();

$sale = wc_get_product(wc_get_product_id_by_sku('FRAME')) ?: new WC_Product_Simple;
$sale->set_name('Frame');
$sale->set_sku('FRAME');
$sale->set_regular_price('140');
$sale->set_sale_price('112');
$sale->set_tax_class('reduced-rate');
$sale->save();

$coupon = new WC_Coupon('save10');
$coupon->set_code('save10');
$coupon->set_discount_type('percent');
$coupon->set_amount('10');
$coupon->save();

$variable = wc_get_product(wc_get_product_id_by_sku('HATCH'));
if (! $variable) {
    $attribute = new WC_Product_Attribute;
    $attribute->set_name('Size');
    $attribute->set_options(['600', '800']);
    $attribute->set_visible(true);
    $attribute->set_variation(true);
    $variable = new WC_Product_Variable;
    $variable->set_name('Hatch');
    $variable->set_sku('HATCH');
    $variable->set_attributes([$attribute]);
    $variable->save();
    foreach (['600' => '250', '800' => '500'] as $size => $price) {
        $variation = new WC_Product_Variation;
        $variation->set_parent_id($variable->get_id());
        $variation->set_attributes(['size' => (string) $size]);
        $variation->set_sku("HATCH-{$size}");
        $variation->set_regular_price($price);
        $variation->save();
    }
}

$cart = $mode === 'classic'
    ? $page('cart-classic', '[woocommerce_cart]')
    : $page('cart-blocks', '<!-- wp:woocommerce/cart --><div class="wp-block-woocommerce-cart alignwide is-loading"></div><!-- /wp:woocommerce/cart -->');
$checkout = $mode === 'classic'
    ? $page('checkout-classic', '[woocommerce_checkout]')
    : $page('checkout-blocks', '<!-- wp:woocommerce/checkout --><div class="wp-block-woocommerce-checkout alignwide wc-block-checkout is-loading"></div><!-- /wp:woocommerce/checkout -->');
update_option('woocommerce_cart_page_id', $cart);
update_option('woocommerce_checkout_page_id', $checkout);

$list = $page('list', '[products skus="COVER"]');
$collection = $page('collection', '<!-- wp:woocommerce/product-collection {"queryId":1,"query":{"perPage":9,"pages":0,"offset":0,"postType":"product","order":"asc","orderBy":"title","search":"","exclude":[],"inherit":false,"taxQuery":{},"isProductCollectionBlock":true},"displayLayout":{"type":"flex","columns":3},"collection":"woocommerce/product-collection/best-sellers"} --><div class="wp-block-woocommerce-product-collection"><!-- wp:woocommerce/product-template --><!-- wp:post-title {"isLink":true} /--><!-- /wp:woocommerce/product-template --></div><!-- /wp:woocommerce/product-collection -->');
$search = $page('find', '<!-- wp:search {"label":"Find","buttonText":"Find","query":{"post_type":"product"}} /-->');
$contact = $page('contact', '<a href="tel:+4680000000">Call</a> <a href="mailto:info@example.com">Write</a>');
$thanks = $page('thanks', 'Thank you');

$forms = [];
if (class_exists('GFAPI')) {
    gf_upgrade()->maybe_upgrade();
    foreach ([true, false] as $active) {
        GFAPI::delete_forms(wp_list_pluck(GFAPI::get_forms($active), 'id'));
    }

    $field = ['type' => 'text', 'label' => 'Name', 'isRequired' => true];
    $onePage = [['id' => 1] + $field];
    $twoPages = [
        ['id' => 1, 'pageNumber' => 1] + $field,
        ['id' => 2, 'type' => 'page', 'pageNumber' => 2, 'nextButton' => ['type' => 'text', 'text' => 'Next'], 'previousButton' => ['type' => 'text', 'text' => 'Previous']],
        ['id' => 3, 'pageNumber' => 2] + $field,
    ];
    $message = ['type' => 'message', 'message' => 'Thanks!'];
    foreach ([
        'message' => [$onePage, $message],
        'page' => [$onePage, ['type' => 'page', 'pageId' => $thanks]],
        'redirect' => [$onePage, ['type' => 'redirect', 'url' => get_permalink($thanks)]],
        'multipage' => [$twoPages, $message],
    ] as $name => [$fields, $confirmation]) {
        $form = [
            'title' => "Form {$name}",
            'fields' => $fields,
            'button' => ['type' => 'text', 'text' => 'Submit'],
            'confirmations' => ['a' => ['id' => 'a', 'name' => 'Default', 'isDefault' => true] + $confirmation],
        ];
        $id = GFAPI::add_form($form);
        foreach (['false' => $name, 'true' => "{$name}-ajax"] as $ajax => $slug) {
            $forms[$slug] = ['id' => (string) $id, 'url' => get_permalink($page("form-{$slug}", "[gravityform id=\"{$id}\" ajax=\"{$ajax}\"]"))];
        }
    }
}

$swedish = $page('kontakt', 'Kontakt');
if (function_exists('PLL')) {
    foreach ([['English', 'en', 'en_US'], ['Svenska', 'sv', 'sv_SE']] as $order => [$name, $slug, $locale]) {
        if (! PLL()->model->get_language($slug)) {
            PLL()->model->add_language(['name' => $name, 'slug' => $slug, 'locale' => $locale, 'rtl' => 0, 'term_group' => $order]);
        }
    }
    PLL()->model->update_default_lang('en');
    foreach ($pages as $id) {
        pll_set_post_language($id, $id === $swedish ? 'sv' : 'en');
    }
    pll_save_post_translations(['en' => $contact, 'sv' => $swedish]);
}
flush_rewrite_rules();

echo 'SITE='.wp_json_encode([
    'mode' => $mode,
    'cart' => get_permalink($cart),
    'checkout' => get_permalink($checkout),
    'list' => get_permalink($list),
    'collection' => get_permalink($collection),
    'search' => get_permalink($search),
    'contact' => get_permalink($contact),
    'swedish' => get_permalink($swedish),
    'thanks' => get_permalink($thanks),
    'simple' => get_permalink($simple->get_id()),
    'sale' => get_permalink($sale->get_id()),
    'variable' => get_permalink($variable->get_id()),
    'forms' => $forms,
])."\n";
