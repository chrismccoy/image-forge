<?php
/*
Plugin Name: Image Forge
Description: Generate images with OpenAI from a simple admin page. Save reusable prompts and pick them from a selector.
Version: 1.0.0
Requires at least: 6.0
Requires PHP: 8.1
Author: Chris McCoy
Text Domain: image-forge
*/

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'IMGF_VERSION', '1.0.0' );
define( 'IMGF_DOMAIN', 'image-forge' );
define( 'IMGF_ENTRY', __FILE__ );
define( 'IMGF_PATH', dirname( __FILE__ ) );
define( 'IMGF_URL', plugin_dir_url( __FILE__ ) );
define( 'IMGF_REST_NS', 'image-forge/v1' );
define( 'IMGF_DEFAULT_MODEL', 'gpt-image-1.5' );
define( 'IMGF_SWEEP_HOOK', 'imgforge_sweep_temp' );

require_once IMGF_PATH . '/includes/class-imgforge-settings.php';
require_once IMGF_PATH . '/includes/class-imgforge-image-generator.php';
require_once IMGF_PATH . '/includes/class-imgforge-prompts.php';
require_once IMGF_PATH . '/includes/class-imgforge-rest.php';

/**
 * Start the plugin once WordPress and its plugins are loaded.
 */
function imgforge_init() {
	new ImgForge_Rest();

	new ImgForge_Prompts();

	if ( is_admin() && ! wp_next_scheduled( IMGF_SWEEP_HOOK ) ) {
		imgforge_schedule_sweep();
	}

	if ( is_admin() ) {
		require_once IMGF_PATH . '/includes/class-imgforge-admin.php';
		new ImgForge_Admin();
	}
}

add_action( 'plugins_loaded', 'imgforge_init' );

/**
 * Start the daily sweep, unless it is already running.
 */
function imgforge_schedule_sweep() {
	if ( ! wp_next_scheduled( IMGF_SWEEP_HOOK ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', IMGF_SWEEP_HOOK );
	}
}

register_activation_hook( __FILE__, 'imgforge_schedule_sweep' );

/**
 * Delete generated images that were previewed but never kept.
 */
function imgforge_sweep_temp() {
	ImgForge_Image_Generator::sweep();
}

add_action( IMGF_SWEEP_HOOK, 'imgforge_sweep_temp' );

/**
 * Stop the sweep when the plugin is switched off.
 */
function imgforge_deactivate() {
	wp_clear_scheduled_hook( IMGF_SWEEP_HOOK );
}

register_deactivation_hook( __FILE__, 'imgforge_deactivate' );
