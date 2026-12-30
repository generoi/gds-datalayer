<?php

namespace GeneroWP\DataLayer;

use WP_Post;
use WP_Post_Type;
use WP_Term;

/**
 * What the page is, for every tag. `pagePostType`, `pageTitle`, `pageName` and
 * `tax_*` are the keys our other sites send. Pages are cached: nothing here
 * may depend on the visitor.
 */
class PageData
{
    /** Before Cookiebot's consent defaults and GTM snippet (-9998 and -9997). */
    public const PRIORITY = -10000;

    public function register(): void
    {
        add_action('wp_head', [$this, 'print'], self::PRIORITY);
    }

    public function print(): void
    {
        wp_print_inline_script_tag(
            sprintf(
                'window.dataLayer = window.dataLayer || []; window.dataLayer.push(%s);',
                wp_json_encode($this->data(), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE),
            ),
            ['id' => 'gds-datalayer-page', 'data-cookieconsent' => 'ignore'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        $object = get_queried_object();
        $data = [
            'pagePostType' => $this->postType(),
            'pageType' => $this->pageType(),
            'pageLanguage' => get_bloginfo('language'),
            'pageTitle' => $this->title(),
            'pageName' => $this->pageName(),
        ];
        // Not on a search's later pages: it's still the same search.
        if (is_search() && ! is_paged()) {
            $data['search_term'] = get_search_query(false);
            $data['search_results'] = (int) $GLOBALS['wp_query']->found_posts;
        }

        $path = [];
        if (is_singular() && $object instanceof WP_Post) {
            $taxonomy = $object->post_type === 'product' ? 'product_cat' : 'category';
            $path = is_object_in_taxonomy($object->post_type, $taxonomy) ? Categories::ofPost($object->ID, $taxonomy) : [];
            $data += $this->terms($object);
        } elseif ($object instanceof WP_Term) {
            $path = Categories::path($object);
        }
        if ($path) {
            $data['primaryCategory'] = $path[0];
        }
        if (count($path) > 1) {
            $data['subCategory'] = end($path);
        }

        return (array) apply_filters('gds_datalayer_page', $data);
    }

    public function pageName(): string
    {
        $object = get_queried_object();

        return match (true) {
            is_search() => $this->title(),
            $object instanceof WP_Post => $object->post_title,
            $object instanceof WP_Term => wp_specialchars_decode($object->name),
            $object instanceof WP_Post_Type => $object->name,
            default => $this->title(),
        };
    }

    private function title(): string
    {
        return wp_specialchars_decode(wp_get_document_title(), ENT_QUOTES);
    }

    private function postType(): string
    {
        return match (true) {
            is_singular() => (string) get_post_type(),
            is_tax() => get_queried_object()->taxonomy,
            is_post_type_archive() => (string) (get_post_type() ?: current((array) get_query_var('post_type'))),
            is_front_page() || is_home() => 'home',
            is_author() => 'author',
            is_year() => 'year',
            is_month() => 'month',
            is_day() => 'day',
            is_time() => 'time',
            is_date() => 'date',
            is_archive() => 'archive',
            default => 'unknown',
        };
    }

    public function pageType(): string
    {
        if (function_exists('is_woocommerce')) {
            $shop = match (true) {
                is_order_received_page() => 'order_received',
                is_checkout() => 'checkout',
                is_cart() => 'cart',
                is_account_page() => 'account',
                is_product_category() => 'category',
                is_shop() && ! is_search() => 'shop',
                default => null,
            };
            if ($shop) {
                return $shop;
            }
        }

        return match (true) {
            is_404() => 'error',
            is_search() => 'search',
            is_front_page() => 'home',
            is_singular() => (string) get_post_type(),
            is_category() => 'post_category',
            is_tag() || is_tax() => get_queried_object()->taxonomy,
            default => 'archive',
        };
    }

    /**
     * @return array<string, list<string>>
     */
    private function terms(WP_Post $post): array
    {
        $public = array_keys(array_filter(
            get_object_taxonomies($post, 'objects'),
            fn ($taxonomy) => $taxonomy->public,
        ));

        $data = [];
        foreach ((array) apply_filters('gds_datalayer_taxonomies', $public, $post) as $taxonomy) {
            $terms = get_the_terms($post, $taxonomy);
            if (is_array($terms)) {
                $data["tax_{$taxonomy}"] = array_column($terms, 'slug');
            }
        }

        return $data;
    }
}
