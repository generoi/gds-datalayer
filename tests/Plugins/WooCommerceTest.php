<?php

namespace GeneroWP\DataLayer\Tests\Plugins;

use Automattic\WooCommerce\Blocks\Utils\CartCheckoutUtils;
use GeneroWP\DataLayer\PageData;
use GeneroWP\DataLayer\Tests\TestCase;
use GeneroWP\DataLayer\WooCommerce;
use ReflectionProperty;
use WC_Order;
use WC_Product;
use WC_Product_Attribute;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WC_Tax;

class WooCommerceTest extends TestCase
{
    public function set_up(): void
    {
        parent::set_up();
        $this->requirePlugin(class_exists('WooCommerce'), 'WooCommerce');
    }

    /** WooCommerce remembers for the whole request if it's on the cart or checkout. */
    public function go_to($url): void
    {
        foreach (['is_cart_page', 'is_checkout_page'] as $property) {
            (new ReflectionProperty(CartCheckoutUtils::class, $property))->setValue(null, null);
        }
        parent::go_to($url);
    }

    private function product(string $price = '100'): WC_Product_Simple
    {
        $product = new WC_Product_Simple;
        $product->set_name('Cover');
        $product->set_sku(uniqid('sku'));
        $product->set_regular_price($price);
        $product->save();

        return $product;
    }

    private function order(WC_Product $product, string $status): WC_Order
    {
        $order = new WC_Order;
        $order->add_product($product, 2);
        $order->calculate_totals();
        $order->set_status($status);
        $order->save();

        return $order;
    }

    /** 25 % on everything, in prices that include it. */
    private function pricesWithTax(): void
    {
        update_option('woocommerce_calc_taxes', 'yes');
        update_option('woocommerce_prices_include_tax', 'yes');
        update_option('woocommerce_tax_display_shop', 'incl');
        WC_Tax::_insert_tax_rate([
            'tax_rate_country' => '', 'tax_rate_state' => '', 'tax_rate' => '25.0000', 'tax_rate_name' => 'VAT',
            'tax_rate_priority' => 1, 'tax_rate_compound' => 0, 'tax_rate_shipping' => 1, 'tax_rate_order' => 1, 'tax_rate_class' => '',
        ]);
    }

    public function test_a_product_page_names_its_product_categories(): void
    {
        $parent = self::factory()->term->create(['taxonomy' => 'product_cat', 'name' => 'Lids & hatches']);
        $child = self::factory()->term->create(['taxonomy' => 'product_cat', 'name' => 'Lids', 'parent' => $parent]);
        $product = $this->product();
        wp_set_object_terms($product->get_id(), [$parent, $child], 'product_cat');
        $this->go_to(get_permalink($product->get_id()));

        $data = (new PageData)->data();
        $item = WooCommerce::item($product);

        $this->assertSame('product', $data['pageType']);
        $this->assertSame(['Lids & hatches', 'Lids'], [$data['primaryCategory'], $data['subCategory']]);
        $this->assertSame(['Lids & hatches', 'Lids'], [$item['item_category'], $item['item_category2']]);
        $this->assertSame([$product->get_id()], array_keys((new WooCommerce)->data()['product']['items']));
    }

    public function test_shop_pages_have_their_own_types(): void
    {
        foreach (['shop' => 'shop', 'cart' => 'cart', 'checkout' => 'checkout', 'myaccount' => 'account'] as $page => $type) {
            $id = self::factory()->post->create(['post_type' => 'page']);
            update_option("woocommerce_{$page}_page_id", $id);
            $this->go_to(get_permalink($id));
            $this->assertSame($type, (new PageData)->data()['pageType'], $page);
        }

        $category = self::factory()->term->create(['taxonomy' => 'product_cat']);
        $this->go_to(get_term_link($category, 'product_cat'));
        $this->assertSame('category', (new PageData)->data()['pageType']);
    }

