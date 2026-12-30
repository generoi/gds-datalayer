<?php

/**
 * GDS_DATALAYER_REAL_PLUGIN (tests/run-plugins.sh) loads one real plugin into
 * this process before ours; without it the plugin runs on plain WordPress.
 */
// bootstrap-site.php points this to a site's own.
$vendor ??= dirname(__DIR__).'/vendor';
$autoload = $vendor.'/autoload.php';

if (! file_exists($autoload)) {
    exit("Run `composer install` first.\n");
}

require_once $autoload;

$wpPhpunit = getenv('WP_PHPUNIT__DIR') ?: $vendor.'/wp-phpunit/wp-phpunit';

require_once $wpPhpunit.'/includes/functions.php';

$realPlugin = (string) getenv('GDS_DATALAYER_REAL_PLUGIN');

// Polylang needs PLL_ADMIN to initialize without languages.
if ($realPlugin === 'polylang') {
    define('PLL_ADMIN', true);
}

/** wp-env names a plugin from a wordpress.org URL after its zip, others by their slug. */
function gds_datalayer_plugin_file(string $plugin): ?string
{
    [$slug, $file] = explode('/', $plugin, 2);

    foreach ([$slug, $slug.'.latest-stable'] as $dir) {
        $path = dirname(__DIR__, 2).'/'.$dir.'/'.$file;
        if (file_exists($path)) {
            return $path;
        }
    }

    return null;
}

// The browser tests' site is in the same database.
putenv('WORDPRESS_TABLE_PREFIX=phpunit_');

// Its wp-config.php would boot WordPress, with every active plugin, first.
if (file_exists('/wordpress-phpunit/wp-tests-config.php')) {
    define('WP_TESTS_CONFIG_FILE_PATH', '/wordpress-phpunit/wp-tests-config.php');
}

$noPlugins = static fn (): array => [];
tests_add_filter('pre_option_active_plugins', $noPlugins, 1);
tests_add_filter('plugins_loaded', static fn () => remove_filter('pre_option_active_plugins', $noPlugins, 1), 1);

tests_add_filter('muplugins_loaded', function () use ($realPlugin): void {
    $candidates = [
        'woocommerce' => ['woocommerce/woocommerce.php'],
        'gravityforms' => ['gravityforms/gravityforms.php'],
        'polylang' => ['polylang-pro/polylang.php', 'polylang/polylang.php'],
    ][$realPlugin] ?? [];

    foreach ($candidates as $candidate) {
        if ($path = gds_datalayer_plugin_file($candidate)) {
            require_once $path;

            break;
        }
    }

    require dirname(__DIR__).'/gds-datalayer.php';
});

// wp-env's config defines constants that wp-phpunit's bootstrap defines again.
set_error_handler(
    fn (int $level, string $message) => (bool) preg_match('/^Constant WP_(LANG_DIR|MEMORY_LIMIT|MAX_MEMORY_LIMIT) already defined/', $message),
    E_WARNING,
);

require $wpPhpunit.'/includes/bootstrap.php';

restore_error_handler();

if ($realPlugin === 'woocommerce' && class_exists('WC_Install')) {
    WC_Install::install();
}

if ($realPlugin === 'gravityforms' && class_exists('GFForms')) {
    gf_upgrade()->install();
    add_filter('pre_option_gf_db_version', fn () => GFForms::$version);
    gf_upgrade()->flush_versions();
}
