<?php
/**
 * Admin menus, the Generate Image page, and asset loading.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the Image Forge admin menu, renders the Generate Image page and
 * enqueues its assets.
 */
class ImgForge_Admin {

	const MENU_SLUG     = 'image-forge';
	const SETTINGS_SLUG = 'image-forge-settings';

	/**
	 * Hook the menu and asset loader.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Register the top level menu and its two pages.
	 */
	public function register_menu() {
		add_menu_page(
			__( 'Image Forge', 'image-forge' ),
			__( 'Image Forge', 'image-forge' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_generate_page' ),
			'dashicons-format-image',
			58
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Generate Image', 'image-forge' ),
			__( 'Generate Image', 'image-forge' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_generate_page' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Settings', 'image-forge' ),
			__( 'Settings', 'image-forge' ),
			'manage_options',
			self::SETTINGS_SLUG,
			array( 'ImgForge_Settings', 'render_page' )
		);
	}

	/**
	 * Load assets only on this plugin's pages.
	 */
	public function enqueue_assets( $hook ) {
		if ( ( 'toplevel_page_' . self::MENU_SLUG ) !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'imgforge-admin',
			IMGF_URL . 'assets/css/admin.css',
			array(),
			$this->asset_version( 'assets/css/admin.css' )
		);

		wp_enqueue_script(
			'imgforge-admin',
			IMGF_URL . 'assets/js/admin.js',
			array(),
			$this->asset_version( 'assets/js/admin.js' ),
			true
		);

		wp_localize_script(
			'imgforge-admin',
			'ImgForgeData',
			array(
				'generateUrl' => esc_url_raw( rest_url( IMGF_REST_NS . '/generate' ) ),
				'saveUrl'     => esc_url_raw( rest_url( IMGF_REST_NS . '/save' ) ),
				'promptsUrl'  => esc_url_raw( rest_url( IMGF_REST_NS . '/prompts' ) ),
				'nonce'       => wp_create_nonce( 'wp_rest' ),
				'i18n'        => array(
					'generating' => __( 'Generating...', 'image-forge' ),
					'generate'   => __( 'Generate', 'image-forge' ),
					'saving'     => __( 'Saving...', 'image-forge' ),
					'save'       => __( 'Save to Media Library', 'image-forge' ),
					'saved'      => __( 'Saved to Media Library.', 'image-forge' ),
					'error'      => __( 'Something went wrong.', 'image-forge' ),
					'emptyError' => __( 'Enter a prompt first.', 'image-forge' ),
					'fillIn'     => __( 'Fill in the blanks', 'image-forge' ),
					'pickPrompt' => __( 'Select a saved prompt', 'image-forge' ),
					'noPrompts'  => __( 'No saved prompts yet', 'image-forge' ),
				),
			)
		);
	}

	/**
	 * Version string for an asset
	 */
	private function asset_version( $relative_path ) {
		$file = IMGF_PATH . '/' . $relative_path;
		$mtime = file_exists( $file ) ? filemtime( $file ) : false;
		return $mtime ? (string) $mtime : IMGF_VERSION;
	}

	/**
	 * Render the Generate Image page.
	 */
	public function render_generate_page() {
		$settings = ImgForge_Settings::get_settings();
		$has_key  = '' !== trim( $settings['api_key'] );
		?>
		<div class="wrap imgforge-wrap">
			<h1><?php esc_html_e( 'Image Forge: Generate Image', 'image-forge' ); ?></h1>

			<?php if ( ! $has_key ) : ?>
				<div class="notice notice-warning">
					<p>
						<?php
						printf(
							esc_html__( 'No OpenAI API key is set. Add one on the %s page.', 'image-forge' ),
							'<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SETTINGS_SLUG ) ) . '">' . esc_html__( 'Settings', 'image-forge' ) . '</a>'
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<div class="imgforge-app">

				<div class="imgforge-sidebar">
					<div class="imgforge-field">
						<label for="imgforge-prompt-select"><?php esc_html_e( 'Saved prompt', 'image-forge' ); ?></label>
						<select id="imgforge-prompt-select" disabled>
							<option value=""><?php esc_html_e( 'Loading prompts...', 'image-forge' ); ?></option>
						</select>
					</div>

					<div id="imgforge-vars" class="imgforge-vars" hidden></div>

					<div class="imgforge-field">
						<label for="imgforge-prompt"><?php esc_html_e( 'Prompt', 'image-forge' ); ?></label>
						<textarea id="imgforge-prompt" rows="6" placeholder="<?php esc_attr_e( 'Describe the image you want.', 'image-forge' ); ?>"></textarea>
					</div>

					<div class="imgforge-field">
						<label for="imgforge-model"><?php esc_html_e( 'Model', 'image-forge' ); ?></label>
						<select id="imgforge-model">
							<?php foreach ( ImgForge_Settings::allowed_models() as $id => $label ) : ?>
								<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $settings['model'], $id ); ?>>
									<?php echo esc_html( $label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>

					<div class="imgforge-field">
						<label for="imgforge-size"><?php esc_html_e( 'Size', 'image-forge' ); ?></label>
						<select id="imgforge-size">
							<?php foreach ( ImgForge_Settings::allowed_sizes() as $size ) : ?>
								<option value="<?php echo esc_attr( $size ); ?>" <?php selected( $settings['size'], $size ); ?>>
									<?php echo esc_html( $size ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>

					<button type="button" class="button button-primary button-hero imgforge-generate-btn" id="imgforge-generate-btn" <?php disabled( ! $has_key ); ?>>
						<?php esc_html_e( 'Generate', 'image-forge' ); ?>
					</button>

					<div id="imgforge-status" class="imgforge-status" role="status" aria-live="polite"></div>
				</div>

				<div class="imgforge-canvas">
					<div id="imgforge-placeholder" class="imgforge-placeholder">
						<span class="dashicons dashicons-format-image"></span>
						<p><?php esc_html_e( 'Your generated image will appear here.', 'image-forge' ); ?></p>
					</div>

					<div id="imgforge-result" class="imgforge-result" hidden>
						<div class="imgforge-image-frame">
							<img id="imgforge-image" alt="<?php esc_attr_e( 'Generated image', 'image-forge' ); ?>" />
						</div>
						<div class="imgforge-actions">
							<button type="button" class="button" id="imgforge-save-btn"><?php esc_html_e( 'Save to Media Library', 'image-forge' ); ?></button>
							<a href="#" class="button" id="imgforge-view-link" target="_blank" rel="noopener" hidden><?php esc_html_e( 'View in Media Library', 'image-forge' ); ?></a>
						</div>
					</div>
				</div>

			</div>
		</div>
		<?php
	}
}
