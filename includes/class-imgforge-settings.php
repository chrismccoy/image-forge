<?php
/**
 * Settings and settings page renderer.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores plugin settings (API key, default model/size) and renders the Settings page.
 */
class ImgForge_Settings {

	const OPTION_SETTINGS = 'imgforge_settings';

	/**
	 * Allowed image models, keyed by model id => name label.
	 */
	public static function allowed_models() {
		return array(
			'gpt-image-2'   => 'gpt-image-2',
			'gpt-image-1.5' => 'gpt-image-1.5',
		);
	}

	/**
	 * Allowed image sizes accepted by the OpenAI Images API.
	 */
	public static function allowed_sizes() {
		return array( '1024x1024', '1024x1536', '1536x1024', 'auto' );
	}

	/**
	 * Default settings, merged under any stored values.
	 */
	public static function defaults() {
		return array(
			'api_key' => '',
			'model'   => IMGF_DEFAULT_MODEL,
			'size'    => '1024x1024',
		);
	}

	/**
	 * Return the current settings merged over defaults.
	 */
	public static function get_settings() {
		$stored = get_option( self::OPTION_SETTINGS, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return array_merge( self::defaults(), $stored );
	}

	/**
	 * Handle the settings page form submission.
	 */
	public static function maybe_save() {
		if ( ! isset( $_POST['imgforge_settings_submit'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'image-forge' ) );
		}
		if ( ! isset( $_POST['imgforge_settings_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['imgforge_settings_nonce'] ) ), 'imgforge_save_settings' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'image-forge' ) );
		}

		$model = sanitize_text_field( wp_unslash( $_POST['imgforge_model'] ?? '' ) );

		if ( ! array_key_exists( $model, self::allowed_models() ) ) {
			$model = IMGF_DEFAULT_MODEL;
		}

		$size = sanitize_text_field( wp_unslash( $_POST['imgforge_size'] ?? '' ) );

		if ( ! in_array( $size, self::allowed_sizes(), true ) ) {
			$size = '1024x1024';
		}

		$settings = array(
			'api_key' => sanitize_text_field( wp_unslash( $_POST['imgforge_api_key'] ?? '' ) ),
			'model'   => $model,
			'size'    => $size,
		);

		update_option( self::OPTION_SETTINGS, $settings, false );

		add_settings_error( 'imgforge', 'imgforge_saved', __( 'Settings saved.', 'image-forge' ), 'updated' );
	}

	/**
	 * Render the Settings page.
	 */
	public static function render_page() {
		self::maybe_save();

		$settings = self::get_settings();
		?>
		<div class="wrap imgforge-wrap">
			<h1><?php esc_html_e( 'Image Forge: Settings', 'image-forge' ); ?></h1>
			<?php settings_errors( 'imgforge' ); ?>

			<form method="post" action="">
				<?php wp_nonce_field( 'imgforge_save_settings', 'imgforge_settings_nonce' ); ?>

				<h2><?php esc_html_e( 'Image Generation', 'image-forge' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="imgforge_api_key"><?php esc_html_e( 'OpenAI API Key', 'image-forge' ); ?></label></th>
						<td>
							<input name="imgforge_api_key" id="imgforge_api_key" type="password" autocomplete="off"
								class="regular-text" value="<?php echo esc_attr( $settings['api_key'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Used only for image generation requests to OpenAI.', 'image-forge' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="imgforge_model"><?php esc_html_e( 'Default Model', 'image-forge' ); ?></label></th>
						<td>
							<select name="imgforge_model" id="imgforge_model">
								<?php foreach ( self::allowed_models() as $id => $label ) : ?>
									<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $settings['model'], $id ); ?>>
										<?php echo esc_html( $label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="imgforge_size"><?php esc_html_e( 'Default Size', 'image-forge' ); ?></label></th>
						<td>
							<select name="imgforge_size" id="imgforge_size">
								<?php foreach ( self::allowed_sizes() as $size ) : ?>
									<option value="<?php echo esc_attr( $size ); ?>" <?php selected( $settings['size'], $size ); ?>>
										<?php echo esc_html( $size ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
				</table>

				<p class="description">
					<?php
					printf(
						esc_html__( 'Manage reusable prompts under %s. They appear in the selector on the Generate Image page.', 'image-forge' ),
						'<a href="' . esc_url( admin_url( 'edit.php?post_type=' . ImgForge_Prompts::POST_TYPE ) ) . '">' . esc_html__( 'Saved Prompts', 'image-forge' ) . '</a>'
					);
					?>
				</p>

				<?php submit_button( __( 'Save Settings', 'image-forge' ), 'primary', 'imgforge_settings_submit' ); ?>
			</form>
		</div>
		<?php
	}
}
