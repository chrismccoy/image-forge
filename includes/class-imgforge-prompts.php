<?php
/**
 * Saved prompts, stored as a private custom post type.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the saved prompt custom post type
 */
class ImgForge_Prompts {

	const POST_TYPE = 'imgforge_prompt';
	const META_KEY  = '_imgforge_prompt_text';

	const CACHE_GROUP          = 'imgforge_prompts';
	const CACHE_VERSION_OPTION = 'imgforge_prompts_version';

	const CACHE_SCHEMA = 1;

	const VAR_PATTERN = '/\[\s*([^\[\]{}]+?)\s*\]|\{\s*([^\[\]{}]+?)\s*\}/';

	/**
	 * Post type registration, the meta box and its save handler.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_meta' ), 10, 2 );

		// Any change to a prompt retires the cached list.
		add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'bump_cache_version' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'bump_for_post' ) );
		add_action( 'trashed_post', array( __CLASS__, 'bump_for_post' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'bump_for_post' ) );
	}

	public static function bump_for_post( $post_id ) {
		if ( self::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}

		self::bump_cache_version();
	}

	public static function bump_cache_version() {
		$version = (int) get_option( self::CACHE_VERSION_OPTION, 0 );
		update_option( self::CACHE_VERSION_OPTION, $version + 1, false );
	}

	/**
	 * Register the private CPT, shown under the Image Forge menu and limited to administrators
	 */
	public function register_post_type() {
		$cap        = 'manage_options';
		$admin_caps = array(
			'edit_posts'             => $cap,
			'edit_others_posts'      => $cap,
			'edit_published_posts'   => $cap,
			'edit_private_posts'     => $cap,
			'publish_posts'          => $cap,
			'read_private_posts'     => $cap,
			'delete_posts'           => $cap,
			'delete_others_posts'    => $cap,
			'delete_published_posts' => $cap,
			'delete_private_posts'   => $cap,
			'create_posts'           => $cap,
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Saved Prompts', 'image-forge' ),
					'singular_name' => __( 'Prompt', 'image-forge' ),
					'add_new'       => __( 'Add Prompt', 'image-forge' ),
					'add_new_item'  => __( 'Add Prompt', 'image-forge' ),
					'edit_item'     => __( 'Edit Prompt', 'image-forge' ),
					'new_item'      => __( 'New Prompt', 'image-forge' ),
					'view_item'     => __( 'View Prompt', 'image-forge' ),
					'search_items'  => __( 'Search Prompts', 'image-forge' ),
					'not_found'     => __( 'No prompts yet.', 'image-forge' ),
					'menu_name'     => __( 'Saved Prompts', 'image-forge' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => 'image-forge',
				'show_in_rest'    => false,
				'hierarchical'    => false,
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
				'capabilities'    => $admin_caps,
			)
		);
	}

	/**
	 * Add the prompt text meta box to the edit screen.
	 */
	public function add_meta_box() {
		add_meta_box(
			'imgforge_prompt_text',
			__( 'Prompt', 'image-forge' ),
			array( $this, 'render_meta_box' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Render the prompt text textarea.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'imgforge_save_prompt', 'imgforge_prompt_nonce' );
		$text = get_post_meta( $post->ID, self::META_KEY, true );
		?>
		<p>
			<textarea name="imgforge_prompt_text" rows="5" class="large-text"
				placeholder="<?php esc_attr_e( 'Describe the image you want.', 'image-forge' ); ?>"><?php echo esc_textarea( $text ); ?></textarea>
		</p>
		<p class="description"><?php esc_html_e( 'This text is offered in the selector on the Generate Image page.', 'image-forge' ); ?></p>
		<p class="description">
			<?php
			printf(
				/* translators: 1: square bracket placeholder example, 2: curly brace placeholder example. */
				esc_html__( 'Wrap a word in brackets to turn it into a fill-in field, for example %1$s or %2$s. Both styles work the same way, and the Generate Image page asks for each value before it inserts the prompt.', 'image-forge' ),
				'<code>[subject]</code>',
				'<code>{style}</code>'
			);
			?>
		</p>
		<?php
	}

	/**
	 * Save the prompt text. Verifies nonce and capability first.
	 */
	public function save_meta( $post_id, $post ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['imgforge_prompt_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['imgforge_prompt_nonce'] ) ), 'imgforge_save_prompt' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$text = isset( $_POST['imgforge_prompt_text'] )
			? sanitize_textarea_field( wp_unslash( $_POST['imgforge_prompt_text'] ) )
			: '';
		update_post_meta( $post_id, self::META_KEY, $text );
	}

	/**
	 * Find the placeholders in a prompt, in the order they first appear.
	 */
	public static function parse_variables( $text ) {
		$text = (string) $text;

		if ( ! preg_match_all( self::VAR_PATTERN, $text, $matches, PREG_SET_ORDER ) ) {
			return array();
		}

		$variables = array();
		foreach ( $matches as $match ) {
			$name = isset( $match[1] ) && '' !== $match[1] ? $match[1] : ( isset( $match[2] ) ? $match[2] : '' );
			$name = trim( $name );
			if ( '' === $name ) {
				continue;
			}

			$key = strtolower( $name );
			if ( isset( $variables[ $key ] ) ) {
				continue;
			}

			$variables[ $key ] = array(
				'key'   => $key,
				'label' => $name,
			);
		}

		return array_values( $variables );
	}

	/**
	 * Return all saved prompts for the selector.
	 */
	public static function get_all() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}

		$version   = (int) get_option( self::CACHE_VERSION_OPTION, 0 );
		$cache_key = 'prompts_s' . self::CACHE_SCHEMA . '_v' . $version;

		$cached = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			$cache = $cached;
			return $cache;
		}

		$posts = get_posts(
			array(
				'post_type'              => self::POST_TYPE,
				'post_status'            => 'publish',
				'numberposts'            => 200,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'suppress_filters'       => false,
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);

		$prompts = array();
		foreach ( $posts as $post ) {
			$text = (string) get_post_meta( $post->ID, self::META_KEY, true );
			if ( '' === trim( $text ) ) {
				continue;
			}
			$prompts[] = array(
				'id'     => (int) $post->ID,
				'name'   => $post->post_title,
				'prompt' => $text,
				'vars'   => self::parse_variables( $text ),
			);
		}

		wp_cache_set( $cache_key, $prompts, self::CACHE_GROUP, DAY_IN_SECONDS );

		$cache = $prompts;
		return $cache;
	}
}
