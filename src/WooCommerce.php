<?php

namespace GeneroWP\DataLayer;

use WC_Order;
use WC_Order_Item_Product;
use WC_Product;
use WC_Product_Variable;
use WC_Product_Variation;

/**
 * The shop data datalayer.js needs: the product on show, the cart on the cart
 * and checkout pages (never on others: they're cached for everyone), and on
 * the thank-you page the order's event. Every amount is without VAT, so a
 * product has one value in the reports however the visitor sees prices.
 */
class WooCommerce
{
    /** Order meta: the order's event has been sent. */
    public const META_SENT = '_gds_datalayer_sent';

    /** The Store API's cart lines carry their GA4 item under this key. */
    public const EXTENSION = 'gds-datalayer';

    public function register(): void
    {
        add_action('woocommerce_blocks_loaded', [$this, 'extendStoreApi']);
        add_action('wp_footer', [$this, 'print'], 5);
    }

    public function extendStoreApi(): void
    {
        woocommerce_store_api_register_endpoint_data([
            'endpoint' => 'cart-item',
            'namespace' => self::EXTENSION,
            'data_callback' => fn (array $line) => [
                'item' => ($line['data'] ?? null) instanceof WC_Product ? self::item($line['data']) : null,
            ],
            'schema_callback' => fn () => [
                'item' => ['description' => 'The line as a GA4 item.', 'type' => ['object', 'null'], 'readonly' => true, 'context' => ['view', 'edit']],
            ],
            'schema_type' => ARRAY_A,
        ]);
    }

    public function print(): void
    {
        if (! function_exists('WC')) {
            return;
        }

        wp_print_inline_script_tag(
            (string) wp_json_encode($this->data(), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE),
            ['type' => 'application/json', 'id' => 'gds-datalayer-data'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        $data = [
            'currency' => get_woocommerce_currency(),
            'cartUrl' => rest_url('wc/store/v1/cart'),
        ];

        if (is_product() && ($product = wc_get_product(get_queried_object_id()))) {
            $data['product'] = $this->product($product);
        } elseif (is_order_received_page()) {
            $data += ['page' => 'order_received', 'order' => $this->orderOnShow()];
        } elseif (is_cart()) {
            $data += ['page' => 'cart', 'cart' => $this->cart()];
        } elseif (is_checkout() && ! is_checkout_pay_page()) {
            $data += ['page' => 'checkout', 'cart' => $this->cart()];
        }

        return $data;
    }

    /**
     * A GA4 item, without a quantity.
     *
     * @return array<string, mixed>
     */
    public static function item(WC_Product $product): array
    {
        $parentId = $product->get_parent_id();
        $item = [
            'item_id' => $product->get_sku() ?: (string) $product->get_id(),
            'item_name' => $product->get_name(),
        ];
        if ($product->get_price() !== '') {
            $item['price'] = self::money(wc_get_price_excluding_tax($product));
        }
        if ($product instanceof WC_Product_Variation) {
            $item['item_group_id'] = (string) $parentId;
            $item['item_variant'] = wc_get_formatted_variation($product, true, false);
        }
        foreach (array_slice(Categories::ofPost($parentId ?: $product->get_id(), 'product_cat'), 0, 5) as $level => $name) {
            $item['item_category'.($level ? $level + 1 : '')] = $name;
        }

        return (array) apply_filters('gds_datalayer_item', $item, $product);
    }

    /**
     * The order's event: `purchase` once it's placed, null while it isn't.
     *
     * @return array<string, mixed>|null
     */
    public static function orderEvent(WC_Order $order): ?array
    {
        $items = [];
        $value = 0.0;
        $lines = $order->get_items();
        // WooCommerce loads a line's variation, not the product it belongs to.
        _prime_post_caches(array_map(fn ($line) => $line instanceof WC_Order_Item_Product ? $line->get_product_id() : 0, $lines));
        foreach ($lines as $line) {
            if (! $line instanceof WC_Order_Item_Product || ! $line->get_quantity()) {
                continue;
            }
            $total = (float) $line->get_total();
            $product = $line->get_product();
            $value += $total;
            $items[] = [
                ...($product ? self::item($product) : ['item_id' => (string) $line->get_product_id(), 'item_name' => $line->get_name()]),
                'price' => self::money($total / $line->get_quantity()),
                'quantity' => $line->get_quantity(),
            ];
        }

        $event = $order->has_status(['processing', 'on-hold', 'completed']) ? [
            'event' => 'purchase',
            'ecommerce' => array_filter([
                'transaction_id' => $order->get_order_number(),
                'currency' => $order->get_currency(),
                'value' => self::money($value),
                'tax' => self::money((float) $order->get_total_tax()),
                'shipping' => self::money((float) $order->get_shipping_total()),
                'coupon' => implode(', ', $order->get_coupon_codes()),
                'items' => $items,
            ], fn ($field) => $field !== ''),
        ] : null;

        return apply_filters('gds_datalayer_order_event', $event, $order, $items, self::money($value));
    }

    /**
     * Once per order: a reload of the thank-you page doesn't count again.
     *
     * @return array<string, mixed>|null
     */
    private function orderOnShow(): ?array
    {
        $order = wc_get_order(absint(get_query_var('order-received')));
        $key = isset($_GET['key']) ? sanitize_text_field(wp_unslash($_GET['key'])) : '';
        if (! $order instanceof WC_Order || ! hash_equals($order->get_order_key(), $key) || $order->get_meta(self::META_SENT)) {
            return null;
        }

        $event = self::orderEvent($order);
        if ($event) {
            $order->update_meta_data(self::META_SENT, 'yes');
            $order->save_meta_data();
        }

        return $event;
    }

    /**
     * The product on show and, on a site that switches variation without a page
     * load, each variation by ID.
     *
     * @return array{current: int, items: array<int, array<string, mixed>>}
     */
    private function product(WC_Product $product): array
    {
        $current = apply_filters('gds_datalayer_current_product', $product);
        $items = [$current->get_id() => self::item($current)];
        if ($product instanceof WC_Product_Variable && apply_filters('gds_datalayer_switches_variation', false, $product)) {
            $children = $product->get_visible_children();
            _prime_post_caches($children);
            foreach (array_filter(array_map('wc_get_product', $children)) as $variation) {
                $items[$variation->get_id()] ??= self::item($variation);
            }
        }

        return ['current' => $current->get_id(), 'items' => $items];
    }

    /**
     * @return list<array{key: string, quantity: int|float, item: array<string, mixed>}>
     */
    private function cart(): array
    {
        $lines = [];
        foreach (WC()->cart?->get_cart() ?? [] as $key => $line) {
            if (($line['data'] ?? null) instanceof WC_Product) {
                $lines[] = ['key' => (string) $key, 'quantity' => $line['quantity'], 'item' => self::item($line['data'])];
            }
        }

        return $lines;
    }

    private static function money(float|string $amount): float
    {
        return round((float) $amount, wc_get_price_decimals() ?: 2);
    }
}
