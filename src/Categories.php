<?php

namespace GeneroWP\DataLayer;

use WP_Term;

class Categories
{
    /** @var array<string, true> Taxonomies whose parent terms are loaded, by site. */
    private static array $loaded = [];

    /**
     * The names from the top category down to the post's own: Yoast's primary
     * category, else its deepest one.
     *
     * @return list<string>
     */
    public static function ofPost(int $postId, string $taxonomy): array
    {
        $primary = function_exists('yoast_get_primary_term_id') ? yoast_get_primary_term_id($taxonomy, $postId) : 0;
        if ($primary && ($term = get_term($primary, $taxonomy)) instanceof WP_Term) {
            return self::path($term);
        }

        $terms = get_the_terms($postId, $taxonomy);
        $paths = is_array($terms) ? array_map([self::class, 'path'], $terms) : [];
        usort($paths, fn (array $a, array $b) => count($b) <=> count($a));

        return $paths[0] ?? [];
    }

    /**
     * @return list<string>
     */
    public static function path(WP_Term $term): array
    {
        if ($term->parent) {
            self::loadParents($term->taxonomy);
        }
        $ids = [...array_reverse(get_ancestors($term->term_id, $term->taxonomy, 'taxonomy')), $term->term_id];

        return array_map(fn (int $id) => wp_specialchars_decode(get_term($id, $term->taxonomy)->name), $ids);
    }

    /** Every parent in one query: a list or a cart would else ask for each product's. */
    private static function loadParents(string $taxonomy): void
    {
        $key = get_current_blog_id().$taxonomy;
        if (! isset(self::$loaded[$key])) {
            self::$loaded[$key] = true;
            _prime_term_caches(array_keys(_get_term_hierarchy($taxonomy)), false);
        }
    }
}
