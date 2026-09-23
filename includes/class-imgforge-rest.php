<?php
/**
 * REST endpoints used by the Generate page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and handles the admin-only REST routes that the Generate page uses
 * to produce and save images.
 */
class ImgForge_Rest {

	/**
	 * Hook route registration.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register the generate and save routes.
	 */
	public function register_routes() {
		register_rest_route(
			IMGF_REST_NS,
			'/generate',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'generate' ),
				'permission_callback' => array( $this, 'can_generate' ),
				'args'                => array(
					'prompt' => array(
						'type'     => 'string',
						'required' => true,
					),
					'size'   => array(
						'type'     => 'string',
						'required' => false,
					),
					'model'  => array(
						'type'     => 'string',
						'required' => false,
					),
				),
			)
		);

		register_rest_route(
			IMGF_REST_NS,
			'/save',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'save' ),
				'permission_callback' => array( $this, 'can_generate' ),
				'args'                => array(
					'token'  => array(
						'type'     => 'string',
						'required' => true,
					),
					'prompt' => array(
						'type'     => 'string',
						'required' => false,
					),
				),
			)
		);

		register_rest_route(
			IMGF_REST_NS,
			'/prompts',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'prompts' ),
				'permission_callback' => array( $this, 'can_generate' ),
			)
		);
	}

	/**
	 * Return the saved prompts with their placeholders.
	 */
	public function prompts() {
		return new WP_REST_Response( ImgForge_Prompts::get_all(), 200 );
	}

	/**
	 * Only administrators may use these routes.
	 */
	public function can_generate() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Produce a preview image and return it inline (not saved).
	 */
	public function generate( WP_REST_Request $request ) {
		$settings = ImgForge_Settings::get_settings();

		$prompt = sanitize_textarea_field( (string) $request->get_param( 'prompt' ) );
		if ( '' === trim( $prompt ) ) {
			return new WP_Error( 'imgforge_empty_prompt', __( 'The prompt is empty.', 'image-forge' ), array( 'status' => 400 ) );
		}

		$size = sanitize_text_field( (string) $request->get_param( 'size' ) );
		if ( ! in_array( $size, ImgForge_Settings::allowed_sizes(), true ) ) {
			$size = $settings['size'];
		}

		$model = sanitize_text_field( (string) $request->get_param( 'model' ) );
		if ( ! array_key_exists( $model, ImgForge_Settings::allowed_models() ) ) {
			$model = $settings['model'];
		}

		$result = ImgForge_Image_Generator::create( $prompt, $size, $model );
		if ( is_wp_error( $result ) ) {
			return new WP_Error( $result->get_error_code(), $result->get_error_message(), array( 'status' => 400 ) );
		}

		return new WP_REST_Response(
			array(
				'url'   => $result['url'],
				'token' => $result['token'],
			),
			200
		);
	}

	/**
	 * Move an image produced by /generate into the Media Library.
	 */
	public function save( WP_REST_Request $request ) {
		$token  = sanitize_text_field( (string) $request->get_param( 'token' ) );
		$prompt = sanitize_textarea_field( (string) $request->get_param( 'prompt' ) );

		$result = ImgForge_Image_Generator::save_to_library( $token, $prompt );
		if ( is_wp_error( $result ) ) {
			return new WP_Error( $result->get_error_code(), $result->get_error_message(), array( 'status' => 400 ) );
		}

		return new WP_REST_Response( $result, 200 );
	}
}
