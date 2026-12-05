<?php
/**
Plugin Name: WPGutenbergColorPaletteEditor
Description: Allows managing custom default colors for the Gutenberg editor via the WordPress admin area.
Version: 1.0.0
Author: Marco Nagel
Author URI: https://tsu-nami.de/
Text Domain: wp-gutenberg-color-palette-editor
Domain Path: /languages
Requires at least: 5.8
Tested up to: 7.14
Requires PHP: 8.4
License: CC BY-NC 4.0
License URI: https://creativecommons.org/licenses/by-nc/4.0/
*/

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( false ) {
	__( 'Allows managing custom default colors for the Gutenberg editor via the WordPress admin area.', 'wp-gutenberg-color-palette-editor' );
}

require_once __DIR__ . '/lib/WP_Gutenberg_ColorPalette_Editor.php';

new \lib\WP_Gutenberg_ColorPalette_Editor();
