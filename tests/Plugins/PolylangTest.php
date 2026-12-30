<?php

namespace GeneroWP\DataLayer\Tests\Plugins;

use GeneroWP\DataLayer\PageData;
use GeneroWP\DataLayer\Tests\TestCase;

class PolylangTest extends TestCase
{
    public function set_up(): void
    {
        parent::set_up();
        $this->requirePlugin(function_exists('PLL') && PLL(), 'Polylang');

        foreach ([['English', 'en', 'en_US'], ['Svenska', 'sv', 'sv_SE']] as $order => [$name, $slug, $locale]) {
            if (! PLL()->model->get_language($slug)) {
                PLL()->model->add_language(['name' => $name, 'slug' => $slug, 'locale' => $locale, 'rtl' => 0, 'term_group' => $order]);
            }
        }
        PLL()->model->update_default_lang('en');
        PLL()->model->clean_languages_cache();
    }

    public function test_a_translation_says_its_language_and_names_its_own_categories(): void
    {
        $pages = [];
        foreach (['en' => ['Cod', 'Fish'], 'sv' => ['Torsk', 'Fisk']] as $language => [$title, $category]) {
            $term = self::factory()->category->create(['name' => $category]);
            pll_set_term_language($term, $language);
            $post = self::factory()->post->create(['post_title' => $title]);
            pll_set_post_language($post, $language);
            wp_set_post_categories($post, [$term]);
            $pages[$language] = $post;
        }
        pll_save_post_translations($pages);

        // Polylang switches the locale to the page's on the front end.
        foreach (['en' => ['en-US', 'Cod', 'Fish'], 'sv' => ['sv-SE', 'Torsk', 'Fisk']] as $language => $expected) {
            $locale = fn () => PLL()->model->get_language($language)->locale;
            add_filter('locale', $locale);
            $this->go_to(get_permalink($pages[$language]));
            $data = (new PageData)->data();
            remove_filter('locale', $locale);

            $this->assertSame($expected, [$data['pageLanguage'], $data['pageName'], $data['primaryCategory']]);
        }
    }

    public function test_polylangs_own_taxonomies_stay_out(): void
    {
        $post = self::factory()->post->create();
        pll_set_post_language($post, 'en');
        $this->go_to(get_permalink($post));

        $keys = array_keys((new PageData)->data());

        $this->assertNotContains('tax_language', $keys);
        $this->assertNotContains('tax_post_translations', $keys);
    }
}
