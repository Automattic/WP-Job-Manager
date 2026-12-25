<?php
/**
 * File containing the class WP_Job_Manager_Post_Types.
 *
 * @package wp-job-manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles displays and hooks for the Job Listing custom post type.
 *
 * @since 1.0.0
 */
class WP_Job_Manager_Post_Types {

	const PERMALINK_OPTION_NAME = 'job_manager_permalinks';

	/** Post Types */

	/**
	 * Constant for the post type name used for job listings.
	 */
	public const PT_LISTING = 'job_listing';

	/**
	 * Constant for the post type name used for saving guest user data.
	 */
	public const PT_GUEST_USER = 'job_guest_user';

	/** Capabilities */

	/**
	 * Constant for the capability name used for managing the job listings.
	 */
	public const CAP_MANAGE_LISTINGS = 'manage_job_listings';

	/**
	 * Constant for the capability name used for editing a job listing.
	 */
	public const CAP_EDIT_LISTING = 'edit_job_listing';

	/**
	 * Constant for the capability name used for reading job listings.
	 */
	public const CAP_READ_LISTING = 'read_job_listing';

	/**
	 * Constant for the capability name used for deleting job listings.
	 */
	public const CAP_DELETE_LISTING = 'delete_job_listing';

	/**
	 * Constant for the capability name used for editing job listings.
	 */
	public const CAP_EDIT_LISTINGS = 'edit_job_listings';

	/**
	 * Plugin-generated media markup kept through the untrusted-media pass, keyed by its
	 * single-use placeholder token. See protect_listing_media_output().
	 *
	 * @var string[]
	 */
	private static $protected_media = [];

	/**
	 * Constant for the capability name used for editing others job listings.
	 */
	public const CAP_EDIT_OTHERS_LISTINGS = 'edit_others_job_listings';

	/**
	 * Constant for the capability name used for publishing job listings.
	 */
	public const CAP_PUBLISH_LISTINGS = 'publish_job_listings';

	/**
	 * Constant for the capability name used for reading private job listings.
	 */
	public const CAP_READ_PRIVATE_LISTINGS = 'read_private_job_listings';

	/**
	 * Constant for the capability name used for deleting job listings.
	 */
	public const CAP_DELETE_LISTINGS = 'delete_job_listings';

	/**
	 * Constant for the capability name used for deleting private job listings.
	 */
	public const CAP_DELETE_PRIVATE_LISTINGS = 'delete_private_job_listings';

	/**
	 * Constant for the capability name used for deleting published job listings.
	 */
	public const CAP_DELETE_PUBLISHED_LISTINGS = 'delete_published_job_listings';

	/**
	 * Constant for the capability name used for deleting others job listings.
	 */
	public const CAP_DELETE_OTHERS_LISTINGS = 'delete_others_job_listings';

	/**
	 * Constant for the capability name used for editing private job listings.
	 */
	public const CAP_EDIT_PRIVATE_LISTINGS = 'edit_private_job_listings';

	/**
	 * Constant for the capability name used for editing published job listings.
	 */
	public const CAP_EDIT_PUBLISHED_LISTINGS = 'edit_published_job_listings';

	/**
	 * Constant for the capability name used for managing job listing terms.
	 */
	public const CAP_MANAGE_LISTING_TERMS = 'manage_job_listing_terms';

	/**
	 * Constant for the capability name used for editing job listing terms.
	 */
	public const CAP_EDIT_LISTING_TERMS = 'edit_job_listing_terms';

	/**
	 * Constant for the capability name used for deleting job listing terms.
	 */
	public const CAP_DELETE_LISTING_TERMS = 'delete_job_listing_terms';

	/**
	 * Constant for the capability name used for assigning job listing terms.
	 */
	public const CAP_ASSIGN_LISTING_TERMS = 'assign_job_listing_terms';

	/**
	 * Constant for the capability name used for the post type used for saving guest user data.
	 */
	public const CAP_GUEST_USER = 'job_guest_user';

	/** Taxonomies */

	/**
	 * Constant for the job listing category taxonomy name.
	 */
	public const TAX_LISTING_CATEGORY = 'job_listing_category';

	/**
	 * Constant for the job listing type taxonomy name.
	 */
	public const TAX_LISTING_TYPE = 'job_listing_type';

	/**
	 * The single instance of the class.
	 *
	 * @var self
	 * @since  1.26.0
	 */
	private static $instance = null;

	/**
	 * Job IDs that were submitted in this request.
	 *
	 * @var array
	 */
	private $submitted_job_ids = [];

	/**
	 * Allows for accessing single instance of class. Class should only be constructed once per call.
	 *
	 * @since  1.26.0
	 * @static
	 * @return self Main instance.
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', [ $this, 'register_post_types' ], 0 );
		add_action( 'init', [ $this, 'prepare_block_editor' ] );
		add_action( 'init', [ $this, 'register_meta_fields' ] );
		add_filter( 'admin_head', [ $this, 'admin_head' ] );
		add_action( 'job_manager_check_for_expired_jobs', [ $this, 'check_for_expired_jobs' ] );
		add_action( 'job_manager_delete_old_previews', [ $this, 'delete_old_previews' ] );

		add_action( 'delete_attachment', [ $this, 'keep_shared_attachment_files' ], 10, 2 );

		add_action( 'transition_post_status', [ $this, 'transition_post_status' ], 10, 3 );

		add_action( 'wp_head', [ $this, 'noindex_expired_filled_job_listings' ], 0 );
		add_action( 'wp_footer', [ $this, 'output_structured_data' ] );
		add_filter( 'wp_sitemaps_posts_query_args', [ $this, 'sitemaps_maybe_hide_filled' ], 10, 2 );
		add_filter( 'wp_sitemaps_post_types', [ $this, 'sitemaps_maybe_hide_restricted_post_type' ] );

		add_filter( 'the_job_description', [ $this, 'filter_job_description' ], 1, 2 );
		add_filter( 'the_content', [ $this, 'filter_listing_content' ], 7 );
		// Run after autoembed (8), do_blocks (9) and do_shortcode (11) so media they produce is removed too.
		add_filter( 'the_job_description', [ $this, 'strip_untrusted_listing_media' ], 20, 2 );
		add_filter( 'the_content', [ $this, 'strip_untrusted_listing_media' ], 20 );
		// After wpautop, shortcode_unautop and strip_shortcodes (10).
		add_filter( 'the_job_description', [ $this, 'expand_filtered_description_shortcodes' ], 11, 2 );
		add_filter( 'the_content', [ $this, 'restore_single_job_content' ], PHP_INT_MAX );
		add_filter( 'tiny_mce_plugins', [ $this, 'disable_untrusted_editor_previews' ] );
		add_filter( 'embed_oembed_discover', [ $this, 'limit_embed_discovery' ] );
		add_filter( 'embed_oembed_html', [ $this, 'limit_listing_embeds' ], 10, 4 );
		add_filter( 'wp_embed_handler_video', [ $this, 'limit_listing_media_embeds' ], 10, 3 );
		add_filter( 'wp_embed_handler_audio', [ $this, 'limit_listing_media_embeds' ], 10, 3 );

		add_filter( 'the_job_description', 'wptexturize' );
		add_filter( 'the_job_description', 'convert_smilies' );
		add_filter( 'the_job_description', 'convert_chars' );
		add_filter( 'the_job_description', 'wpautop' );
		add_filter( 'the_job_description', 'shortcode_unautop' );
		add_filter( 'the_job_description', 'prepend_attachment' );
		if ( '1' === get_option( 'job_manager_strip_job_description_shortcodes' ) ) {
			add_filter( 'the_job_description', 'strip_shortcodes' );
		}
		if ( ! empty( $GLOBALS['wp_embed'] ) ) {
			add_filter( 'the_job_description', [ $GLOBALS['wp_embed'], 'run_shortcode' ], 8 );
			add_filter( 'the_job_description', [ $GLOBALS['wp_embed'], 'autoembed' ], 8 );
		}

		add_action( 'job_manager_application_details_email', [ $this, 'application_details_email' ] );
		add_action( 'job_manager_application_details_url', [ $this, 'application_details_url' ] );

		add_filter( 'wp_insert_post_data', [ $this, 'fix_post_name' ], 10, 2 );
		add_action( 'add_post_meta', [ $this, 'maybe_add_geolocation_data' ], 10, 3 );
		add_action( 'update_post_meta', [ $this, 'update_post_meta' ], 10, 4 );
		add_action( 'wp_insert_post', [ $this, 'maybe_add_default_meta_data' ], 10, 2 );
		add_filter( 'post_types_to_delete_with_user', [ $this, 'delete_user_add_job_listings_post_type' ] );

		add_action( 'transition_post_status', [ $this, 'track_job_submission' ], 10, 3 );

		add_action( 'parse_query', [ $this, 'add_feed_query_args' ] );
		add_action( 'pre_get_posts', [ $this, 'gate_feed_query_for_listings' ] );
		add_action( 'pre_get_posts', [ $this, 'gate_archive_query_for_listings' ] );
		add_action( 'pre_get_posts', [ $this, 'gate_search_query_for_listings' ] );
		add_filter( 'oembed_response_data', [ $this, 'gate_oembed_response_for_listings' ], 10, 2 );

		// Single job content.
		$this->job_content_filter( true );
	}

	/**
	 * Prepare CPTs for special block editor situations.
	 */
	public function prepare_block_editor() {
		if ( false === job_manager_multi_job_type() ) {
			add_filter( 'rest_prepare_taxonomy', [ $this, 'hide_job_type_block_editor_selector' ], 10, 3 );
		}
	}

	/**
	 * Forces job listings to just have the classic block. This is necessary with the use of the classic editor on
	 * the frontend.
	 *
	 * @deprecated 1.35.2
	 *
	 * @param array   $allowed_block_types
	 * @param WP_Post $post
	 * @return array
	 */
	public function force_classic_block( $allowed_block_types, $post ) {
		_deprecated_function( __METHOD__, '1.35.2' );

		if ( self::PT_LISTING === $post->post_type ) {
			return [ 'core/freeform' ];
		}
		return $allowed_block_types;
	}

	/**
	 * Filters a taxonomy returned from the REST API.
	 *
	 * Allows modification of the taxonomy data right before it is returned.
	 *
	 * @param WP_REST_Response $response  The response object.
	 * @param object           $taxonomy  The original taxonomy object.
	 * @param WP_REST_Request  $request   Request used to generate the response.
	 *
	 * @return WP_REST_Response
	 */
	public function hide_job_type_block_editor_selector( $response, $taxonomy, $request ) {
		if (
			self::TAX_LISTING_TYPE === $taxonomy->name
			&& 'edit' === $request->get_param( 'context' )
		) {
			$response->data['visibility']['show_ui'] = false;
		}
		return $response;
	}

