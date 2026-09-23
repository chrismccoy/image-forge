<?php
/**
 * Uninstall cleanup for Image Forge.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'imgforge_settings' );
delete_option( 'imgforge_prompts_version' );

wp_clear_scheduled_hook( 'imgforge_sweep_temp' );

// Delete prompts in batches so a large library cannot use lots of memory.
do {
	$imgforge_prompt_ids = get_posts(
		array(
			'post_type'      => 'imgforge_prompt',
			'post_status'    => 'any',
			'posts_per_page' => 200,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);

	foreach ( $imgforge_prompt_ids as $imgforge_prompt_id ) {
		wp_delete_post( (int) $imgforge_prompt_id, true );
	}
} while ( count( $imgforge_prompt_ids ) === 200 );

// Remove any generated images that were previewed but never kept.
$imgforge_uploads = wp_upload_dir();

if ( empty( $imgforge_uploads['error'] ) ) {
	$imgforge_temp_dir = trailingslashit( $imgforge_uploads['basedir'] ) . 'image-forge-tmp';
	$imgforge_leftover = glob( $imgforge_temp_dir . '/*' );

	if ( is_array( $imgforge_leftover ) ) {
		foreach ( $imgforge_leftover as $imgforge_file ) {
			wp_delete_file( $imgforge_file );
		}
	}

	if ( is_dir( $imgforge_temp_dir ) ) {
		@rmdir( $imgforge_temp_dir );
	}
}
