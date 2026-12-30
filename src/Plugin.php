<?php

namespace GeneroWP\DataLayer;

/**
 * PageData pushes what the page is, in the head before GTM's snippet. The rest
 * happens in resources/scripts/datalayer.js, which reads the page's shop data
 * (WooCommerce) from `#gds-datalayer-data`. The README lists every key, event
 * and filter.
 */
class Plugin
{
    public const HANDLE = 'gds-datalayer';

    public function __construct(private readonly string $file) {}

    public function register(): void
    {
        (new PageData)->register();
        (new WooCommerce)->register();
        (new ProductLists)->register();
        (new Forms)->register();

        add_action('wp_enqueue_scripts', [$this, 'enqueue']);
        add_filter('wp_script_attributes', [$this, 'ignoreConsentBlocking']);
    }

    public function enqueue(): void
    {
        $asset = require dirname($this->file).'/build/datalayer.asset.php';
        wp_enqueue_script(
            self::HANDLE,
            plugins_url('build/datalayer.js', $this->file),
            $asset['dependencies'],
            $asset['version'],
            ['strategy' => 'defer', 'in_footer' => true],
        );
    }

    /**
     * Cookiebot's auto-blocking holds every unmarked script until consent.
     * This one only fills the dataLayer: the container's tags follow consent.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function ignoreConsentBlocking(array $attributes): array
    {
        if (($attributes['id'] ?? '') === self::HANDLE.'-js') {
            $attributes['data-cookieconsent'] = 'ignore';
        }

        return $attributes;
    }
}