	/**
	 * Registers the custom post type and taxonomies.
	 */
	public function register_post_types() {
		if ( post_type_exists( self::PT_LISTING ) ) {
			return;
		}

		$admin_capability = self::CAP_MANAGE_LISTINGS;

		$permalink_structure = self::get_permalink_structure();

		/**
		 * Taxonomies
		 */
		if ( get_option( 'job_manager_enable_categories' ) ) {
			$singular = __( 'Job category', 'wp-job-manager' );
			$plural   = __( 'Job categories', 'wp-job-manager' );

			if ( current_theme_supports( 'job-manager-templates' ) ) {
				$rewrite = [
					'slug'         => $permalink_structure['category_rewrite_slug'],
					'with_front'   => false,
					'hierarchical' => false,
				];
				$public  = true;
			} else {
				$rewrite = false;
				$public  = false;
			}

			register_taxonomy(
				self::TAX_LISTING_CATEGORY,
				apply_filters( 'register_taxonomy_job_listing_category_object_type', [ self::PT_LISTING ] ),
				apply_filters(
					'register_taxonomy_job_listing_category_args',
					[
						'hierarchical'          => true,
						'update_count_callback' => '_update_post_term_count',
						'label'                 => $plural,
						'labels'                => [
							'name'              => $plural,
							'singular_name'     => $singular,
							'menu_name'         => __( 'Categories', 'wp-job-manager' ),
							// translators: Placeholder %s is the plural label of the job listing category taxonomy type.
							'search_items'      => sprintf( __( 'Search %s', 'wp-job-manager' ), $plural ),
							// translators: Placeholder %s is the plural label of the job listing category taxonomy type.
							'all_items'         => sprintf( __( 'All %s', 'wp-job-manager' ), $plural ),
							// translators: Placeholder %s is the singular label of the job listing category taxonomy type.
							'parent_item'       => sprintf( __( 'Parent %s', 'wp-job-manager' ), $singular ),
							// translators: Placeholder %s is the singular label of the job listing category taxonomy type.
							'parent_item_colon' => sprintf( __( 'Parent %s:', 'wp-job-manager' ), $singular ),
							// translators: Placeholder %s is the singular label of the job listing category taxonomy type.
							'edit_item'         => sprintf( __( 'Edit %s', 'wp-job-manager' ), $singular ),
							// translators: Placeholder %s is the singular label of the job listing category taxonomy type.
							'update_item'       => sprintf( __( 'Update %s', 'wp-job-manager' ), $singular ),
							// translators: Placeholder %s is the singular label of the job listing category taxonomy type.
							'add_new_item'      => sprintf( __( 'Add New %s', 'wp-job-manager' ), $singular ),
							// translators: Placeholder %s is the singular label of the job listing category taxonomy type.
							'new_item_name'     => sprintf( __( 'New %s Name', 'wp-job-manager' ), $singular ),
						],
						'show_ui'               => true,
						'show_tagcloud'         => false,
						'public'                => $public,
						'capabilities'          => [
							'manage_terms' => $admin_capability,
							'edit_terms'   => $admin_capability,
							'delete_terms' => $admin_capability,
							'assign_terms' => $admin_capability,
						],
						'rewrite'               => $rewrite,
						'show_in_rest'          => true,
						'rest_base'             => 'job-categories',

					]
				)
			);
		}

		if ( get_option( 'job_manager_enable_types' ) ) {
			$singular = __( 'Job type', 'wp-job-manager' );
			$plural   = __( 'Job types', 'wp-job-manager' );

			if ( current_theme_supports( 'job-manager-templates' ) ) {
				$rewrite = [
					'slug'         => $permalink_structure['type_rewrite_slug'],
					'with_front'   => false,
					'hierarchical' => false,
				];
				$public  = true;
			} else {
				$rewrite = false;
				$public  = false;
			}

			register_taxonomy(
				self::TAX_LISTING_TYPE,
				apply_filters( 'register_taxonomy_job_listing_type_object_type', [ self::PT_LISTING ] ),
				apply_filters(
					'register_taxonomy_job_listing_type_args',
					[
						'hierarchical'         => true,
						'label'                => $plural,
						'labels'               => [
							'name'              => $plural,
							'singular_name'     => $singular,
							'menu_name'         => __( 'Types', 'wp-job-manager' ),
							// translators: Placeholder %s is the plural label of the job listing job type taxonomy type.
							'search_items'      => sprintf( __( 'Search %s', 'wp-job-manager' ), $plural ),
							// translators: Placeholder %s is the plural label of the job listing job type taxonomy type.
							'all_items'         => sprintf( __( 'All %s', 'wp-job-manager' ), $plural ),
							// translators: Placeholder %s is the singular label of the job listing job type taxonomy type.
							'parent_item'       => sprintf( __( 'Parent %s', 'wp-job-manager' ), $singular ),
							// translators: Placeholder %s is the singular label of the job listing job type taxonomy type.
							'parent_item_colon' => sprintf( __( 'Parent %s:', 'wp-job-manager' ), $singular ),
							// translators: Placeholder %s is the singular label of the job listing job type taxonomy type.
							'edit_item'         => sprintf( __( 'Edit %s', 'wp-job-manager' ), $singular ),
							// translators: Placeholder %s is the singular label of the job listing job type taxonomy type.
							'update_item'       => sprintf( __( 'Update %s', 'wp-job-manager' ), $singular ),
							// translators: Placeholder %s is the singular label of the job listing job type taxonomy type.
							'add_new_item'      => sprintf( __( 'Add New %s', 'wp-job-manager' ), $singular ),
							// translators: Placeholder %s is the singular label of the job listing job type taxonomy type.
							'new_item_name'     => sprintf( __( 'New %s Name', 'wp-job-manager' ), $singular ),
						],
						'show_ui'              => true,
						'show_tagcloud'        => false,
						'public'               => $public,
						'capabilities'         => [
							'manage_terms' => $admin_capability,
							'edit_terms'   => $admin_capability,
							'delete_terms' => $admin_capability,
							'assign_terms' => $admin_capability,
						],
						'rewrite'              => $rewrite,
						'show_in_rest'         => true,
						'rest_base'            => 'job-types',
						'meta_box_sanitize_cb' => [ $this, 'sanitize_job_type_meta_box_input' ],
					]
				)
			);
			if ( function_exists( 'wpjm_job_listing_employment_type_enabled' ) && wpjm_job_listing_employment_type_enabled() ) {
				register_meta(
					'term',
					'employment_type',
					[
						'object_subtype'    => self::TAX_LISTING_TYPE,
						'show_in_rest'      => true,
						'type'              => 'string',
						'single'            => true,
						'description'       => esc_html__( 'Employment Type', 'wp-job-manager' ),
						'sanitize_callback' => [ $this, 'sanitize_employment_type' ],
					]
				);
			}
		}

		/**
		 * Post types
		 */
		$singular = __( 'Job', 'wp-job-manager' );
		$plural   = __( 'Jobs', 'wp-job-manager' );

		/**
		 * Set whether to add archive page support when registering the job listing post type.
		 *
		 * @since 1.30.0
		 *
		 * @param bool $enable_job_archive_page
		 */
		if ( apply_filters( 'job_manager_enable_job_archive_page', current_theme_supports( 'job-manager-templates' ) ) ) {
			$has_archive = $permalink_structure['jobs_archive_rewrite_slug'];
		} else {
			$has_archive = false;
		}

		$rewrite = [
			'slug'       => $permalink_structure['job_rewrite_slug'],
			'with_front' => false,
			'feeds'      => true,
			'pages'      => false,
		];

		register_post_type(
			self::PT_LISTING,
			apply_filters(
				'register_post_type_job_listing',
				[
					'labels'                => [
						'name'                  => $plural,
						'singular_name'         => $singular,
						'menu_name'             => esc_html__( 'Job Manager', 'wp-job-manager' ),
						// translators: Placeholder %s is the plural label of the job listing post type.
						'all_items'             => sprintf( esc_html__( 'All %s', 'wp-job-manager' ), $plural ),
						'add_new'               => esc_html__( 'Add New', 'wp-job-manager' ),
						// translators: Placeholder %s is the singular label of the job listing post type.
						'add_new_item'          => sprintf( esc_html__( 'Add %s', 'wp-job-manager' ), $singular ),
						'edit'                  => esc_html__( 'Edit', 'wp-job-manager' ),
						// translators: Placeholder %s is the singular label of the job listing post type.
						'edit_item'             => sprintf( esc_html__( 'Edit %s', 'wp-job-manager' ), $singular ),
						// translators: Placeholder %s is the singular label of the job listing post type.
						'new_item'              => sprintf( esc_html__( 'New %s', 'wp-job-manager' ), $singular ),
						// translators: Placeholder %s is the singular label of the job listing post type.
						'view'                  => sprintf( esc_html__( 'View %s', 'wp-job-manager' ), $singular ),
						// translators: Placeholder %s is the singular label of the job listing post type.
						'view_item'             => sprintf( esc_html__( 'View %s', 'wp-job-manager' ), $singular ),
						// translators: Placeholder %s is the singular label of the job listing post type.
						'search_items'          => sprintf( esc_html__( 'Search %s', 'wp-job-manager' ), $plural ),
						// translators: Placeholder %s is the singular label of the job listing post type.
						'not_found'             => sprintf( esc_html__( 'No %s found', 'wp-job-manager' ), $plural ),
						// translators: Placeholder %s is the plural label of the job listing post type.
						'not_found_in_trash'    => sprintf( esc_html__( 'No %s found in trash', 'wp-job-manager' ), $plural ),
						// translators: Placeholder %s is the singular label of the job listing post type.
						'parent'                => sprintf( esc_html__( 'Parent %s', 'wp-job-manager' ), $singular ),
						'featured_image'        => esc_html__( 'Company Logo', 'wp-job-manager' ),
						'set_featured_image'    => esc_html__( 'Set company logo', 'wp-job-manager' ),
						'remove_featured_image' => esc_html__( 'Remove company logo', 'wp-job-manager' ),
						'use_featured_image'    => esc_html__( 'Use as company logo', 'wp-job-manager' ),
					],
					// translators: Placeholder %s is the plural label of the job listing post type.
					'description'           => sprintf( esc_html__( 'This is where you can create and manage %s.', 'wp-job-manager' ), $plural ),
					'public'                => true,
					'show_ui'               => true,
					'capability_type'       => self::PT_LISTING,
					'map_meta_cap'          => true,
					'publicly_queryable'    => true,
					'exclude_from_search'   => false,
					'hierarchical'          => false,
					'rewrite'               => $rewrite,
					'query_var'             => true,
					'supports'              => [ 'title', 'editor', 'custom-fields', 'publicize', 'thumbnail', 'author' ],
					'has_archive'           => $has_archive,
					'show_in_nav_menus'     => false,
					'delete_with_user'      => true,
					'show_in_rest'          => true,
					'rest_base'             => 'job-listings',
					'rest_controller_class' => 'WP_REST_Posts_Controller',
					'template'              => [ [ 'core/freeform' ] ],
					'template_lock'         => 'all',
					'menu_position'         => 30,
				]
			)
		);

		/**
		 * Feeds
		 */
		add_feed( self::get_job_feed_name(), [ $this, 'job_feed' ] );

		/**
		 * Post status
		 */
		register_post_status(
			'expired',
			[
				'label'                     => _x( 'Expired', 'post status', 'wp-job-manager' ),
				'public'                    => true,
				'protected'                 => true,
				'exclude_from_search'       => true,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				// translators: Placeholder %s is the number of expired posts of this type.
				'label_count'               => _n_noop( 'Expired <span class="count">(%s)</span>', 'Expired <span class="count">(%s)</span>', 'wp-job-manager' ),
			]
		);
		register_post_status(
			'preview',
			[
				'label'                     => _x( 'Preview', 'post status', 'wp-job-manager' ),
				'public'                    => false,
				'exclude_from_search'       => true,
				'show_in_admin_all_list'    => false,
				'show_in_admin_status_list' => true,
				// translators: Placeholder %s is the number of posts in a preview state.
				'label_count'               => _n_noop( 'Preview <span class="count">(%s)</span>', 'Preview <span class="count">(%s)</span>', 'wp-job-manager' ),
			]
		);

		/**
		 * Custom post type used to store guest user data.
		 */
		register_post_type(
			self::PT_GUEST_USER,
			[
				apply_filters(
					'register_post_type_job_guest_user',
					[
						'description'         => esc_html__( 'This is where guest user data is stored.', 'wp-job-manager' ),
						'public'              => false,
						'show_ui'             => false,
						'capability_type'     => self::CAP_GUEST_USER,
						'map_meta_cap'        => false,
						'publicly_queryable'  => false,
						'exclude_from_search' => true,
						'hierarchical'        => false,
						'rewrite'             => false,
						'query_var'           => false,
						'supports'            => [ 'title', 'custom-fields' ],
						'has_archive'         => false,
						'show_in_nav_menus'   => false,
						'show_in_rest'        => false,
					]
				),
			]
		);
	}

	/**
	 * Change label for admin menu item to show number of Job Listing items pending approval.
	 */
	public function admin_head() {
		global $menu;

		$pending_jobs = WP_Job_Manager_Cache_Helper::get_listings_count();

		// No need to go further if no pending jobs, menu is not set, or is not an array.
		if ( empty( $pending_jobs ) || empty( $menu ) || ! is_array( $menu ) ) {
			return;
		}

		// Try to pull menu_name from post type object to support themes/plugins that change the menu string.
		$post_type = get_post_type_object( self::PT_LISTING );
		$plural    = isset( $post_type->labels, $post_type->labels->menu_name ) ? $post_type->labels->menu_name : esc_html__( 'Job Listings', 'wp-job-manager' );

		foreach ( $menu as $key => $menu_item ) {
			if ( strpos( $menu_item[0], $plural ) === 0 ) {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Only way to add pending listing count.
				$menu[ $key ][0] .= " <span class='awaiting-mod update-plugins count-" . esc_attr( $pending_jobs ) . "'><span class='pending-count'>" . absint( number_format_i18n( $pending_jobs ) ) . '</span></span>';
				break;
			}
		}
	}

	/**
	 * Filter the post content of job listings.
	 *
	 * @since 1.33.0
	 * @param string $post_content Post content to filter.
	 */
	public static function output_kses_post( $post_content ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by kses_listing_html().
		echo self::kses_listing_html( $post_content, self::kses_allowed_html() );
	}

	/**
	 * Filters HTML that holds text from a listing, for printing. Use this in place of wp_kses() and
	 * wp_kses_post() after text was prepared with encode_brackets().
	 *
	 * The HTML filter in WordPress 7.2 drops the zero from an encoded bracket, which makes it one that
	 * WordPress turns back into a bracket while it expands shortcodes. See encode_brackets().
	 *
	 * @since 2.4.13
	 *
	 * @param string       $html         HTML to filter.
	 * @param array|string $allowed_html Allowed HTML, as for wp_kses(). Defaults to what posts allow.
	 * @return string
	 */
	public static function kses_listing_html( $html, $allowed_html = 'post' ) {
		return strtr(
			wp_kses( $html, $allowed_html ),
			[
				'&#91;' => '&#091;',
				'&#93;' => '&#093;',
			]
		);
	}

	/**
	 * Files that must not be removed while an attachment sharing them is deleted.
	 *
	 * @var string[]
	 */
	private static $shared_attachment_files = [];

	/**
	 * Keeps an attachment's files on disk when another attachment still references the same
	 * file: deleting a job listing's attachment then removes only the attachment itself.
	 *
	 * @since 2.4.10
	 * @access private
	 *
	 * @param int     $attachment_id Attachment being deleted.
	 * @param WP_Post $attachment    Attachment post, when available.
	 */
	public function keep_shared_attachment_files( $attachment_id, $attachment = null ) {
		$attachment = $attachment ? $attachment : get_post( $attachment_id );

		if ( ! $attachment || ! $attachment->post_parent || self::PT_LISTING !== get_post_type( $attachment->post_parent ) ) {
			return;
		}

		$relative_path = get_post_meta( $attachment_id, '_wp_attached_file', true );

		if ( ! $relative_path ) {
			return;
		}

		$other_attachments = get_posts(
			[
				'post_type'        => 'attachment',
				'post_status'      => 'any',
				'post__not_in'     => [ $attachment_id ], // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- One post.
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'meta_key'         => '_wp_attached_file', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'       => $relative_path, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'suppress_filters' => false,
			]
		);

		if ( ! $other_attachments ) {
			return;
		}

		self::$shared_attachment_files = array_merge( self::$shared_attachment_files, $this->attachment_file_paths( $attachment_id ) );

		add_filter( 'wp_delete_file', [ $this, 'skip_shared_file_delete' ] );
	}

	/**
	 * Keeps a file out of an attachment deletion when it was marked as still referenced.
	 *
	 * @since 2.4.10
	 * @access private
	 *
	 * @param string $path File about to be deleted.
	 * @return string Empty string to keep the file, or the path unchanged.
	 */
	public function skip_shared_file_delete( $path ) {
		$key = array_search( wp_normalize_path( (string) $path ), self::$shared_attachment_files, true );

		if ( false === $key ) {
			return $path;
		}

		unset( self::$shared_attachment_files[ $key ] );

		return '';
	}

	/**
	 * Every file on disk that deleting the attachment would remove.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string[] Normalized absolute paths.
	 */
	private function attachment_file_paths( $attachment_id ) {
		$paths = [];
		$file  = get_attached_file( $attachment_id, true );

		if ( ! $file ) {
			return $paths;
		}

		$paths[] = $file;
		$dir     = dirname( $file );
		$meta    = wp_get_attachment_metadata( $attachment_id );

		$original_image = wp_get_original_image_path( $attachment_id, true );
		if ( $original_image ) {
			$paths[] = $original_image;
		}

		if ( is_array( $meta ) && ! empty( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size ) {
				if ( ! empty( $size['file'] ) ) {
					$paths[] = path_join( $dir, $size['file'] );
				}
			}
		}

		$backup_sizes = get_post_meta( $attachment_id, '_wp_attachment_backup_sizes', true );

		if ( is_array( $backup_sizes ) ) {
			foreach ( $backup_sizes as $size ) {
				if ( ! empty( $size['file'] ) ) {
					$paths[] = path_join( $dir, $size['file'] );
				}
			}
		}

		return array_map( 'wp_normalize_path', $paths );
	}

	/**
	 * Restricts listing content written by an author who can't post unfiltered HTML: the content
	 * is limited to the listing's allowed tags, and its shortcodes are not expanded.
	 *
	 * @since 2.4.9
	 *
	 * @param string  $content Listing content.
	 * @param WP_Post $post    Job listing.
	 * @return string
	 */
	public static function restrict_listing_content( $content, $post ) {
		if ( self::is_trusted_listing( $post ) ) {
			return $content;
		}

		return self::restrict_content_html( $content );
	}

	/**
	 * Restricts HTML content to the listing's allowed tags, with shortcodes and blocks kept
	 * as the text that was written instead of being expanded.
	 *
	 * @since 2.4.10
	 *
	 * @param string $content HTML content.
	 * @return string
	 */
	public static function restrict_content_html( $content ) {
		$content = wp_kses( $content, self::restricted_allowed_html() );
		// Not strip_shortcodes(): that would remove the text inside enclosing shortcodes with them.
		$content = job_manager_unwrap_shortcodes( $content );

		// Drop block delimiters so dynamic blocks aren't rendered from the content later.
		$content = preg_replace( '/<!--\s*\/?wp:.*?-->/s', '', $content );

		// Keep any remaining brackets, such as an escaped [[shortcode]], from being expanded later.
		return self::encode_brackets( self::encode_brackets_in_tags( $content ) );
	}

	/**
	 * The listing whose content is passing through the content filters. A description can be
	 * requested for a listing other than the current post, and the embed filters aren't told
	 * which post they are working on.
	 *
	 * @var WP_Post|null
	 */
	private static $listing_in_progress = null;

	/**
	 * Gets the untrusted listing whose content is being processed: the one the content filters
	 * were started for, or else the current post.
	 *
	 * @return WP_Post|null The listing, or null when the content isn't an untrusted listing's.
	 */
	private static function get_untrusted_listing_in_progress() {
		$post = self::$listing_in_progress ? self::$listing_in_progress : self::get_listing_for_content();

		return $post && ! self::is_trusted_listing( $post ) ? $post : null;
	}

