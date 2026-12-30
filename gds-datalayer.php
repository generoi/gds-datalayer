<?php

/**
 * Plugin Name:  GDS DataLayer
 * Description:  Page data, WooCommerce events and sent forms for Google Tag Manager's dataLayer. Loads no container itself.
 * Version:      0.1.0
 * Author:       Genero
 * Author URI:   https://genero.fi/
 * License:      MIT License
 * Requires PHP: 8.2
 * Tested up to: 7.2
 * WC tested up to: 11.4
 */

use GeneroWP\DataLayer\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

if (! class_exists(Plugin::class) && file_exists($autoload = __DIR__.'/vendor/autoload.php')) {
    require_once $autoload;
}

(new Plugin(__FILE__))->register();
