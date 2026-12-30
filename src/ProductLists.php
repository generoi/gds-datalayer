<?php

namespace GeneroWP\DataLayer;

use WC_Product;
use WP_Block;
use WP_HTML_Tag_Processor;

/**
 * Marks each product card with its GA4 item and list, for datalayer.js to send
 * `view_item_list` and `select_item`. On the card itself, so cards that arrive
 * later (FacetWP, "load more") have it too.
 */
class ProductLists
{
    private const ATTRIBUTE = 'data-gds-datalayer-item';

    public function register(): void
    {
        add_filter('render_block_woocommerce/product-template', [$this, 'markBlock'], 10, 3);
        add_action('woocommerce_before_shop_loop_item', [$this, 'printClassic'], 5);
    }

    /**
     * @param  array<string, mixed>  $block
     */
    public function markBlock(string $html, array $block, WP_Block $instance): string
    {
        // `woocommerce/product-collection/best-sellers`
        $collection = basename((string) ($instance->context['collection'] ?? ''));
        $isMain = ! empty($instance->context['query']['inherit']);
        $list = $this->list($collection === 'product-catalog' ? '' : $collection, $isMain);

        $tags = new WP_HTML_Tag_Processor($html);
        while ($tags->next_tag(['tag_name' => 'li', 'class_name' => 'wc-block-product'])) {
            if (preg_match('/(?:^|\s)post-(\d+)(?:\s|$)/', (string) $tags->get_attribute('class'), $match)
                && ($product = wc_get_product((int) $match[1]))) {
                $tags->set_attribute(self::ATTRIBUTE, $this->item($product, $list));
            }
        }

        return $tags->get_updated_html();
    }

    /** The classic card has no filter for attributes: datalayer.js takes the element around this one. */
    public function printClassic(): void
    {
        global $product;
        if (! $product instanceof WC_Product) {
            return;
        }

        $name = (string) wc_get_loop_prop('name');
        printf(
            '<span hidden %s="%s"></span>',
            self::ATTRIBUTE, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            esc_attr($this->item($product, $this->list($name, $name === ''))),
        );
    }

    /**
     * The page's own list has the page's type and name (`category`, "Covers"),
     * any other its kind (`cross-sells`).
     *
     * @return array{item_list_id: string, item_list_name: string}
     */
    private function list(string $kind, bool $isMain): array
    {
        $page = new PageData;
        if ($kind === '' && (is_search() || $isMain)) {
            return ['item_list_id' => $page->pageType(), 'item_list_name' => $page->pageName()];
        }
        $kind = $kind ?: 'products';

        return ['item_list_id' => $kind, 'item_list_name' => $kind];
    }

    /**
     * @param  array<string, string>  $list
     */
    private function item(WC_Product $product, array $list): string
    {
        $shown = apply_filters('gds_datalayer_current_product', $product);

        return (string) wp_json_encode([...WooCommerce::item($shown), ...$list], JSON_UNESCAPED_UNICODE);
    }
}