    public function test_amounts_are_without_vat_when_prices_include_it(): void
    {
        $this->pricesWithTax();
        $product = $this->product('125');

        $this->assertSame(100.0, WooCommerce::item($product)['price']);

        $event = WooCommerce::orderEvent($this->order($product, 'processing'));
        $this->assertSame(200.0, $event['ecommerce']['value']);
        $this->assertSame(50.0, $event['ecommerce']['tax']);
        $this->assertSame(100.0, $event['ecommerce']['items'][0]['price']);
        $this->assertSame(2, $event['ecommerce']['items'][0]['quantity']);
    }

    public function test_a_variation_is_a_variant_of_its_product(): void
    {
        $attribute = new WC_Product_Attribute;
        $attribute->set_name('Size');
        $attribute->set_options(['600', '800']);
        $attribute->set_variation(true);
        $parent = new WC_Product_Variable;
        $parent->set_name('Hatch');
        $parent->set_attributes([$attribute]);
        $parent->save();
        $variation = new WC_Product_Variation;
        $variation->set_parent_id($parent->get_id());
        $variation->set_attributes(['size' => '600']);
        $variation->set_regular_price('50');
        $variation->save();

        $item = WooCommerce::item(wc_get_product($variation->get_id()));

        $this->assertSame((string) $parent->get_id(), $item['item_group_id']);
        $this->assertSame('600', $item['item_variant']);
        $this->assertSame(50.0, $item['price']);

        $this->go_to(get_permalink($parent->get_id()));
        $this->assertContains($variation->get_id(), array_keys((new WooCommerce)->data()['product']['items']));
    }

    public function test_only_a_placed_order_is_a_purchase(): void
    {
        foreach (['processing', 'on-hold', 'completed'] as $status) {
            $this->assertSame('purchase', WooCommerce::orderEvent($this->order($this->product(), $status))['event'], $status);
        }
        foreach (['pending', 'failed', 'cancelled'] as $status) {
            $this->assertNull(WooCommerce::orderEvent($this->order($this->product(), $status)), $status);
        }
    }

    public function test_an_order_outlives_its_product(): void
    {
        $product = $this->product();
        $order = $this->order($product, 'processing');
        $product->delete(true);

        $event = WooCommerce::orderEvent(wc_get_order($order->get_id()));

        $this->assertSame('Cover', $event['ecommerce']['items'][0]['item_name']);
        $this->assertSame(200.0, $event['ecommerce']['value']);
    }

    public function test_the_thank_you_page_sends_an_order_once_and_only_with_its_key(): void
    {
        $page = self::factory()->post->create(['post_type' => 'page']);
        update_option('woocommerce_checkout_page_id', $page);
        $order = $this->order($this->product(), 'processing');
        $show = function (string $key) use ($order, $page): ?array {
            $this->go_to(add_query_arg(['page_id' => $page, 'order-received' => $order->get_id(), 'key' => $key], home_url('/')));

            return (new WooCommerce)->data()['order'];
        };

        $this->assertNull($show('wrong'));
        $this->assertSame('purchase', $show($order->get_order_key())['event']);
        $this->assertNull($show($order->get_order_key()));
    }

    public function test_only_the_cart_and_checkout_print_the_cart(): void
    {
        wc_load_cart();
        WC()->cart->empty_cart();
        $product = $this->product();
        WC()->cart->add_to_cart($product->get_id(), 3);

        $this->go_to(get_permalink($product->get_id()));
        $this->assertArrayNotHasKey('cart', (new WooCommerce)->data());

        $page = self::factory()->post->create(['post_type' => 'page']);
        update_option('woocommerce_cart_page_id', $page);
        $this->go_to(get_permalink($page));
        $cart = (new WooCommerce)->data()['cart'];
        $this->assertSame([3], array_column($cart, 'quantity'));
        $this->assertSame($product->get_sku(), $cart[0]['item']['item_id']);
    }
}
