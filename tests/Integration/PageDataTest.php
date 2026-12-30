<?php

namespace GeneroWP\DataLayer\Tests\Integration;

use GeneroWP\DataLayer\PageData;
use GeneroWP\DataLayer\Tests\TestCase;

class PageDataTest extends TestCase
{
    public function test_a_post_names_its_categories_and_terms(): void
    {
        $parent = self::factory()->category->create(['name' => 'Fish & chips', 'slug' => 'fish']);
        $child = self::factory()->category->create(['name' => 'Cod', 'slug' => 'cod', 'parent' => $parent]);
        $post = self::factory()->post->create(['post_title' => 'Batter', 'post_category' => [$parent, $child]]);
        $this->go_to(get_permalink($post));

        $data = (new PageData)->data();

        $this->assertSame('post', $data['pagePostType']);
        $this->assertSame('post', $data['pageType']);
        $this->assertSame('en-US', $data['pageLanguage']);
        $this->assertSame('Batter', $data['pageName']);
        $this->assertSame('Fish & chips', $data['primaryCategory']);
        $this->assertSame('Cod', $data['subCategory']);
        $this->assertEqualsCanonicalizing(['fish', 'cod'], $data['tax_category']);
    }

    public function test_page_types(): void
    {
        $page = self::factory()->post->create(['post_type' => 'page']);
        $category = self::factory()->category->create(['name' => 'News']);
        self::factory()->post->create(['post_category' => [$category]]);

        foreach ([
            [home_url('/'), 'home', 'home'],
            [get_permalink($page), 'page', 'page'],
            [get_category_link($category), 'post_category', 'archive'],
            [home_url('/?s=x'), 'search', 'unknown'],
            [home_url('/?p=999999'), 'error', 'unknown'],
        ] as [$url, $pageType, $postType]) {
            $this->go_to($url);
            $data = (new PageData)->data();
            $this->assertSame([$pageType, $postType], [$data['pageType'], $data['pagePostType']], $url);
        }
    }

    public function test_a_search_says_its_term_and_number_of_results(): void
    {
        self::factory()->post->create_many(2, ['post_title' => 'Cod & chips']);

        $this->go_to(home_url('/?s=Cod+%26+chips'));
        $data = (new PageData)->data();
        $this->assertSame(['Cod & chips', 2], [$data['search_term'], $data['search_results']]);

        $this->go_to(home_url('/?s=nothing&post_type=post'));
        $data = (new PageData)->data();
        $this->assertSame(['nothing', 0], [$data['search_term'], $data['search_results']]);
        $this->assertSame($data['pageTitle'], $data['pageName']);

        $this->go_to(home_url('/'));
        $this->assertArrayNotHasKey('search_term', (new PageData)->data());
    }

    public function test_a_site_can_change_it_and_it_cannot_close_its_script(): void
    {
        add_filter('gds_datalayer_page', fn (array $data) => [...$data, 'extra' => '</script><script>alert(1)</script>']);
        $this->go_to(home_url('/'));

        $html = get_echo([new PageData, 'print']);

        $this->assertStringContainsString('"extra"', $html);
        $this->assertSame(1, substr_count($html, '</script>'));
        $this->assertStringContainsString('data-cookieconsent="ignore"', $html);
    }

    public function test_it_is_first_in_the_head_and_the_script_needs_nothing_else(): void
    {
        $this->go_to(home_url('/'));
        $head = get_echo('wp_head');
        $footer = get_echo('wp_footer');

        $this->assertStringStartsWith('<script', ltrim($head));
        $this->assertLessThan(200, strpos($head, 'gds-datalayer-page'));
        $this->assertSame([], wp_scripts()->registered['gds-datalayer']->deps);
        $this->assertMatchesRegularExpression('/<script[^>]*id="gds-datalayer-js"[^>]*>/', $footer);
        // Shop data only with WooCommerce.
        $this->assertStringNotContainsString('gds-datalayer-data', $footer);
    }
}