	/**
	 * Percent-encodes bracket characters inside HTML tags, so nothing in an attribute is read as
	 * a shortcode.
	 *
	 * Encoding a bracket as a character reference only holds in text. Inside a tag, the HTML
	 * filter decodes attribute values and writes them back, which turns the reference into a
	 * bracket again, and WordPress expands shortcodes found in attribute values. So inside tags
	 * the bracket itself is replaced, however it was written.
	 *
	 * The content is split into tags the same way WordPress splits it to look for shortcodes,
	 * so both agree on what a tag is, including in markup that isn't well formed. In each tag,
	 * every bracket character is replaced, and so is every character reference that PHP
	 * decodes to a bracket. No list of the ways to write a bracket is kept here.
	 *
	 * @since 2.4.11
	 * @since 2.4.12 Public.
	 *
	 * @param string $content HTML content.
	 * @return string
	 */
	public static function encode_brackets_in_tags( $content ) {
		$brackets = [
			'[' => '%5B',
			']' => '%5D',
		];

		$parts = wp_html_split( $content );

		foreach ( $parts as $index => $part ) {
			if ( '' === $part || '<' !== $part[0] ) {
				continue;
			}

			// A decimal, hexadecimal or named reference, with or without its semicolon.
			$part = preg_replace_callback(
				'/&(?:#[0-9]+|#x[0-9a-f]+|[a-z][a-z0-9]*);?/i',
				function ( $reference ) use ( $brackets ) {
					$character = html_entity_decode( rtrim( $reference[0], ';' ) . ';', ENT_QUOTES | ENT_HTML5 );

					return isset( $brackets[ $character ] ) ? $brackets[ $character ] : $reference[0];
				},
				$part
			);

			$parts[ $index ] = strtr( $part, $brackets );
		}

		return implode( '', $parts );
	}

	/**
	 * Percent-encodes bracket characters in a URL from a listing field, however they were written, so that no part
	 * of the URL is read as a shortcode where it is printed.
	 *
	 * A URL can hold a bracket outside its path, where cleaning it as a URL keeps the bracket: the host part allows
	 * them. It can also hold a character reference to one, which is a bracket again once the HTML filter has decoded
	 * the attribute it was printed in. The URL is decoded until it stops changing to find out, and is returned as it
	 * was given when it has no bracket in any form.
	 *
	 * @since 2.4.12
	 *
	 * @param string $url URL, not yet escaped for output.
	 * @return string
	 */
	public static function encode_brackets_in_url( $url ) {
		$url     = (string) $url;
		$decoded = $url;

		for ( $pass = 0; $pass < 5; $pass++ ) {
			// A decimal, hexadecimal or named reference, with or without its semicolon.
			$next = preg_replace_callback(
				'/&(?:#[0-9]+|#x[0-9a-f]+|[a-z][a-z0-9]*);?/i',
				function ( $reference ) {
					$complete = rtrim( $reference[0], ';' ) . ';';
					$decoded  = html_entity_decode( $complete, ENT_QUOTES | ENT_HTML5 );

					// Not a reference to anything: leave it as it was written.
					return $decoded === $complete ? $reference[0] : $decoded;
				},
				$decoded
			);

			if ( null === $next || $next === $decoded ) {
				break;
			}

			$decoded = $next;
		}

		// Still changing: nothing meant as a URL is encoded this many times over.
		if ( 5 === $pass ) {
			return '';
		}

		if ( false === strpbrk( $decoded, '[]' ) ) {
			return $url;
		}

		return strtr(
			$decoded,
			[
				'[' => '%5B',
				']' => '%5D',
			]
		);
	}

	/**
	 * Stops WordPress from fetching a URL to discover an embed while it processes the content of
	 * an untrusted listing. The URL was chosen by the listing's author; embeds from the providers
	 * WordPress already knows don't need discovery and still work.
	 *
	 * @since 2.4.11
	 * @access private
	 *
	 * @param bool $discover Whether discovery is enabled.
	 * @return bool
	 */
	public function limit_embed_discovery( $discover ) {
		return self::get_untrusted_listing_in_progress() ? false : $discover;
	}

	/**
	 * Shows a link instead of a media player for the address of a media file in an untrusted
	 * listing. WordPress turns such an address into a player shortcode, which is only removed
	 * again where the media pass runs; a link needs nothing after it.
	 *
	 * @since 2.4.11
	 * @access private
	 *
	 * @param string $html Shortcode for the player.
	 * @param array  $attr Embed attributes.
	 * @param string $url  URL of the media file.
	 * @return string
	 */
	public function limit_listing_media_embeds( $html, $attr, $url ) {
		if ( ! self::get_untrusted_listing_in_progress() ) {
			return $html;
		}

		return '<a href="' . esc_url( $url ) . '">' . esc_html( $url ) . '</a>';
	}

	/**
	 * Replaces an embed in an untrusted listing with a link unless it comes from a provider
	 * WordPress already knows. This also covers embeds that were discovered and cached before
	 * discovery was limited. Brackets in the embeds that are kept are encoded, for any listing.
	 *
	 * @since 2.4.11
	 * @access private
	 *
	 * @param string|false $html    Embed markup.
	 * @param string       $url     URL that was embedded.
	 * @param array        $attr    Embed attributes.
	 * @param int          $post_id Post the embed belongs to.
	 * @return string|false
	 */
	public function limit_listing_embeds( $html, $url, $attr = [], $post_id = 0 ) {
		// WordPress passes the current post, which isn't always the listing being processed.
		if ( self::$listing_in_progress ) {
			$post = self::$listing_in_progress;
		} else {
			$post = self::get_listing_for_content( $post_id ? get_post( $post_id ) : null );
		}

		if ( ! $html || ! $post ) {
			return $html;
		}

		if ( self::is_trusted_listing( $post ) || _wp_oembed_get_object()->get_provider( $url, [ 'discover' => false ] ) ) {
			return self::encode_brackets_in_embed( $html );
		}

		return $GLOBALS['wp_embed']->maybe_make_link( $url );
	}

	/**
	 * Encodes the brackets in markup from an embed provider, so none of it is read as a shortcode.
	 *
	 * The markup can hold text anyone wrote, such as the text of a post on a social network. That
	 * is so whoever the listing's author is, so this doesn't depend on whether the listing is trusted.
	 *
	 * @since 2.4.13
	 * @access private
	 *
	 * @param string|false $html Embed markup, or false when there is no embed.
	 * @return string|false
	 */
	public static function encode_brackets_in_embed( $html ) {
		return is_string( $html ) ? self::encode_brackets( self::encode_brackets_in_tags( $html ) ) : $html;
	}

	/**
	 * Encodes bracket characters so the text is displayed and never read as a shortcode.
	 *
	 * The zero-padded form matters. WordPress uses `&#91;` and `&#93;` as its own placeholders
	 * while it expands shortcodes and turns every one of them back into a bracket afterwards,
	 * including any that were printed by a shortcode during that pass. Text encoded that way is
	 * a live shortcode again for whatever processes the content next. The padded form is left
	 * alone, so text that was encoded the other way before is re-encoded too.
	 *
	 * @since 2.4.11
	 *
	 * @param string $text Text or HTML.
	 * @return string
	 */
	public static function encode_brackets( $text ) {
		return strtr(
			(string) $text,
			[
				'['     => '&#091;',
				']'     => '&#093;',
				'&#91;' => '&#091;',
				'&#93;' => '&#093;',
			]
		);
	}

	/**
	 * Whether a listing's content is trusted to use shortcodes, blocks and media.
	 *
	 * @since 2.4.9
	 * @since 2.4.10 Public.
	 *
	 * @param WP_Post $post Job listing.
	 * @return bool
	 */
	public static function is_trusted_listing( $post ) {
		/**
		 * Filter whether a listing's content may use shortcodes, blocks and media.
		 *
		 * Descriptions can be submitted from the frontend by guests and subscribers, so by default
		 * only listings whose author can edit job listings have their shortcodes and blocks
		 * expanded, keep media elements, and get media previews in the editor.
		 *
		 * @since 2.4.9
		 * @since 2.4.10 `$post` can be null, when a submission is checked before it is saved.
		 *
		 * @param bool         $allow_shortcodes True when the listing author can edit job listings.
		 * @param WP_Post|null $post             Job listing, or null when the submission has no post yet.
		 */
		return (bool) apply_filters( 'job_manager_job_description_allow_shortcodes', user_can( (int) $post->post_author, self::CAP_EDIT_LISTINGS ), $post );
	}

	/**
	 * Gets the job listing to restrict content for: the one given, or else the global post.
	 *
	 * @param WP_Post|null $post Job listing, if known.
	 * @return WP_Post|null The job listing, or null when the content isn't a job listing's.
	 */
	private static function get_listing_for_content( $post = null ) {
		$post = $post instanceof WP_Post ? $post : get_post();

		return $post && self::PT_LISTING === $post->post_type ? $post : null;
	}

	/**
	 * Removes media elements, keeping their fallback content such as a download link.
	 *
	 * @param string $content HTML content.
	 * @return string
	 */
	private static function remove_media_elements( $content ) {
		// The tag name must end at whitespace, a slash or `>`, so custom elements such as <video-player> are kept.
		$content = preg_replace( '#</?(?:video|audio|source|track)(?=[\s/>])(?:[^<>"\']|"[^"]*"|\'[^\']*\')*>#i', '', $content );

		// Encode what's left, such as malformed or joined-up tags, so it can't be parsed as a media element.
		return preg_replace( '#<(\s*/?\s*(?:video|audio|source|track)(?=[\s/>]))#i', '&lt;$1', $content );
	}

	/**
	 * The allowed tags for content from an author who can't post unfiltered HTML. Media elements
	 * are excluded: media players build interactive menus from their markup, so they aren't safe
	 * with values an untrusted submitter supplies. Iframes are excluded too: they would put a
	 * page of the submitter's choosing inside the listing, and in front of a moderator opening
	 * a pending listing. Embeds for trusted providers don't come from the author's markup, so
	 * they are unaffected.
	 *
	 * @since 2.4.9
	 * @since 2.4.10 `iframe` is no longer allowed.
	 *
	 * @return array
	 */
	private static function restricted_allowed_html() {
		$allowed_html = self::kses_allowed_html();

		unset( $allowed_html['video'], $allowed_html['audio'], $allowed_html['source'], $allowed_html['track'], $allowed_html['iframe'] );

		return $allowed_html;
	}

	/**
	 * Removes media elements from untrusted listing content after other filters have run, so a
	 * media player can't be built from a bare media URL that was auto-embedded or from markup a
	 * later filter produced.
	 *
	 * @since 2.4.9
	 *
	 * @param string       $content Content being filtered.
	 * @param WP_Post|null $post    Job listing the content belongs to. Defaults to the global post.
	 * @return string
	 */
	public function strip_untrusted_listing_media( $content, $post = null ) {
		// The last of the filters that process a listing's content.
		self::$listing_in_progress = null;

		$post = self::get_listing_for_content( $post );
		if ( ! $post || self::is_trusted_listing( $post ) ) {
			return $content;
		}

		// Only media elements are removed: on the single listing page this runs over the whole
		// listing template, which has buttons and forms that must be kept.
		$content = self::remove_media_elements( $content );

		return self::restore_protected_media( $content );
	}

	/**
	 * Keeps a piece of plugin-generated media markup through strip_untrusted_listing_media().
	 *
	 * The media pass can't tell the plugin's own markup, such as the company video player built
	 * by WordPress from the listing's saved URL, from markup the author wrote. Plugin-generated
	 * markup is swapped for a single-use random placeholder before the pass and swapped back
	 * after it. The placeholder is generated server-side at render time, so content the author
	 * wrote beforehand can never name one.
	 *
	 * Trusted listings, and output printed outside the filtered content (where no media pass
	 * runs), are returned unchanged. The restored markup re-enters the content after
	 * `do_shortcode` has already run, and no shortcodes in it are expanded here: it can hold
	 * text from an embedded page.
	 *
	 * Generated markup still carries listing data, such as the URL the player was built from.
	 * Markup that doesn't pass is_inert_media_markup() is not kept or returned, for any listing.
	 *
	 * @since 2.4.10
	 * @since 2.4.11 Returns an empty string for markup that fails is_inert_media_markup().
	 * @since 2.4.13 No longer expands shortcodes in the markup.
	 *
	 * @param string           $html Plugin-generated markup to keep.
	 * @param int|WP_Post|null $post Job listing the markup belongs to. Defaults to the global post.
	 * @return string The markup, or the placeholder that will be swapped back for it.
	 */
	public static function protect_listing_media_output( $html, $post = null ) {
		if ( ! self::is_inert_media_markup( $html ) ) {
			return '';
		}

		$post = self::get_listing_for_content( get_post( $post ) );

		if ( ! $post || self::is_trusted_listing( $post ) || ( ! doing_filter( 'the_content' ) && ! doing_filter( 'the_job_description' ) ) ) {
			return $html;
		}

		$token = 'wpjm-protected-media-' . wp_generate_password( 24, false );

		self::$protected_media[ $token ] = $html;

		return '<!-- ' . $token . ' -->';
	}

	/**
	 * Prepares a URL from a listing field for use as the source of a media player or embed.
	 *
	 * A media URL is listing data like any other field, whoever builds the markup around it:
	 * players read it back from the page and build their own interface from it. So the URL has
	 * to be the same string as text, as an attribute value and as a decoded attribute value.
	 * It is used only if all of these hold, and is otherwise treated as empty:
	 *
	 * - cleaning it as a URL a second time doesn't change it;
	 * - decoding it as HTML doesn't change it, so it carries no character references;
	 * - it has no quote, angle bracket or space, which would end an attribute or start a tag.
	 *
	 * This applies to every listing, trusted or not: a URL that fails is never a working media
	 * URL. Bracket characters are percent-encoded so the URL is never read as a shortcode.
	 *
	 * @since 2.4.11
	 *
	 * @param mixed $url URL from a listing field.
	 * @return string The URL, or an empty string when it can't be used as a media source.
	 */
	public static function sanitize_media_url( $url ) {
		if ( ! is_string( $url ) ) {
			return '';
		}

		// An ampersand that was saved encoded is still just a separator. Whatever this leaves
		// is checked below.
		$url = str_replace( '&amp;', '&', $url );
		$url = esc_url_raw( trim( $url ), [ 'http', 'https' ] );
		$url = strtr(
			$url,
			[
				'[' => '%5B',
				']' => '%5D',
			]
		);

		if ( '' === $url ) {
			return '';
		}

		// Cleaning removes characters, which can join the text around them into something
		// new. The cleaned URL is what gets checked, and it must already be in its final form.
		if ( esc_url_raw( $url, [ 'http', 'https' ] ) !== $url ) {
			return '';
		}

		if ( html_entity_decode( $url, ENT_QUOTES | ENT_HTML5 ) !== $url ) {
			return '';
		}

		if ( preg_match( '/[<>"\'`\s]/', $url ) ) {
			return '';
		}

		return $url;
	}

	/**
	 * Checks that media markup built from listing data has nothing in its attributes that could
	 * be read as markup once a player or script copies an attribute value back into the page.
	 *
	 * Escaping keeps a value inside its attribute, but the browser decodes the attribute, and
	 * media players write the decoded value into their own interface. This reads the values as
	 * the browser will, using WordPress's HTML parser. After decoding, a URL attribute of any
	 * element must be free of angle brackets and quotes, and any other attribute of a media
	 * element must be free of angle brackets. Quotes are allowed there: player settings are
	 * often JSON in an attribute.
	 *
	 * @since 2.4.11
	 *
	 * @param string $html Markup to check.
	 * @return bool False when the markup must not be printed.
	 */
	public static function is_inert_media_markup( $html ) {
		if ( ! is_string( $html ) ) {
			return false;
		}

		$media_tags     = [ 'VIDEO', 'AUDIO', 'SOURCE', 'TRACK', 'EMBED', 'OBJECT' ];
		$url_attributes = [ 'src', 'href', 'poster', 'data', 'srcset' ];
		$tags           = new WP_HTML_Tag_Processor( $html );

		while ( $tags->next_tag() ) {
			$is_media_tag = in_array( $tags->get_tag(), $media_tags, true );

			foreach ( (array) $tags->get_attribute_names_with_prefix( '' ) as $name ) {
				$is_url_attribute = in_array( $name, $url_attributes, true );
				if ( ! $is_media_tag && ! $is_url_attribute ) {
					continue;
				}

				$value = $tags->get_attribute( $name );
				if ( ! is_string( $value ) ) {
					continue;
				}

				// Decoded once more, so a value that only becomes markup when something decodes
				// it a second time is refused as well.
				$value = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5 );

				if ( preg_match( $is_url_attribute ? '/[<>"\'`]/' : '/[<>]/', $value ) ) {
					return false;
				}

				if ( ! class_exists( 'WP_HTML_Decoder' ) && self::has_reference_left_before_wp_66( $value ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Checks a decoded attribute value for a character reference that WordPress 6.4 and 6.5
	 * leave encoded but browsers decode.
	 *
	 * From 6.6 the HTML parser decodes attribute values the way browsers do. Before that it
	 * used PHP's decoder, which only accepts a reference that ends with a semicolon. Browsers
	 * also accept numeric references, and the references for quotes and angle brackets,
	 * without one. A value that still has one of those is treated as not decoded.
	 *
	 * Can be removed when the minimum WordPress version is 6.6.
	 *
	 * @param string $value Attribute value, decoded.
	 * @return bool
	 */
	private static function has_reference_left_before_wp_66( $value ) {
		// A browser doesn't decode a named reference without a semicolon when a letter, digit
		// or equals sign follows it, as in the query string `?lt=1&gt=2`.
		return 1 === preg_match( '/&#x?[0-9a-f]|&(?:lt|gt|quot|apos)(?![a-z0-9=])/i', $value );
	}

	/**
	 * Sanitize media URL meta fields, such as the company video.
	 *
	 * @since 2.4.11
	 *
	 * @param string $meta_value Value of meta field that needs sanitization.
	 * @return string
	 */
	public static function sanitize_meta_field_media_url( $meta_value ) {
		return self::sanitize_media_url( $meta_value );
	}

	/**
	 * Swaps back the markup protected by protect_listing_media_output(). Placeholders are
	 * single-use, and an unknown placeholder, such as one written into listing content by its
	 * author, is left alone as the inert comment it is.
	 *
	 * @since 2.4.10
	 *
	 * @param string $content Content after the media pass.
	 * @return string
	 */
	private static function restore_protected_media( $content ) {
		if ( empty( self::$protected_media ) || false === strpos( $content, 'wpjm-protected-media-' ) ) {
			return $content;
		}

		foreach ( self::$protected_media as $token => $html ) {
			$placeholder = '<!-- ' . $token . ' -->';

			if ( false !== strpos( $content, $placeholder ) ) {
				$content = str_replace( $placeholder, $html, $content );
				unset( self::$protected_media[ $token ] );
			}
		}

		return $content;
	}

	/**
	 * Restricts the job description passed through `the_job_description`, including by templates
	 * that pass the raw post content.
	 *
	 * @since 2.4.9
	 *
	 * @param string       $description Job description.
	 * @param WP_Post|null $post        Job listing the description belongs to. Defaults to the global post.
	 * @return string
	 */
	public function filter_job_description( $description, $post = null ) {
		$post = self::get_listing_for_content( $post );

		self::$listing_in_progress = $post;

		if ( ! $post ) {
			return $description;
		}

		return self::restrict_listing_content( $description, $post );
	}

	/**
	 * Turns off the editor's media previews (wpview) for listings by untrusted authors, so the
	 * editor doesn't build media players from their content.
	 *
	 * @since 2.4.9
	 *
	 * @param string[] $plugins TinyMCE plugins.
	 * @return string[]
	 */
	public function disable_untrusted_editor_previews( $plugins ) {
		if ( ! is_admin() ) {
			return $plugins;
		}

		$post = self::get_listing_for_content();
		if ( ! $post || self::is_trusted_listing( $post ) ) {
			return $plugins;
		}

		return array_values( array_diff( $plugins, [ 'wpview' ] ) );
	}

	/**
	 * Restricts job listing content shown through `the_content` outside the single listing
	 * template, such as in search results, archives, query loops and the REST API.
	 *
	 * @since 2.4.9
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function filter_listing_content( $content ) {
		$post = self::get_listing_for_content();

		self::$listing_in_progress = $post;

		if ( ! $post ) {
			return $content;
		}

		return self::restrict_listing_content( $content, $post );
	}

	/**
	 * Returns the expanded set of tags allowed in job listing content.
	 *
	 * @since 1.33.0
	 * @return array
	 */
	private static function kses_allowed_html() {
		$allowed_html = wp_kses_allowed_html( 'post' );

		// Listing content doesn't need <track> elements.
		unset( $allowed_html['track'] );

		/**
		 * Change the allowed tags in job listing content.
		 *
		 * @since 1.33.0
		 *
		 * @param array $allowed_html Tags allowed in job listing posts.
		 */
		return apply_filters(
			'job_manager_kses_allowed_html',
			array_replace_recursive( // phpcs:ignore PHPCompatibility.FunctionUse.NewFunctions.array_replace_recursiveFound
				$allowed_html,
				[
					'iframe' => [
						'src'             => true,
						'width'           => true,
						'height'          => true,
						'frameborder'     => true,
						'marginwidth'     => true,
						'marginheight'    => true,
						'scrolling'       => true,
						'title'           => true,
						'allow'           => true,
						'allowfullscreen' => true,
						'sandbox'         => true,
						'security'        => true,
						'loading'         => true,
						'referrerpolicy'  => true,
					],
				]
			)
		);
	}

	/**
	 * Sanitize job type meta box input data from WP admin.
	 *
	 * @param WP_Taxonomy $taxonomy  Taxonomy being sterilized.
	 * @param mixed       $input     Raw term data from the 'tax_input' field.
	 * @return int[]|int
	 */
	public function sanitize_job_type_meta_box_input( $taxonomy, $input ) {
		if ( is_array( $input ) ) {
			return array_map( 'intval', $input );
		}
		return intval( $input );
	}

	/**
	 * Toggles content filter on and off.
	 *
	 * @param bool $enable
	 */
	private function job_content_filter( $enable ) {
		if ( ! $enable ) {
			remove_filter( 'the_content', [ $this, 'job_content' ] );
		} else {
			add_filter( 'the_content', [ $this, 'job_content' ] );
		}
	}

	/**
	 * Adds extra content before/after the post for single job listings.
	 *
	 * @param string $content
	 * @return string
	 */
	public function job_content( $content ) {
		global $post;

		if (
			! is_singular( self::PT_LISTING ) ||
			! in_the_loop() ||
			self::PT_LISTING !== $post->post_type ||
			( post_password_required() && ! is_super_admin() )
		) {
			return $content;
		}

		/**
		 * Filters whether the single listing template is kept apart from the other `the_content` filters.
		 *
		 * The template prints listing fields, forms and request data. Kept apart, none of that passes through
		 * the filters WordPress and other plugins run on post content, such as shortcode expansion: the filters
		 * see a placeholder, and the rendered template takes its place after the last of them. Shortcodes in the
		 * description of a trusted listing are still expanded.
		 *
		 * Return false to pass the rendered template through the content filters, as before 2.4.12. Shortcodes
		 * anywhere in the template's output are then expanded, including in text that visitors supply.
		 *
		 * @since 2.4.12
		 *
		 * @param bool    $isolate True to keep the template apart from the content filters.
		 * @param WP_Post $post    Job listing.
		 */
		$isolate = (bool) apply_filters( 'job_manager_isolate_single_job_content', true, $post );

		ob_start();

		$this->job_content_filter( false );

		$was_isolating   = self::$isolating;
		self::$isolating = $isolate;

		do_action( 'job_content_start' );

		get_job_manager_template_part( 'content-single', self::PT_LISTING );

		do_action( 'job_content_end' );

		$job_content = ob_get_clean();

		self::$isolating = $was_isolating;

		$this->job_content_filter( true );

		$job_content = apply_filters( 'job_manager_single_job_content', $job_content, $post );

		if ( ! $isolate ) {
			return $job_content;
		}

		// What the later content filters would have done to the template that is still wanted.
		$job_content = $this->strip_untrusted_listing_media( (string) $job_content );
		$job_content = wp_filter_content_tags( $job_content );

		$token = 'wpjm-single-job-' . wp_generate_password( 24, false );

		self::$held_content[ $token ] = $job_content;

		return '<div class="' . $token . '"></div>';
	}

	/**
	 * Rendered single listing templates waiting to take the place of their placeholders, by placeholder token.
	 *
	 * @var string[]
	 */
	private static $held_content = [];

	/**
	 * Whether the single listing template is being rendered apart from the content filters.
	 *
	 * @var bool
	 */
	private static $isolating = false;

	/**
	 * Whether the description is being prepared by wpjm_get_the_job_description(), which leaves its shortcodes for
	 * wpjm_the_job_description() to expand.
	 *
	 * @var bool
	 */
	private static $holding_description_shortcodes = false;

	/**
	 * Puts the rendered single listing template in the place of its placeholder, after every other content filter.
	 *
	 * The placeholder is named with a random token made for the one render, so nothing written beforehand can name it.
	 *
	 * @since 2.4.12
	 * @access private
	 *
	 * @param string $content Content being filtered.
	 * @return string
	 */
	public function restore_single_job_content( $content ) {
		if ( empty( self::$held_content ) || ! is_string( $content ) || false === strpos( $content, 'wpjm-single-job-' ) ) {
			return $content;
		}

		foreach ( self::$held_content as $token => $job_content ) {
			if ( false === strpos( $content, $token ) ) {
				continue;
			}

			unset( self::$held_content[ $token ] );

			// A filter may have rewritten the placeholder element, so it is found by its token.
			$content = preg_replace_callback(
				'/<div\b[^<>]*' . preg_quote( $token, '/' ) . '[^<>]*>\s*<\/div>/',
				function () use ( $job_content ) {
					return $job_content;
				},
				$content,
				1
			);
		}

		return $content;
	}

	/**
	 * Expands the shortcodes in the description of a trusted listing while the single listing template is rendered
	 * apart from the content filters. Only the description is searched for shortcodes: the rest of the template
	 * never is. Anywhere else, the description is returned unchanged.
	 *
	 * @since 2.4.12
	 *
	 * @param string           $description Job description, ready to print.
	 * @param int|WP_Post|null $post        Job listing the description belongs to. Defaults to the global post.
	 * @return string
	 */
	public static function expand_description_shortcodes( $description, $post = null ) {
		if ( ! self::$isolating || ! is_string( $description ) || false === strpos( $description, '[' ) ) {
			return $description;
		}

		$post = self::get_listing_for_content( null === $post ? null : get_post( $post ) );
		if ( ! $post || ! self::is_trusted_listing( $post ) ) {
			return $description;
		}

		return do_shortcode( $description );
	}

	/**
	 * Expands the shortcodes in a description that a template passes through `the_job_description` itself, as the
	 * templates of older versions did. wpjm_the_job_description() expands them after it has filtered the HTML.
	 *
	 * @since 2.4.12
	 * @access private
	 *
	 * @param string       $description Job description.
	 * @param WP_Post|null $post        Job listing the description belongs to. Defaults to the global post.
	 * @return string
	 */
	public function expand_filtered_description_shortcodes( $description, $post = null ) {
		return self::$holding_description_shortcodes ? $description : self::expand_description_shortcodes( $description, $post );
	}

	/**
	 * Sets whether shortcodes in a description passing through `the_job_description` are left for the caller to expand.
	 *
	 * @since 2.4.12
	 * @access private
	 *
	 * @param bool $hold True to leave them.
	 * @return bool The previous setting.
	 */
	public static function hold_description_shortcodes( $hold ) {
		$previous                             = self::$holding_description_shortcodes;
		self::$holding_description_shortcodes = (bool) $hold;

		return $previous;
	}

	/**
	 * Builds a meta query matching job listings by location, tolerating common Latin
	 * accent differences between the search term and the stored value (e.g. a search
	 * for "Asnieres" also matches a listing stored as "Asnières").
	 *
	 * @param string $search_location Location search term(s), separated by `;` for OR matching.
	 * @return array Meta query clause.
	 * @since $$next-version$$
	 */
	public static function get_location_meta_query( $search_location ) {
		$location_meta_keys = [ 'geolocation_formatted_address', '_job_location', 'geolocation_state_long' ];
		$location_search    = [ 'relation' => 'OR' ];

		foreach ( explode( ';', $search_location ) as $location ) {
			$location = trim( $location );
			if ( '' === $location ) {
				continue;
			}

			$location_subquery = [ 'relation' => 'OR' ];
			foreach ( $location_meta_keys as $meta_key ) {
				$location_subquery[] = [
					'key'     => $meta_key,
					'value'   => self::get_accent_insensitive_regex( $location ),
					'compare' => 'REGEXP',
				];
			}
			$location_search[] = $location_subquery;
		}

		return $location_search;
	}

	/**
	 * Turns a search term into a REGEXP pattern that also matches common Latin accented
	 * variants of its letters, so plain and accented spellings match each other.
	 *
	 * Note: `meta_query` REGEXP runs per row without index support for these patterns
	 * and is materially more CPU-costly than `LIKE`; operators on `utf8mb4_unicode_*_ci`
	 * collations already fold accents via the collation and may not need this path. This
	 * code is kept for `utf8mb4_bin` installs and other cases where the collation alone
	 * does not produce the desired match.
	 *
	 * The accent table covers French/Iberian/Italian Latin variants only, against NFC
	 * input — NFD-decomposed input (e.g. `é` as `e` + combining U+0301) will not fold.
	 * This is not a general Unicode case-fold.
	 *
	 * @param string $term Raw search term.
	 * @return string REGEXP pattern.
	 * @since $$next-version$$
	 */
	private static function get_accent_insensitive_regex( $term ) {
		static $char_to_variants = null;

		if ( null === $char_to_variants ) {
			$accent_groups    = [
				'aàáâãäåAÀÁÂÃÄÅ',
				'eèéêëEÈÉÊË',
				'iìíîïIÌÍÎÏ',
				'oòóôõöOÒÓÔÕÖ',
				'uùúûüUÙÚÛÜ',
				'cçCÇ',
				'nñNÑ',
				'yýÿYÝŸ',
			];
			$char_to_variants = [];
			foreach ( $accent_groups as $variants ) {
				foreach ( preg_split( '//u', $variants, -1, PREG_SPLIT_NO_EMPTY ) as $character ) {
					$char_to_variants[ $character ] = $variants;
				}
			}
		}

		// `preg_split( '//u', … )` returns false on malformed UTF-8 input.
		// An empty pattern (`REGEXP ''`) matches every row and silently disables
		// location filtering, so fall back to an escaped literal match.
		$chars = preg_split( '//u', $term, -1, PREG_SPLIT_NO_EMPTY );
		if ( false === $chars ) {
			return preg_quote( $term, '/' );
		}

		$pattern = '';
		foreach ( $chars as $character ) {
			$pattern .= isset( $char_to_variants[ $character ] )
				? '[' . $char_to_variants[ $character ] . ']'
				: preg_quote( $character, '/' );
		}

		return $pattern;
	}

	/**
	 * Generates the RSS feed for Job Listings.
	 */
	public function job_feed() {
		global $job_manager_keyword;

		// Browse-capability gate — emit an empty feed (matching the [jobs] shortcode denial)
		// rather than 404 / 403, so feed readers don't error on a configured-private site.
		if ( ! job_manager_user_can_browse_job_listings() ) {
			// phpcs:ignore WordPress.WP.DiscouragedFunctions
			query_posts(
				[
					'post__in'  => [ 0 ],
					'post_type' => self::PT_LISTING,
				]
			);
			add_action( 'rss2_ns', [ $this, 'job_feed_namespace' ] );
			add_action( 'rss2_item', [ $this, 'job_feed_item' ] );
			do_action( 'do_feed_rss2', false );
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Input used to filter public data in feed.
		$input_posts_per_page  = isset( $_GET['posts_per_page'] ) ? absint( $_GET['posts_per_page'] ) : 10;
		$input_search_location = isset( $_GET['search_location'] ) ? sanitize_text_field( wp_unslash( $_GET['search_location'] ) ) : false;

		if ( isset( $_GET['job_types'] ) ) {
			$sanitized_job_types = sanitize_text_field( wp_unslash( $_GET['job_types'] ) );
			$input_job_types     = empty( $sanitized_job_types ) ? false : explode( ',', $sanitized_job_types );
		} else {
			$input_job_types = false;
		}

		if ( isset( $_GET['job_categories'] ) ) {
			$sanitized_job_categories = sanitize_text_field( wp_unslash( $_GET['job_categories'] ) );
			$input_job_categories     = empty( $sanitized_job_categories ) ? false : explode( ',', $sanitized_job_categories );
		} else {
			$input_job_categories = false;
		}

		if ( isset( $_GET['author'] ) ) {
			if ( is_array( $_GET['author'] ) ) {
				// Array-shaped query string (?author[]=1) is not a supported format - fails closed.
				$input_author = [ 0 ];
			} else {
				$input_author = _wpjm_parse_author_ids( sanitize_text_field( wp_unslash( $_GET['author'] ) ) );
			}
		} else {
			$input_author = null;
		}

		$job_manager_keyword = isset( $_GET['search_keywords'] ) ? sanitize_text_field( wp_unslash( $_GET['search_keywords'] ) ) : '';
		$input_featured      = isset( $_GET['featured'] ) ? sanitize_text_field( wp_unslash( $_GET['featured'] ) ) : null;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$query_args = [
			'post_type'           => self::PT_LISTING,
			'post_status'         => 'publish',
			'ignore_sticky_posts' => 1,
			'posts_per_page'      => $input_posts_per_page,
			'paged'               => absint( get_query_var( 'paged', 1 ) ),
			'tax_query'           => [], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Empty.
			'meta_query'          => [], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Empty.
			'has_password'        => false,
		];

		if ( ! empty( $input_search_location ) ) {
			$query_args['meta_query'][] = self::get_location_meta_query( $input_search_location );
		}

		if ( null !== $input_featured ) {
			$query_args['meta_query'][] = [
				'key'   => '_featured',
				'value' => '1' === $input_featured ? '1' : '0',
			];
		}

		// Hide filled positions from the job feed.
		if ( 1 === absint( get_option( 'job_manager_hide_filled_positions' ) ) ) {
			$query_args['meta_query'][] = [
				'key'   => '_filled',
				'value' => '0',
			];
		}

		if ( ! empty( $input_job_types ) ) {
			$query_args['tax_query'][] = [
				'taxonomy' => self::TAX_LISTING_TYPE,
				'field'    => 'slug',
				'terms'    => $input_job_types + [ 0 ],
			];
		}

		if ( ! empty( $input_job_categories ) ) {
			$cats                      = $input_job_categories + [ 0 ];
			$field                     = is_numeric( $cats ) ? 'term_id' : 'slug';
			$operator                  = 'all' === get_option( 'job_manager_category_filter_type', 'all' ) && count( $cats ) > 1 ? 'AND' : 'IN';
			$query_args['tax_query'][] = [
				'taxonomy'         => self::TAX_LISTING_CATEGORY,
				'field'            => $field,
				'terms'            => $cats,
				'include_children' => 'AND' !== $operator,
				'operator'         => $operator,
			];
		}

		if ( [ 0 ] === $input_author ) {
			// The author filter was supplied but yielded no valid IDs. Fail closed via
			// post__in: a listing can legitimately have post_author 0, so author__in => [0]
			// would match orphaned listings instead of excluding them.
			$query_args['post__in'] = [ 0 ];
		} elseif ( null !== $input_author ) {
			$query_args['author__in'] = $input_author;
		}

		// View-capability gate — when the configured View Job Capability denies the current
		// viewer, limit the feed to their own listings, mirroring the per-listing gate
		// enforced by the single listing view and REST API. This overrides any requested
		// author filter: a denied viewer may only ever see their own listings.
		if ( self::viewer_denied_by_view_cap() ) {
			$viewer_id = get_current_user_id();
			if ( $viewer_id ) {
				$query_args['author__in'] = [ $viewer_id ];
			} else {
				// Anonymous: no listings. Post IDs are never 0, so this is a safe empty
				// sentinel — unlike author__in, since a listing can have post_author 0.
				$query_args['post__in'] = [ 0 ];
			}
		}

		if ( ! empty( $job_manager_keyword ) ) {
			$query_args['s'] = $job_manager_keyword;
			add_filter( 'posts_search', 'get_job_listings_keyword_search', 10, 2 );
		}

		if ( empty( $query_args['meta_query'] ) ) {
			unset( $query_args['meta_query'] );
		}

		if ( empty( $query_args['tax_query'] ) ) {
			unset( $query_args['tax_query'] );
		}

		// phpcs:ignore WordPress.WP.DiscouragedFunctions
		query_posts( apply_filters( 'job_feed_args', $query_args ) );
		add_action( 'rss2_ns', [ $this, 'job_feed_namespace' ] );
		add_action( 'rss2_item', [ $this, 'job_feed_item' ] );
		do_action( 'do_feed_rss2', false );
		remove_filter( 'posts_search', 'get_job_listings_keyword_search', 10 );
	}

	/**
	 * Gates core feed queries for the job_listing post type so the default RSS / Atom
	 * endpoints (?feed=rss2&post_type=job_listing, etc.) honor the browse capability and
	 * exclude password-protected listings — matching the hardening applied to the custom
	 * job_feed and AJAX / REST paths.
	 *
	 * @param WP_Query $query The query.
	 */
	public function gate_feed_query_for_listings( $query ) {
		if ( ! $query->is_feed() || ! $query->is_main_query() ) {
			return;
		}

		$post_types = (array) $query->get( 'post_type' );
		if ( ! in_array( self::PT_LISTING, $post_types, true ) && ! self::is_listing_taxonomy_query( $query ) ) {
			return;
		}

		if ( ! job_manager_user_can_browse_job_listings() ) {
			$query->set( 'post__in', [ 0 ] );
			return;
		}

		$query->set( 'has_password', false );

		// Match job_feed(): feeds serve published listings only. Without this, every
		// post status registered 'public' — such as 'expired' — is included on feed queries.
		$query->set( 'post_status', 'publish' );

		// View-capability gate — see job_feed(): restrict a denied viewer to their own
		// listings (none for anonymous) so the default RSS / Atom endpoints do not expose
		// details the single listing view and REST API withhold.
		if ( self::viewer_denied_by_view_cap() ) {
			$viewer_id = get_current_user_id();
			if ( $viewer_id ) {
				$query->set( 'author__in', [ $viewer_id ] );
			} else {
				// Anonymous: no listings. Post IDs are never 0 (safe sentinel); author 0 is not.
				$query->set( 'post__in', [ 0 ] );
			}
		}
	}

	/**
	 * Gates the plain front-end archive queries for job listings — ?post_type=job_listing,
	 * the rewritten jobs archive, and term archives for listing taxonomies — so they honor
	 * the browse capability and the View Job Capability the way the feed, REST and search
	 * paths do. These queries render listing titles and excerpts through the theme with no
	 * other WPJM gate on the way.
	 *
	 * The [jobs] shortcode and the single listing view are untouched: both run their own
	 * queries (this gate acts on the main query only), and singular requests are gated
	 * per-listing by the single view.
	 *
	 * @param WP_Query $query The query.
	 */
	public function gate_archive_query_for_listings( $query ) {
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}

		// Feeds and search have their own gates with feed- and search-specific handling,
		// and singular requests are gated per-listing by the single view.
		if ( $query->is_feed() || $query->is_search() || $query->is_singular() ) {
			return;
		}

		$post_types = (array) $query->get( 'post_type' );
		if ( ! in_array( self::PT_LISTING, $post_types, true ) && ! self::is_listing_taxonomy_query( $query ) ) {
			return;
		}

		if ( ! job_manager_user_can_browse_job_listings() ) {
			$query->set( 'post__in', [ 0 ] );
			return;
		}

		// View-capability gate — mirror the feed gate: restrict a denied viewer to their
		// own listings, none for anonymous.
		if ( self::viewer_denied_by_view_cap() ) {
			$viewer_id = get_current_user_id();
			if ( $viewer_id ) {
				$query->set( 'author__in', [ $viewer_id ] );
			} else {
				// Anonymous: no listings. Post IDs are never 0 (safe sentinel); author 0 is not.
				$query->set( 'post__in', [ 0 ] );
			}
		}
	}

	/**
	 * Whether the query is a term query for a taxonomy attached to job listings, such as
	 * job_listing_category or job_listing_type. Term feeds carry no post_type query var —
	 * the listing constraint comes from the term join — so a post_type check alone misses
	 * them and the feed gate would serve restricted listing bodies through
	 * /job-category/x/feed/ style URLs.
	 *
	 * Where such a taxonomy is also attached to other post types, the whole term feed is
	 * treated as a listing feed and restricted the same way: failing closed for the
	 * non-listing content in the feed is preferred over leaking restricted listings.
	 *
	 * @param WP_Query $query The query.
	 * @return bool
	 */
	private static function is_listing_taxonomy_query( WP_Query $query ) {
		if ( ! $query->is_tax() && ! $query->is_category() && ! $query->is_tag() ) {
			return false;
		}

		if ( empty( $query->tax_query->queries ) ) {
			return false;
		}

		$listing_taxonomies = get_object_taxonomies( self::PT_LISTING );

		foreach ( $query->tax_query->queries as $tax_query ) {
			if ( is_array( $tax_query )
				&& ! empty( $tax_query['taxonomy'] )
				&& in_array( $tax_query['taxonomy'], $listing_taxonomies, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Gates the core front-end search query - and search feeds - so that restricted
	 * job_listing posts are not disclosed through ordinary WordPress search.
	 *
	 * The job_listing post type is registered with `exclude_from_search => false`, so the
	 * default search query (`/?s=...`, and its `&feed=rss2` variant) spans every searchable
	 * post type and renders listing titles and full bodies. That query never reaches the
	 * [jobs] shortcode, AJAX, REST, or single-listing gates, so without this a denied
	 * viewer can read restricted listing bodies through site search and search feeds.
	 *
	 * When the viewer cannot browse listings, or the configured View Job Capability denies
	 * them, job_listing is dropped from the set of searched post types so other types
	 * (posts, pages) are unaffected; if it was the only searched type the query is forced to
	 * return nothing. Mirrors the REST search gate
	 * ({@see WP_Job_Manager_REST_API::gate_search_query_for_listings()}).
	 *
	 * Note: this is intentionally stricter than the single-listing view and the feed gate,
	 * which let a denied *author* still reach their own listings. The search query runs
	 * across every searchable post type, so an `author__in` constraint would also restrict
	 * the viewer's posts and pages. A denied author therefore does not see their own listings
	 * through site search; they remain reachable via the job dashboard and single listing view.
	 *
	 * Password-protected listings are already withheld from search by WP core, so only the
	 * capability boundary is handled here.
	 *
	 * @param WP_Query $query The query.
	 */
	public function gate_search_query_for_listings( $query ) {
		if ( is_admin() || ! $query->is_main_query() || ! $query->is_search() ) {
			return;
		}

		if ( job_manager_user_can_browse_job_listings() && ! self::viewer_denied_by_view_cap() ) {
			return;
		}

		$requested = $query->get( 'post_type' );
		if ( empty( $requested ) || 'any' === $requested ) {
			// No explicit post type: WordPress searches every type with exclude_from_search => false.
			$searched = array_values( get_post_types( [ 'exclude_from_search' => false ] ) );
		} else {
			$searched = array_values( (array) $requested );
		}

		if ( ! in_array( self::PT_LISTING, $searched, true ) ) {
			return;
		}

		$remaining = array_values( array_diff( $searched, [ self::PT_LISTING ] ) );
		if ( $remaining ) {
			// Other types were searched too; keep those, just not listings.
			$query->set( 'post_type', $remaining );
		} else {
			// Listings were the only searched type. Force no results rather than letting
			// WP_Query fall back to the default 'post' type. Post IDs are never 0.
			$query->set( 'post_type', self::PT_LISTING );
			$query->set( 'post__in', [ 0 ] );
		}
	}

	/**
	 * Gates the oEmbed response (`/wp-json/oembed/1.0/embed?url=...`) for a single listing.
	 *
	 * The oEmbed endpoint exposes a published listing's title and author identity as
	 * machine-readable data without reaching the browse gate, single-listing view, or
	 * single-item REST route, so a denied viewer could read restricted listing metadata
	 * through it. Returning empty data makes the endpoint fail closed with a 404, the same
	 * response shape as the single-item REST route
	 * ({@see WP_Job_Manager_REST_API::gate_view_capability_for_single()}).
	 *
	 * The per-listing {@see job_manager_user_can_view_job_listing()} check — which lets an
	 * author reach their own listing and honours the `preview` bypass — is part of the
	 * boundary. This gate is intentionally *stricter* than the single-item REST route and the
	 * single-listing view, which enforce the view capability only: oEmbed is a public
	 * discovery/reference surface, fetched unsolicited by embedding clients, so the browse
	 * capability is enforced too. A consequence is that a browse-denied author cannot reach
	 * even their own listing's oEmbed, unlike the single-item route; their own listings remain
	 * reachable via the job dashboard and the single listing view.
	 *
	 * @param array   $data The response data.
	 * @param WP_Post $post The post object.
	 * @return array
	 */
	public function gate_oembed_response_for_listings( $data, $post ) {
		if ( $post instanceof WP_Post
			&& self::PT_LISTING === $post->post_type
			&& ( ! job_manager_user_can_browse_job_listings() || ! job_manager_user_can_view_job_listing( $post->ID ) ) ) {
			return [];
		}

		return $data;
	}

	/**
	 * Whether the configured View Job Capability denies the current viewer.
	 *
	 * Used to gate listing queries at the query level (feeds, REST search). Mirrors the
	 * capability check in {@see job_manager_user_can_view_job_listing()}; the per-listing
	 * author-owns-it and `preview` bypasses there are handled by callers, by restricting
	 * the query to the viewer's own listings rather than excluding them. When the option is
	 * empty (the default), viewing is unrestricted and this returns false.
	 *
	 * @return bool True when the viewer cannot satisfy the configured view capability.
	 */
	public static function viewer_denied_by_view_cap() {
		$caps = get_option( 'job_manager_view_job_listing_capability' );

		if ( empty( $caps ) ) {
			return false;
		}

		foreach ( (array) $caps as $cap ) {
			if ( current_user_can( $cap ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Adds query arguments in order to make sure that the feed properly queries the 'job_listing' type.
	 *
	 * @param WP_Query $wp
	 */
	public function add_feed_query_args( $wp ) {

		// Let's leave if not the job feed.
		if ( ! isset( $wp->query_vars['feed'] ) || self::get_job_feed_name() !== $wp->query_vars['feed'] ) {
			return;
		}

		// Leave if not a feed.
		if ( false === $wp->is_feed ) {
			return;
		}

		// If the post_type was already set, let's get out of here.
		if ( isset( $wp->query_vars['post_type'] ) && ! empty( $wp->query_vars['post_type'] ) ) {
			return;
		}

		$wp->query_vars['post_type'] = self::PT_LISTING;
	}

	/**
	 * Adds a custom namespace to the job feed.
	 */
	public function job_feed_namespace() {
		echo 'xmlns:job_listing="' . esc_url( site_url() ) . '"' . "\n";
	}

	/**
	 * Adds custom data to the job feed.
	 */
	public function job_feed_item() {
		$post_id        = get_the_ID();
		$location       = get_the_job_location( $post_id );
		$company        = get_the_company_name( $post_id );
		$job_types      = wpjm_get_the_job_types( $post_id );
		$job_categories = wpjm_get_the_job_categories( $post_id );
		$salary         = get_the_job_salary( $post_id );

		if ( $location ) {
			echo '<job_listing:location><![CDATA[' . esc_html( $location ) . "]]></job_listing:location>\n";
		}
		if ( ! empty( $job_types ) ) {
			$job_types_names = implode( ', ', wp_list_pluck( $job_types, 'name' ) );
			echo '<job_listing:job_type><![CDATA[' . esc_html( $job_types_names ) . "]]></job_listing:job_type>\n";
		}
		if ( ! empty( $job_categories ) ) {
			$job_categories_names = implode( ', ', wp_list_pluck( $job_categories, 'name' ) );
			echo '<job_listing:job_category><![CDATA[' . esc_html( $job_categories_names ) . "]]></job_listing:job_category>\n";
		}
		if ( $company ) {
			echo '<job_listing:company><![CDATA[' . esc_html( $company ) . "]]></job_listing:company>\n";
		}
		if ( $salary ) {
			echo '<job_listing:salary><![CDATA[' . esc_html( $salary ) . "]]></job_listing:salary>\n";
		}

		/**
		 * Fires at the end of each job RSS feed item.
		 *
		 * @param int $post_id The post ID of the job.
		 */
		do_action( 'job_feed_item', $post_id );
	}

	/**
	 * Maintenance task to expire jobs.
	 */
	public function check_for_expired_jobs() {
		$expired_date_comparison = current_datetime();
		if ( ! $this->jobs_expires_end_of_day() ) {
			$expired_date_comparison = $expired_date_comparison->add( new DateInterval( 'P1D' ) );
		}

		// Change status to expired.
		$job_ids = get_posts(
			[
				'post_type'      => self::PT_LISTING,
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Used in production with no issues.
					'relation' => 'AND',
					[
						'key'     => '_job_expires',
						'value'   => 0,
						'compare' => '>',
					],
					[
						'key'     => '_job_expires',
						'value'   => $expired_date_comparison->format( 'Y-m-d' ),
						'compare' => '<',
					],
				],
			]
		);

		if ( $job_ids ) {
			foreach ( $job_ids as $job_id ) {
				$job_data                = [];
				$job_data['ID']          = $job_id;
				$job_data['post_status'] = 'expired';
				wp_update_post( $job_data );
			}
		}

		// Delete old expired jobs.

		/**
		 * Set whether or not we should delete expired jobs after a certain amount of time.
		 *
		 * @since 1.0.0
		 *
		 * @param bool $delete_expired_jobs Whether we should delete expired jobs after a certain amount of time. Defaults to false.
		 */
		if ( apply_filters( 'job_manager_delete_expired_jobs', false ) ) {
			/**
			 * Days to preserve expired job listings before deleting them.
			 *
			 * @since 1.0.0
			 *
			 * @param int $delete_expired_jobs_days Number of days to preserve expired job listings before deleting them.
			 */
			$delete_expired_jobs_days = apply_filters( 'job_manager_delete_expired_jobs_days', 30 );

			$date_cutoff = current_datetime()->sub( new DateInterval( 'P' . $delete_expired_jobs_days . 'D' ) );
			$job_ids     = get_posts(
				[
					'post_type'      => self::PT_LISTING,
					'post_status'    => 'expired',
					'fields'         => 'ids',
					'date_query'     => [
						[
							'column' => 'post_modified',
							'before' => $date_cutoff->format( 'Y-m-d' ),
						],
					],
					'posts_per_page' => -1,
				]
			);

			if ( $job_ids ) {
				foreach ( $job_ids as $job_id ) {
					wp_trash_post( $job_id );
				}
			}
		}
	}

	/**
	 * Deletes old previewed jobs after 30 days to keep the DB clean.
	 */
	public function delete_old_previews() {
		// Delete old jobs stuck in preview.
		$date_cutoff = current_datetime()->sub( new DateInterval( 'P30D' ) );
		$job_ids     = get_posts(
			[
				'post_type'      => self::PT_LISTING,
				'post_status'    => 'preview',
				'fields'         => 'ids',
				'date_query'     => [
					[
						'column' => 'post_modified',
						'before' => $date_cutoff->format( 'Y-m-d' ),
					],
				],
				'posts_per_page' => -1,
			]
		);

		if ( $job_ids ) {
			foreach ( $job_ids as $job_id ) {
				wp_delete_post( $job_id, true );
			}
		}
	}

	/**
	 * Typo wrapper for `set_expiry` method.
	 *
	 * @param WP_Post $post
	 * @since 1.0.0
	 * @deprecated 1.0.1
	 */
	public function set_expirey( $post ) {
		_deprecated_function( __METHOD__, '1.0.1', 'WP_Job_Manager_Post_Types::set_expiry' );
		$this->set_expiry( $post );
	}

	/**
	 * Handle tasks related to transition job listing post statuses.
	 *
	 * @access private
	 *
	 * @param string  $new_status The new post status.
	 * @param string  $old_status The old post status.
	 * @param WP_Post $post       The post object.
	 */
	public function transition_post_status( $new_status, $old_status, $post ) {
		if ( self::PT_LISTING !== $post->post_type ) {
			return;
		}

		$published_post_statuses = [ 'publish' ];
		$submitted_post_statuses = [ 'publish', 'pending' ];

		// If we're coming to a published post status from a non-published post status, set the expiry.
		if (
			'new' !== $old_status
			&& in_array( $new_status, $published_post_statuses, true )
			&& ! in_array( $old_status, $published_post_statuses, true )
		) {
			$this->set_expiry( $post );
		}

		// If we're transitioning to a submitted post status on a public submission, fire submitted hook.
		if (
			get_post_meta( $post->ID, '_public_submission', true )
			&& in_array( $new_status, $submitted_post_statuses, true )
			&& ! in_array( $old_status, $submitted_post_statuses, true )
		) {
			$this->submitted_job_ids[] = $post->ID;

			add_action( 'shutdown', [ $this, 'ensure_job_submission_action_triggered' ], 1 );
		}

	}

	/**
	 * Ensures jobs that are submitted on the frontend always have the job submitted action fired.
	 *
	 * @access private
	 */
	public function ensure_job_submission_action_triggered() {
		foreach ( $this->submitted_job_ids as $job_id ) {
			if ( get_post_meta( $job_id, '_public_submission', true ) ) {
				delete_post_meta( $job_id, '_public_submission' );

				/** This action is documented in includes/forms/class-wp-job-manager-form-submit-job.php */
				do_action( 'job_manager_job_submitted', $job_id );
			}
		}

		$this->submitted_job_ids = [];
	}

	/**
	 * Sets expiry date when job status changes.
	 *
	 * @param WP_Post $post
	 */
	public function set_expiry( $post ) {
		if ( self::PT_LISTING !== $post->post_type ) {
			return;
		}

		$expiration_date = $this->get_job_expiration( $post );

		// Clear the expiration field if it has expired.
		if ( $this->has_job_expired( $post ) ) {
			$this->set_job_expiration( $post, null );
		}

		// Only a gated admin edit (metabox nonce + edit capability) may set the expiry date
		// manually. Front-end submissions must have the expiry derived server-side from the
		// configured submission duration, so an attacker-supplied value is ignored here.
		$input_job_expires = null;
		if ( $this->is_authorized_expiry_edit_request( $post ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in is_authorized_expiry_edit_request().
			$input_job_expires = isset( $_POST['_job_expires'] ) ? sanitize_text_field( wp_unslash( $_POST['_job_expires'] ) ) : null;
		}
		$input_job_expires_datetime = ! empty( $input_job_expires ) ? DateTimeImmutable::createFromFormat( 'Y-m-d', $input_job_expires, wp_timezone() ) : null;

		// See if the user has set the expiry manually.
		if ( ! empty( $input_job_expires_datetime ) ) {
			$this->set_job_expiration( $post, $input_job_expires_datetime );
		} elseif ( ! $expiration_date ) {
			// No manual setting? Lets generate a date if there isn't already one.
			$expires = calculate_job_expiry( $post->ID, true );

			$this->set_job_expiration( $post, $expires );

			// In case we are saving a post, ensure post data is updated so the field is not overridden.
			if ( null !== $input_job_expires ) {
				$_POST['_job_expires'] = $expires ? $expires->format( 'Y-m-d' ) : '';
			}
		}
	}

	/**
	 * Whether the current request is authorized to set a job listing's expiry date manually.
	 *
	 * The expiry date may only be supplied directly from the gated admin edit screen, which
	 * carries the `save_meta_data` nonce and requires the edit capability for the listing
	 * (see WP_Job_Manager_Writepanels::save_post()). All other paths — in particular a
	 * front-end submission's preview -> publish transition — must fall back to the
	 * server-side calculated expiry.
	 *
	 * @since 2.4.6
	 *
	 * @param WP_Post $post The job listing being saved.
	 *
	 * @return bool
	 */
	private function is_authorized_expiry_edit_request( $post ) {
		if (
			empty( $_POST['job_manager_nonce'] )
			|| ! wp_verify_nonce( wp_unslash( $_POST['job_manager_nonce'] ), 'save_meta_data' ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce should not be modified.
		) {
			return false;
		}

		return current_user_can( 'edit_post', $post->ID );
	}

	/**
	 * Set the job expiration date.
	 *
	 * @param WP_Post|int       $job          Job post object or ID.
	 * @param DateTimeImmutable $date_expires Date time object for the job expiration date. Null if to be cleared.
	 *
	 * @return false
	 * @throws TypeError When bad argument is passed to `$date_expires`.
	 */
	public function set_job_expiration( $job, $date_expires ) {
		$job = get_post( $job );

		if ( self::PT_LISTING !== $job->post_type ) {
			return false;
		}

		if ( null === $date_expires ) {
			update_post_meta( $job->ID, '_job_expires', '' );
		} elseif ( $date_expires instanceof DateTimeImmutable ) {
			update_post_meta( $job->ID, '_job_expires', $date_expires->format( 'Y-m-d' ) );
		} else {
			throw new TypeError( sprintf( 'The `$date_expires` argument passed to %s must be an instance of DateTimeImmutable or null', __METHOD__ ) );
		}
	}

	/**
	 * Get the job expiration date object.
	 *
	 * @param int|WP_Post $job Job post object or ID.
	 *
	 * @return false|DateTimeImmutable
	 */
	public function get_job_expiration( $job ) {
		$job = get_post( $job );

		if ( self::PT_LISTING !== $job->post_type ) {
			return false;
		}

		$job_expires = false;

		if ( metadata_exists( 'post', $job->ID, '_job_expires' ) ) {
			$expires_str = get_post_meta( $job->ID, '_job_expires', true );

			$job_expires = DateTimeImmutable::createFromFormat( 'Y-m-d', $expires_str, wp_timezone() );
		}

		if ( $job_expires ) {
			$job_expires = $this->prepare_job_expires_time( $job_expires );
		}

		return $job_expires;
	}

	/**
	 * Prepare a job expiration date time object by normalizing the time
	 *
	 * @param DateTimeImmutable $job_expires Job object.
	 *
	 * @return DateTimeImmutable
	 */
	public function prepare_job_expires_time( DateTimeImmutable $job_expires ) {
		if ( $this->jobs_expires_end_of_day() ) {
			return $job_expires->setTime( 23, 59, 59 );
		}

		return $job_expires->setTime( 0, 0 );
	}

	/**
	 * Check if jobs should expire at the end of the day. If not, they'll expire at the start of the day.
	 *
	 * @return bool
	 */
	private function jobs_expires_end_of_day() {
		/**
		 * Override if a job expires at the end of the day instead of start of the day.
		 *
		 * @since 1.35.0
		 *
		 * @param bool $end_of_day True if the job expires at the end of the day; otherwise it will end at the start of the day.
		 */
		return apply_filters( 'job_manager_jobs_expire_end_of_day', true );
	}

	/**
	 * Check if a job has expired.
	 *
	 * @param int|WP_Post $job Job post object or ID.
	 *
	 * @return bool
	 */
	public function has_job_expired( $job ) {
		$expiration = $this->get_job_expiration( $job );

		if ( ! $expiration ) {
			return false;
		}

		return $expiration->getTimestamp() < current_datetime()->getTimestamp();
	}

	/**
	 * Displays the application content when the application method is an email.
	 *
	 * @param stdClass $apply
	 */
	public function application_details_email( $apply ) {
		get_job_manager_template( 'job-application-email.php', [ 'apply' => $apply ] );
	}

	/**
	 * Displays the application content when the application method is a url.
	 *
	 * @param stdClass $apply
	 */
	public function application_details_url( $apply ) {
		get_job_manager_template( 'job-application-url.php', [ 'apply' => $apply ] );
	}

	/**
	 * Fixes post name when wp_update_post changes it.
	 *
	 * @param array $data
	 * @param array $postarr
	 * @return array
	 */
	public function fix_post_name( $data, $postarr ) {
		if ( self::PT_LISTING === $data['post_type']
			&& 'pending' === $data['post_status']
			&& ! current_user_can( 'publish_posts' )
			&& isset( $postarr['post_name'] )
		) {
			$data['post_name'] = $postarr['post_name'];
		}
		return $data;
	}

	/**
	 * Check if a job is editable.
	 *
	 * @since 1.34.1
	 *
	 * @param int $job_id Job ID to check.
	 * @return bool
	 */
	public static function job_is_editable( $job_id ) {
		$job_is_editable = true;
		$post_status     = get_post_status( $job_id );

		if (
			( 'publish' === $post_status && ! wpjm_user_can_edit_published_submissions() )
			|| ( 'publish' !== $post_status && ! job_manager_user_can_edit_pending_submissions() )
		) {
			$job_is_editable = false;
		}

		/**
		 * Allows filtering on whether a job can be edited after it has gone past the `preview` stage.
		 *
		 * @since 1.34.1
		 *
		 * @param bool $job_is_editable If the job is editable.
		 * @param int  $job_id          Job ID to check.
		 */
		return apply_filters( 'job_manager_job_is_editable', $job_is_editable, $job_id );
	}

	/**
	 * Returns the name of the job RSS feed.
	 *
	 * @return string
	 */
	public static function get_job_feed_name() {
		/**
		 * Change the name of the job feed.
		 *
		 * NOTE: When you override this, you must re-save permalink settings to clear the rewrite cache.
		 *
		 * @since 1.32.0
		 *
		 * @param string $job_feed_name Slug used for the job feed.
		 */
		return apply_filters( 'job_manager_job_feed_name', 'job_feed' );
	}

	/**
	 * Get the permalink settings directly from the option.
	 *
	 * @return array Permalink settings option.
	 */
	public static function get_raw_permalink_settings() {
		/**
		 * Option `wpjm_permalinks` was renamed to match other options in 1.32.0.
		 *
		 * Reference to the old option and support for non-standard plugin updates will be removed in 1.34.0.
		 */
		$legacy_permalink_settings = '[]';
		if ( false !== get_option( 'wpjm_permalinks', false ) ) {
			$legacy_permalink_settings = wp_json_encode( get_option( 'wpjm_permalinks', [] ) );
			delete_option( 'wpjm_permalinks' );
		}

		return (array) json_decode( get_option( self::PERMALINK_OPTION_NAME, $legacy_permalink_settings ), true );
	}

	/**
	 * Retrieves permalink settings.
	 *
	 * @see https://github.com/woocommerce/woocommerce/blob/3.0.8/includes/wc-core-functions.php#L1573
	 * @since 1.28.0
	 * @return array
	 */
	public static function get_permalink_structure() {
		// Switch to the site's default locale, bypassing the active user's locale.
		if ( function_exists( 'switch_to_locale' ) && did_action( 'admin_init' ) ) {
			switch_to_locale( get_locale() );
		}

		$permalink_settings = self::get_raw_permalink_settings();

		// First-time activations will get this cleared on activation.
		if ( ! array_key_exists( 'jobs_archive', $permalink_settings ) ) {
			// Create entry to prevent future checks.
			$permalink_settings['jobs_archive'] = '';
			if ( current_theme_supports( 'job-manager-templates' ) ) {
				// This isn't the first activation and the theme supports it. Set the default to legacy value.
				$permalink_settings['jobs_archive'] = _x( 'jobs', 'Post type archive slug - resave permalinks after changing this', 'wp-job-manager' );
			}
			update_option( self::PERMALINK_OPTION_NAME, wp_json_encode( $permalink_settings ) );
		}

		$permalinks = wp_parse_args(
			$permalink_settings,
			[
				'job_base'      => '',
				'category_base' => '',
				'type_base'     => '',
				'jobs_archive'  => '',
			]
		);

		// Ensure rewrite slugs are set. Use legacy translation options if not.
		$permalinks['job_rewrite_slug']          = untrailingslashit( empty( $permalinks['job_base'] ) ? _x( 'job', 'Job permalink - resave permalinks after changing this', 'wp-job-manager' ) : $permalinks['job_base'] );
		$permalinks['category_rewrite_slug']     = untrailingslashit( empty( $permalinks['category_base'] ) ? _x( 'job-category', 'Job category slug - resave permalinks after changing this', 'wp-job-manager' ) : $permalinks['category_base'] );
		$permalinks['type_rewrite_slug']         = untrailingslashit( empty( $permalinks['type_base'] ) ? _x( 'job-type', 'Job type slug - resave permalinks after changing this', 'wp-job-manager' ) : $permalinks['type_base'] );
		$permalinks['jobs_archive_rewrite_slug'] = untrailingslashit( empty( $permalinks['jobs_archive'] ) ? 'job-listings' : $permalinks['jobs_archive'] );

		// Restore the original locale.
		if ( function_exists( 'restore_current_locale' ) && did_action( 'admin_init' ) ) {
			restore_current_locale();
		}
		return $permalinks;
	}

	/**
	 * Generates location data if a post is added.
	 *
	 * @param int    $object_id
	 * @param string $meta_key
	 * @param mixed  $meta_value
	 */
	public function maybe_add_geolocation_data( $object_id, $meta_key, $meta_value ) {
		if ( '_job_location' !== $meta_key || self::PT_LISTING !== get_post_type( $object_id ) ) {
			return;
		}
		do_action( 'job_manager_job_location_edited', $object_id, $meta_value );
	}

	/**
	 * Triggered when updating meta on a job listing.
	 *
	 * @param int    $meta_id
	 * @param int    $object_id
	 * @param string $meta_key
	 * @param mixed  $meta_value
	 */
	public function update_post_meta( $meta_id, $object_id, $meta_key, $meta_value ) {
		if ( self::PT_LISTING !== get_post_type( $object_id ) ) {
			return;
		}

		switch ( $meta_key ) {
			case '_job_location':
				$this->maybe_update_geolocation_data( $meta_id, $object_id, $meta_key, $meta_value );
				break;
			case '_featured':
				$this->maybe_update_menu_order( $meta_id, $object_id, $meta_key, $meta_value );
				break;
		}
	}

	/**
	 * Generates location data if a post is updated.
	 *
	 * @param int    $meta_id (Unused).
	 * @param int    $object_id
	 * @param string $meta_key (Unused).
	 * @param mixed  $meta_value
	 */
	public function maybe_update_geolocation_data( $meta_id, $object_id, $meta_key, $meta_value ) {
		do_action( 'job_manager_job_location_edited', $object_id, $meta_value );
	}

	/**
	 * Maybe sets menu_order if the featured status of a job is changed.
	 *
	 * @param int    $meta_id (Unused).
	 * @param int    $object_id
	 * @param string $meta_key (Unused).
	 * @param mixed  $meta_value
	 */
	public function maybe_update_menu_order( $meta_id, $object_id, $meta_key, $meta_value ) {
		global $wpdb;

		if ( 1 === intval( $meta_value ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Update post menu order without firing actions.
			$wpdb->update(
				$wpdb->posts,
				[ 'menu_order' => -1 ],
				[ 'ID' => $object_id ]
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Update post menu order without firing actions.
			$wpdb->update(
				$wpdb->posts,
				[ 'menu_order' => 0 ],
				[
					'ID'         => $object_id,
					'menu_order' => -1,
				]
			);
		}

		clean_post_cache( $object_id );
	}

	/**
	 * Legacy.
	 *
	 * @param int    $meta_id
	 * @param int    $object_id
	 * @param string $meta_key
	 * @param mixed  $meta_value
	 * @deprecated 1.19.1
	 */
	public function maybe_generate_geolocation_data( $meta_id, $object_id, $meta_key, $meta_value ) {
		_deprecated_function( __METHOD__, '1.19.1', 'WP_Job_Manager_Post_Types::maybe_update_geolocation_data' );
		$this->maybe_update_geolocation_data( $meta_id, $object_id, $meta_key, $meta_value );
	}

	/**
	 * Maybe sets default meta data for job listings.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function maybe_add_default_meta_data( $post_id, $post ) {
		if ( empty( $post ) || self::PT_LISTING === $post->post_type ) {
			add_post_meta( $post_id, '_filled', 0, true );
			add_post_meta( $post_id, '_featured', 0, true );
		}
	}

	/**
	 * Track job submission from the backend.
	 *
	 * @param string  $new_status  New post status.
	 * @param string  $old_status  Old status.
	 * @param WP_Post $post        Post object.
	 */
	public function track_job_submission( $new_status, $old_status, $post ) {
		if ( empty( $post ) || self::PT_LISTING !== get_post_type( $post ) ) {
			return;
		}

		if ( $new_status === $old_status || 'publish' !== $new_status ) {
			return;
		}

		// For the purpose of this event, we only care about admin requests and REST API requests.
		if ( ! is_admin() && ! WP_Job_Manager_Usage_Tracking::is_rest_request() ) {
			return;
		}

		$source = WP_Job_Manager_Usage_Tracking::is_rest_request() ? 'rest_api' : 'admin';

		if ( 'pending' === $old_status ) {
			// Track approving a new job listing.
			WP_Job_Manager_Usage_Tracking::track_job_approval(
				$post->ID,
				[
					'source' => $source,
				]
			);

			return;
		}

		WP_Job_Manager_Usage_Tracking::track_job_submission(
			$post->ID,
			[
				'source'     => $source,
				'old_status' => $old_status,
			]
		);
	}

	/**
	 * Hide filled job listings in WP core sitemaps when the `Hide filled positions` setting
	 * is enabled.
	 *
	 * @access private
	 * @since 1.34.3
	 *
	 * @param array  $query_args Array of WP_Query arguments.
	 * @param string $post_type  Post type name.
	 *
	 * @return array
	 */
	public function sitemaps_maybe_hide_filled( $query_args, $post_type ) {
		if (
			self::PT_LISTING !== $post_type
			|| 1 !== absint( get_option( 'job_manager_hide_filled_positions' ) )
		) {
			return $query_args;
		}

		if ( ! isset( $query_args['meta_query'] ) ) {
			$query_args['meta_query'] = []; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Empty.
		}

		$query_args['meta_query'][] = [
			'key'   => '_filled',
			'value' => '0',
		];

		return $query_args;
	}

	/**
	 * Excludes job listings from the core sitemap when the View Job Capability restricts
	 * who may view listings.
	 *
	 * The sitemap is generated for anonymous crawlers, which can never satisfy a configured
	 * view capability, so an enumerated listing there discloses the existence — and, once
	 * followed, the metadata — of listings the operator made non-public. Drop the whole post
	 * type from the sitemap index in that case, the way {@see self::viewer_denied_by_view_cap()}
	 * gates the search and REST-search surfaces. A browse-capability restriction is treated
	 * the same way: a sitemap is a listing index, and the browse capability is exactly the
	 * option that makes listing indexes non-public.
	 *
	 * @access private
	 * @since 2.4.7
	 *
	 * @param array $post_types Post type objects keyed by name.
	 *
	 * @return array
	 */
	public function sitemaps_maybe_hide_restricted_post_type( $post_types ) {
		if ( isset( $post_types[ self::PT_LISTING ] )
			&& ( self::viewer_denied_by_view_cap() || ! job_manager_user_can_browse_job_listings() ) ) {
			unset( $post_types[ self::PT_LISTING ] );
		}

		return $post_types;
	}

	/**
	 * Add noindex for expired and filled job listings.
	 */
	public function noindex_expired_filled_job_listings() {
		if ( ! is_single() ) {
			return;
		}

		$post = get_post();
		if ( ! $post || self::PT_LISTING !== $post->post_type ) {
			return;
		}

		if ( wpjm_allow_indexing_job_listing() ) {
			return;
		}

		add_filter( 'wp_robots', 'wp_robots_no_robots' );
	}

	/**
	 * Add structured data to the footer of job listing pages.
	 */
	public function output_structured_data() {
		if ( ! is_single() ) {
			return;
		}

		if ( ! wpjm_output_job_listing_structured_data() ) {
			return;
		}

		$structured_data = wpjm_get_job_listing_structured_data();
		if ( ! empty( $structured_data ) ) {
			echo '<!-- WP Job Manager Structured Data -->' . "\r\n";
			// Script-element content is raw text: HTML entities are never decoded there, so
			// the payload must use JSON escapes (< etc.), not HTML entities. The HEX
			// flags escape <, >, &, ' and " so the JSON cannot close the script element.
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The JSON_HEX_* flags escape the payload for the script element.
			echo '<script type="application/ld+json">' . wp_json_encode( $structured_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>';
		}
	}

	/**
	 * Sanitize and verify employment type.
	 *
	 * @param string $employment_type
	 * @return string
	 */
	public function sanitize_employment_type( $employment_type ) {
		$employment_types = wpjm_job_listing_employment_type_options();
		if ( ! isset( $employment_types[ $employment_type ] ) ) {
			return null;
		}
		return $employment_type;
	}

	/**
	 * Registers job listing meta fields.
	 */
	public function register_meta_fields() {
		$fields = self::get_job_listing_fields();

		foreach ( $fields as $meta_key => $field ) {
			register_meta(
				'post',
				$meta_key,
				[
					'type'              => $field['data_type'],
					'show_in_rest'      => $field['show_in_rest'],
					'description'       => $field['label'],
					'sanitize_callback' => $field['sanitize_callback'],
					'auth_callback'     => $field['auth_edit_callback'],
					'single'            => true,
					'object_subtype'    => self::PT_LISTING,
				]
			);
		}
	}

	/**
	 * Returns configuration for custom fields on Job Listing posts.
	 *
	 * @return array See `job_manager_job_listing_data_fields` filter for more documentation.
	 */
	public static function get_job_listing_fields() {
		$default_field = [
			'label'              => null,
			'placeholder'        => null,
			'description'        => null,
			'priority'           => 10,
			'value'              => null,
			'default'            => null,
			'classes'            => [],
			'type'               => 'text',
			'data_type'          => 'string',
			'show_in_admin'      => true,
			'show_in_rest'       => false,
			'auth_edit_callback' => [ __CLASS__, 'auth_check_can_edit_job_listings' ],
			'auth_view_callback' => [ __CLASS__, 'auth_check_can_view_job_listing' ],
			'sanitize_callback'  => [ __CLASS__, 'sanitize_meta_field_based_on_input_type' ],
		];

		$allowed_application_method     = get_option( 'job_manager_allowed_application_method', '' );
		$application_method_label       = __( 'Application email/URL', 'wp-job-manager' );
		$application_method_placeholder = __( 'Enter an email address or website URL', 'wp-job-manager' );

		if ( 'email' === $allowed_application_method ) {
			$application_method_label       = __( 'Application email', 'wp-job-manager' );
			$application_method_placeholder = __( 'you@example.com', 'wp-job-manager' );
		} elseif ( 'url' === $allowed_application_method ) {
			$application_method_label       = __( 'Application URL', 'wp-job-manager' );
			$application_method_placeholder = __( 'https://', 'wp-job-manager' );
		}

		$job_expires_description = __( 'Job listing expires at the end of the day.', 'wp-job-manager' );
		if ( ! self::instance()->jobs_expires_end_of_day() ) {
			$job_expires_description = __( 'Job listing expires at the start of the day.', 'wp-job-manager' );
		}

		$fields = [
			'_job_location'        => [
				'label'         => __( 'Location', 'wp-job-manager' ),
				'placeholder'   => __( 'e.g. "London"', 'wp-job-manager' ),
				'description'   => __( 'Leave this blank if the location is not important.', 'wp-job-manager' ),
				'priority'      => 1,
				'data_type'     => 'string',
				'show_in_admin' => true,
				'show_in_rest'  => true,
			],
			'_application'         => [
				'label'             => $application_method_label,
				'placeholder'       => $application_method_placeholder,
				'description'       => __( 'This field is required for the "application" area to appear beneath the listing.', 'wp-job-manager' ),
				'priority'          => 2,
				'data_type'         => 'string',
				'show_in_admin'     => true,
				'show_in_rest'      => true,
				'sanitize_callback' => [ __CLASS__, 'sanitize_meta_field_application' ],
			],
			'_company_name'        => [
				'label'         => __( 'Company Name', 'wp-job-manager' ),
				'placeholder'   => '',
				'priority'      => 3,
				'data_type'     => 'string',
				'show_in_admin' => true,
				'show_in_rest'  => true,
			],
			'_company_website'     => [
				'label'             => __( 'Company Website', 'wp-job-manager' ),
				'placeholder'       => '',
				'priority'          => 4,
				'data_type'         => 'string',
				'show_in_admin'     => true,
				'show_in_rest'      => true,
				'sanitize_callback' => [ __CLASS__, 'sanitize_meta_field_url' ],
			],
			'_company_tagline'     => [
				'label'         => __( 'Company Tagline', 'wp-job-manager' ),
				'placeholder'   => __( 'Brief description about the company', 'wp-job-manager' ),
				'priority'      => 5,
				'data_type'     => 'string',
				'show_in_admin' => true,
				'show_in_rest'  => true,
			],
			'_company_twitter'     => [
				'label'         => __( 'Company X / Twitter', 'wp-job-manager' ),
				'placeholder'   => '@yourcompany',
				'priority'      => 6,
				'data_type'     => 'string',
				'show_in_admin' => true,
				'show_in_rest'  => true,
			],
			'_company_video'       => [
				'label'             => __( 'Company Video', 'wp-job-manager' ),
				'placeholder'       => __( 'URL to the company video', 'wp-job-manager' ),
				'type'              => 'file',
				'priority'          => 8,
				'data_type'         => 'string',
				'show_in_admin'     => true,
				'show_in_rest'      => true,
				'sanitize_callback' => [ __CLASS__, 'sanitize_meta_field_media_url' ],
			],
			'_filled'              => [
				'label'         => __( 'Position Filled', 'wp-job-manager' ),
				'type'          => 'checkbox',
				'priority'      => 9,
				'data_type'     => 'integer',
				'show_in_admin' => true,
				'show_in_rest'  => true,
				'description'   => __( 'Filled listings will no longer accept applications.', 'wp-job-manager' ),
			],
			'_featured'            => [
				'label'              => __( 'Featured Listing', 'wp-job-manager' ),
				'type'               => 'checkbox',
				'description'        => __( 'Featured listings will be sticky during searches, and can be styled differently.', 'wp-job-manager' ),
				'priority'           => 10,
				'data_type'          => 'integer',
				'show_in_admin'      => true,
				'show_in_rest'       => true,
				'auth_edit_callback' => [ __CLASS__, 'auth_check_can_manage_job_listings' ],
			],
			'_job_expires'         => [
				'label'              => __( 'Listing Expiry Date', 'wp-job-manager' ),
				'description'        => $job_expires_description,
				'priority'           => 11,
				'show_in_admin'      => true,
				'show_in_rest'       => true,
				'data_type'          => 'string',
				'classes'            => [ 'job-manager-datepicker' ],
				'auth_edit_callback' => [ __CLASS__, 'auth_check_can_manage_job_listings' ],
				'auth_view_callback' => [ __CLASS__, 'auth_check_can_edit_job_listings' ],
				'sanitize_callback'  => [ __CLASS__, 'sanitize_meta_field_date' ],
			],
			'_remote_position'     => [
				'label'         => __( 'Remote Position', 'wp-job-manager' ),
				'description'   => __( 'Select if this is a remote position.', 'wp-job-manager' ),
				'type'          => 'checkbox',
				'priority'      => 12,
				'data_type'     => 'integer',
				'show_in_admin' => (bool) get_option( 'job_manager_enable_remote_position' ),
				'show_in_rest'  => true,
			],
			'_job_salary'          => [
				'label'         => __( 'Salary', 'wp-job-manager' ),
				'type'          => 'text',
				'placeholder'   => __( 'e.g. 20000', 'wp-job-manager' ),
				'priority'      => 13,
				'description'   => __( 'Add a salary field, this field is optional.', 'wp-job-manager' ),
				'data_type'     => 'string',
				'show_in_admin' => (bool) get_option( 'job_manager_enable_salary' ),
				'show_in_rest'  => true,
			],
			'_job_salary_currency' => [
				'label'         => __( 'Salary Currency', 'wp-job-manager' ),
				'type'          => 'text',
				'data_type'     => 'string',
				'placeholder'   => __( 'e.g. USD', 'wp-job-manager' ),
				'priority'      => 14,
				'description'   => __( 'Add a salary currency, this field is optional. Leave it empty to use the default salary currency.', 'wp-job-manager' ),
				'default'       => '',
				'show_in_admin' => get_option( 'job_manager_enable_salary' ) && get_option( 'job_manager_enable_salary_currency' ),
				'show_in_rest'  => true,
			],
			'_job_salary_unit'     => [
				'label'         => __( 'Salary Unit', 'wp-job-manager' ),
				'type'          => 'select',
				'data_type'     => 'string',
				'options'       => job_manager_get_salary_unit_options(),
				'priority'      => 15,
				'description'   => __( 'Add a salary period unit, this field is optional. Leave it empty to use the default salary unit, if one is defined.', 'wp-job-manager' ),
				'default'       => '',
				'show_in_admin' => get_option( 'job_manager_enable_salary' ) && get_option( 'job_manager_enable_salary_unit' ),
				'show_in_rest'  => true,
			],
		];

		/**
		 * Filters job listing data fields.
		 *
		 * For the REST API, do not pass fields you don't want to be visible to the current visitor when `show_in_rest`
		 * is `true`. To add values and other data when generating the WP admin form, use filter
		 * `job_manager_job_listing_wp_admin_fields` which should have `$post_id` in context.
		 *
		 * @since 1.0.0
		 * @since 1.27.0 $post_id was added.
		 * @since 1.33.0 Used both in WP admin and REST API. Removed `$post_id` attribute. Added fields for REST API.
		 *
		 * @param array    $fields  {
		 *     Job listing meta fields for REST API and WP admin. Associative array with meta key as the index.
		 *     All fields except for `$label` are optional and have working defaults.
		 *
		 *     @type array $meta_key {
		 *         @type string        $label              Label to show for field. Used in: WP Admin; REST API.
		 *         @type string        $placeholder        Placeholder to show in empty form fields. Used in: WP Admin.
		 *         @type string        $description        Longer description to shown below form field.
		 *                                                 Used in: WP Admin.
		 *         @type array         $classes            Classes to apply to form input field. Used in: WP Admin.
		 *         @type int           $priority           Field placement priority for WP admin. Lower is first.
		 *                                                 Used in: WP Admin (Default: 10).
		 *         @type string        $value              Override standard retrieval of meta value in form field.
		 *                                                 Used in: WP Admin.
		 *         @type string        $default            Default value on form field if no other value is set for
		 *                                                 field. Used in: WP Admin (Since 1.33.0).
		 *         @type string        $type               Type of form field to render. Used in: WP Admin
		 *                                                 (Default: 'text').
		 *         @type string        $data_type          Data type to cast to. Options: 'string', 'boolean',
		 *                                                 'integer', 'number'.  Used in: REST API. (Since 1.33.0;
		 *                                                 Default: 'string').
		 *         @type bool|callable $show_in_admin      Whether field should be displayed in WP admin. Can be
		 *                                                 callable that returns boolean. Used in: WP Admin
		 *                                                 (Since 1.33.0; Default: true).
		 *         @type bool|array    $show_in_rest       Whether data associated with this meta key can put in REST
		 *                                                 API response for job listings. Can be used to pass REST API
		 *                                                 arguments in `show_in_rest` parameter. Used in: REST API
		 *                                                 (Since 1.33.0; Default: false).
		 *         @type callable      $auth_edit_callback {
		 *             Decides if specific user can edit the meta key. Used in: WP Admin; REST API.
		 *             Defaults to callable that limits to those who can edit specific the job listing (also limited
		 *             by relevant endpoints).
		 *
		 *             @see WP core filter `auth_{$object_type}_meta_{$meta_key}_for_{$object_subtype}`.
		 *             @since 1.33.0
		 *
		 *             @param bool   $allowed   Whether the user can add the object meta. Default false.
		 *             @param string $meta_key  The meta key.
		 *             @param int    $object_id Post ID for Job Listing.
		 *             @param int    $user_id   User ID.
		 *
		 *             @return bool
		 *         }
		 *         @type callable      $auth_view_callback {
		 *             Decides if specific user can view value of the meta key. Used in: REST API.
		 *             Defaults to visible to all (if shown in REST API, which by default is false).
		 *
		 *             @see WPJM method `WP_Job_Manager_REST_API::prepare_job_listing()`.
		 *             @since 1.33.0
		 *
		 *             @param bool   $allowed   Whether the user can add the object meta. Default false.
		 *             @param string $meta_key  The meta key.
		 *             @param int    $object_id Post ID for Job Listing.
		 *             @param int    $user_id   User ID.
		 *
		 *             @return bool
		 *         }
		 *         @type callable      $sanitize_callback  {
		 *             Sanitizes the meta value before saving to database. Used in: WP Admin; REST API; Frontend.
		 *             Defaults to callable that sanitizes based on the field type.
		 *
		 *             @see WP core filter `auth_{$object_type}_meta_{$meta_key}_for_{$object_subtype}`
		 *             @since 1.33.0
		 *
		 *             @param mixed  $meta_value Value of meta field that needs sanitization.
		 *             @param string $meta_key   Meta key that is being sanitized.
		 *
		 *             @return mixed
		 *         }
		 *     }
		 * }
		 */
		$fields = apply_filters( 'job_manager_job_listing_data_fields', $fields );

		// Ensure default fields are set.
		foreach ( $fields as $key => $field ) {
			$fields[ $key ] = array_merge( $default_field, $field );
		}

		return $fields;
	}

	/**
	 * Sanitize meta fields based on input type.
	 *
	 * @param mixed  $meta_value Value of meta field that needs sanitization.
	 * @param string $meta_key   Meta key that is being sanitized.
	 * @return mixed
	 */
	public static function sanitize_meta_field_based_on_input_type( $meta_value, $meta_key ) {
		$fields = self::get_job_listing_fields();

		if ( is_string( $meta_value ) ) {
			$meta_value = trim( $meta_value );
		}

		$type = 'text';
		if ( isset( $fields[ $meta_key ] ) ) {
			$type = $fields[ $meta_key ]['type'];
		}

		if ( 'textarea' === $type || 'wp_editor' === $type ) {
			return wp_kses_post( wp_unslash( $meta_value ) );
		}

		if ( 'checkbox' === $type ) {
			if ( $meta_value && '0' !== $meta_value ) {
				return 1;
			}

			return 0;
		}

		if ( is_array( $meta_value ) ) {
			return array_filter( array_map( 'sanitize_text_field', $meta_value ) );
		}

		return sanitize_text_field( $meta_value );
	}

	/**
	 * Sanitize `_application` meta field.
	 *
	 * @param string $meta_value Value of meta field that needs sanitization.
	 * @return string
	 */
	public static function sanitize_meta_field_application( $meta_value ) {
		if ( is_email( $meta_value ) ) {
			return sanitize_email( $meta_value );
		}

		return self::sanitize_meta_field_url( $meta_value );
	}

	/**
	 * Sanitize URL meta fields.
	 *
	 * @param string $meta_value Value of meta field that needs sanitization.
	 * @return string
	 */
	public static function sanitize_meta_field_url( $meta_value ) {
		$meta_value = trim( $meta_value );
		if ( '' === $meta_value ) {
			return $meta_value;
		}

		return esc_url_raw( $meta_value );
	}

	/**
	 * Sanitize date meta fields.
	 *
	 * @param string $meta_value Value of meta field that needs sanitization.
	 * @return string
	 */
	public static function sanitize_meta_field_date( $meta_value ) {
		$meta_value = trim( $meta_value );

		// Matches yyyy-mm-dd.
		if ( ! preg_match( '/[\d]{4}\-[\d]{2}\-[\d]{2}/', $meta_value ) ) {
			return '';
		}

		// Checks for valid date.
		$test_date = DateTimeImmutable::createFromFormat( 'Y-m-d', $meta_value, wp_timezone() );
		if ( ! $test_date || $test_date->format( 'Y-m-d' ) !== $meta_value ) {
			return '';
		}

		return $meta_value;
	}

	/**
	 * Checks if user can manage job listings.
	 *
	 * @param bool   $allowed   Whether the user can edit the job listing meta.
	 * @param string $meta_key  The meta key.
	 * @param int    $post_id   Job listing's post ID.
	 * @param int    $user_id   User ID.
	 *
	 * @return bool Whether the user can edit the job listing meta.
	 */
	public static function auth_check_can_manage_job_listings( $allowed, $meta_key, $post_id, $user_id ) {
		$user = get_user_by( 'ID', $user_id );

		if ( ! $user ) {
			return false;
		}

		return $user->has_cap( self::CAP_MANAGE_LISTINGS );
	}

	/**
	 * Checks if user can edit job listings.
	 *
	 * @param bool   $allowed   Whether the user can edit the job listing meta.
	 * @param string $meta_key  The meta key.
	 * @param int    $post_id   Job listing's post ID.
	 * @param int    $user_id   User ID.
	 *
	 * @return bool Whether the user can edit the job listing meta.
	 */
	public static function auth_check_can_edit_job_listings( $allowed, $meta_key, $post_id, $user_id ) {
		$user = get_user_by( 'ID', $user_id );

		if ( ! $user ) {
			return false;
		}

		if ( empty( $post_id ) ) {
			return current_user_can( self::CAP_EDIT_LISTINGS );
		}

		return job_manager_user_can_edit_job( $post_id );
	}

	/**
	 * Checks if a user can view a job listing's meta in REST responses.
	 *
	 * Hides meta when the listing is password-protected (and the viewer hasn't unlocked it) or when
	 * the site's view-capability gate denies the viewer. Used as the default `auth_view_callback`
	 * for job listing meta fields, consumed by `WP_Job_Manager_REST_API::prepare_job_listing()`.
	 *
	 * @param bool   $allowed   Ignored — `prepare_job_listing()` always passes false.
	 * @param string $meta_key  The meta key.
	 * @param int    $post_id   Job listing's post ID.
	 * @param int    $user_id   User ID.
	 *
	 * @return bool True if the meta value can be exposed to the viewer.
	 */
	public static function auth_check_can_view_job_listing( $allowed, $meta_key, $post_id, $user_id ) {
		if ( empty( $post_id ) ) {
			return true;
		}

		$is_password_blocked = post_password_required( $post_id );
		$is_viewcap_blocked  = ! job_manager_user_can_view_job_listing( $post_id );

		// Mirror the bypass in WP_Job_Manager_REST_API::prepare_job_listing(): a user with
		// edit_post on a *password-only* protected listing legitimately needs meta access
		// to drive Gutenberg — without this, saving the post in the editor overwrites
		// `_company_name`, `_job_location`, `_application`, etc. with empty values.
		// View-capability denials do NOT get this bypass — they remain the harder gate.
		if ( $is_password_blocked && ! $is_viewcap_blocked && user_can( $user_id, 'edit_post', $post_id ) ) {
			return true;
		}

		return ! ( $is_password_blocked || $is_viewcap_blocked );
	}

	/**
	 * Checks if user can edit other's job listings.
	 *
	 * @param bool   $allowed   Whether the user can edit the job listing meta.
	 * @param string $meta_key  The meta key.
	 * @param int    $post_id   Job listing's post ID.
	 * @param int    $user_id   User ID.
	 *
	 * @return bool Whether the user can edit the job listing meta.
	 */
	public static function auth_check_can_edit_others_job_listings( $allowed, $meta_key, $post_id, $user_id ) {
		$user = get_user_by( 'ID', $user_id );

		if ( ! $user ) {
			return false;
		}

		return $user->has_cap( self::CAP_EDIT_OTHERS_LISTINGS );
	}

	/**
	 * Add post type for Job Manager to list of post types deleted with user.
	 *
	 * @since 1.33.0
	 *
	 * @param array $types
	 * @return array
	 */
	public function delete_user_add_job_listings_post_type( $types ) {
		$types[] = self::PT_LISTING;

		return $types;
	}
}
