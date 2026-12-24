<?php

class WP_Test_WP_Job_Manager_Cache_Helper extends WPJM_BaseTest {
	const GROUP_CACHE_KEY_JOB_LISTINGS     = 'get_job_listings';
	const GROUP_CACHE_KEY_PREFIX_JOB_TERMS = 'jm_get_';


	/**
	 * @since 1.27.0
	 * @covers WP_Job_Manager_Cache_Helper::flush_get_job_listings_cache
	 */
	public function test_flush_get_job_listings_cache_explicit_trigger() {
		$post = $this->factory->job_listing->create();

		$initial_version = WP_Job_Manager_Cache_Helper::get_transient_version( self::GROUP_CACHE_KEY_JOB_LISTINGS );
		$this->assertGreaterThanOrEqual( time() - 1, $initial_version );
		$this->assertLessThanOrEqual( time(), $initial_version );

		$initial_version = $this->make_version_older( self::GROUP_CACHE_KEY_JOB_LISTINGS );
		$middle_version  = WP_Job_Manager_Cache_Helper::get_transient_version( self::GROUP_CACHE_KEY_JOB_LISTINGS );
		$this->assertEquals( $initial_version, $middle_version );

		// Manually trigger it.
		WP_Job_Manager_Cache_Helper::flush_get_job_listings_cache( $post );

		$after_version = WP_Job_Manager_Cache_Helper::get_transient_version( self::GROUP_CACHE_KEY_JOB_LISTINGS );
		$this->assertLessThan( $after_version, $initial_version );
	}

	/**
	 * @since 1.27.0
	 * @covers WP_Job_Manager_Cache_Helper::flush_get_job_listings_cache
	 */
	public function test_flush_get_job_listings_cache_action_trigger() {
		/**
		 * @var WP_Post $post
		 */
		$post = get_post( $this->factory->job_listing->create() );

		$initial_version = WP_Job_Manager_Cache_Helper::get_transient_version( self::GROUP_CACHE_KEY_JOB_LISTINGS );
		$this->assertGreaterThanOrEqual( time() - 1, $initial_version );
		$this->assertLessThanOrEqual( time(), $initial_version );

		$initial_version = $this->make_version_older( self::GROUP_CACHE_KEY_JOB_LISTINGS );
		$middle_version  = WP_Job_Manager_Cache_Helper::get_transient_version( self::GROUP_CACHE_KEY_JOB_LISTINGS );
		$this->assertEquals( $initial_version, $middle_version );

		// This should trigger `WP_Job_Manager_Cache_Helper::flush_get_job_listings_cache()`.
		$post->post_title = 'Cool Dinosaur';
		wp_update_post( $post );

		$after_version = WP_Job_Manager_Cache_Helper::get_transient_version( self::GROUP_CACHE_KEY_JOB_LISTINGS );
		$this->assertLessThan( $after_version, $initial_version );
	}

	/**
	 * @since 1.27.0
	 * @covers WP_Job_Manager_Cache_Helper::flush_get_job_listings_cache
	 */
	public function test_flush_get_job_listings_cache_action_bad_trigger() {
		/**
		 * @var WP_Post $post
		 */
		$post = get_post( $this->factory->post->create() );

		$initial_version = WP_Job_Manager_Cache_Helper::get_transient_version( self::GROUP_CACHE_KEY_JOB_LISTINGS );
		$this->assertGreaterThanOrEqual( time() - 1, $initial_version );
		$this->assertLessThanOrEqual( time(), $initial_version );

		$initial_version = $this->make_version_older( self::GROUP_CACHE_KEY_JOB_LISTINGS );
		$middle_version  = WP_Job_Manager_Cache_Helper::get_transient_version( self::GROUP_CACHE_KEY_JOB_LISTINGS );
		$this->assertEquals( $initial_version, $middle_version );

		// This should NOT trigger `WP_Job_Manager_Cache_Helper::flush_get_job_listings_cache()`.
		$post->post_title = 'Cool Dinosaur';
		wp_update_post( $post );

		$after_version = WP_Job_Manager_Cache_Helper::get_transient_version( self::GROUP_CACHE_KEY_JOB_LISTINGS );
		$this->assertEquals( $after_version, $initial_version );
	}

	/**
	 * @since 1.27.0
	 * @covers WP_Job_Manager_Cache_Helper::job_manager_my_job_do_action
	 */
	public function test_job_manager_my_job_do_action() {
		$initial_version = WP_Job_Manager_Cache_Helper::get_transient_version( self::GROUP_CACHE_KEY_JOB_LISTINGS );
		$this->assertGreaterThanOrEqual( time() - 1, $initial_version );
		$this->assertLessThanOrEqual( time(), $initial_version );

		$initial_version = $this->make_version_older( self::GROUP_CACHE_KEY_JOB_LISTINGS );
		$middle_version  = WP_Job_Manager_Cache_Helper::get_transient_version( self::GROUP_CACHE_KEY_JOB_LISTINGS );
		$this->assertEquals( $initial_version, $middle_version );

		// Manually trigger with bad action.
		WP_Job_Manager_Cache_Helper::job_manager_my_job_do_action( 'bad_action' );
		$after_version = WP_Job_Manager_Cache_Helper::get_transient_version( self::GROUP_CACHE_KEY_JOB_LISTINGS );
		$this->assertEquals( $after_version, $initial_version );

		// Manually trigger with good action 'mark_filled'.
		WP_Job_Manager_Cache_Helper::job_manager_my_job_do_action( 'mark_filled' );
		$after_version_mark_filled = WP_Job_Manager_Cache_Helper::get_transient_version( self::GROUP_CACHE_KEY_JOB_LISTINGS );
		$this->assertLessThan( $after_version_mark_filled, $initial_version );

		$after_version_mark_filled = $this->make_version_older( self::GROUP_CACHE_KEY_JOB_LISTINGS );

		// Manually trigger with good action 'mark_not_filled'.
		WP_Job_Manager_Cache_Helper::job_manager_my_job_do_action( 'mark_not_filled' );
		$after_version_mark_not_filled = WP_Job_Manager_Cache_Helper::get_transient_version( self::GROUP_CACHE_KEY_JOB_LISTINGS );
		$this->assertLessThan( $after_version_mark_not_filled, $after_version_mark_filled );
	}

	/**
	 * @since 1.27.0
	 * @covers WP_Job_Manager_Cache_Helper::set_term
	 */
	public function test_set_term() {
		/**
		 * @var WP_Post $post
		 */
		$post = get_post( $this->factory->post->create() );

		/**
		 * @var WP_Term $term
		 */
		$term = get_term( $this->factory->term->create() );

		$taxonomy_slug     = 'post_tag';
		$cache_key         = self::GROUP_CACHE_KEY_PREFIX_JOB_TERMS . sanitize_text_field( $taxonomy_slug );
		$taxonomy_term_ids = [ $term->ID ];

		$initial_version = WP_Job_Manager_Cache_Helper::get_transient_version( $cache_key );
		$this->assertGreaterThanOrEqual( time() - 1, $initial_version );
		$this->assertLessThanOrEqual( time(), $initial_version );

		$initial_version = $this->make_version_older( $cache_key );
		$middle_version  = WP_Job_Manager_Cache_Helper::get_transient_version( $cache_key );
		$this->assertEquals( $initial_version, $middle_version );

		// wp_set_object_terms( $post->ID, $term->ID, $taxonomy_slug );.
		WP_Job_Manager_Cache_Helper::set_term( $post->ID, 'a_test_term', [ $term ], $taxonomy_slug );

		$after_version = WP_Job_Manager_Cache_Helper::get_transient_version( $cache_key );
		$this->assertLessThan( $after_version, $initial_version );
	}

	/**
	 * @since 1.27.0
	 * @covers WP_Job_Manager_Cache_Helper::edited_term
	 */
	public function test_edited_term() {
		/**
		 * @var WP_Post $post
		 */
		$post = get_post( $this->factory->post->create() );

		/**
		 * @var WP_Term $term
		 */
		$term = get_term( $this->factory->term->create() );

		$taxonomy_slug     = 'post_tag';
		$cache_key         = self::GROUP_CACHE_KEY_PREFIX_JOB_TERMS . sanitize_text_field( $taxonomy_slug );
		$taxonomy_term_ids = [ $term->ID ];

		$initial_version = WP_Job_Manager_Cache_Helper::get_transient_version( $cache_key );
		$this->assertGreaterThanOrEqual( time() - 1, $initial_version );
		$this->assertLessThanOrEqual( time(), $initial_version );

		$initial_version = $this->make_version_older( $cache_key );
		$middle_version  = WP_Job_Manager_Cache_Helper::get_transient_version( $cache_key );
		$this->assertEquals( $initial_version, $middle_version );

		WP_Job_Manager_Cache_Helper::edited_term( $post->ID, [ $term ], $taxonomy_slug );

		$after_version = WP_Job_Manager_Cache_Helper::get_transient_version( $cache_key );
		$this->assertLessThan( $after_version, $initial_version );
	}

	/**
	 * @since 1.27.0
	 * @covers WP_Job_Manager_Cache_Helper::get_transient_version
	 */
	public function test_get_transient_version() {
		$test_group      = 'test_group';
		$initial_version = WP_Job_Manager_Cache_Helper::get_transient_version( $test_group );
		$this->assertGreaterThanOrEqual( time() - 1, $initial_version );
		$this->assertLessThanOrEqual( time(), $initial_version );

		$initial_version = $this->make_version_older( $test_group );
		$middle_version  = WP_Job_Manager_Cache_Helper::get_transient_version( $test_group );
		$this->assertEquals( $initial_version, $middle_version );

		$refresh_version = WP_Job_Manager_Cache_Helper::get_transient_version( $test_group, true );
		$this->assertLessThan( $refresh_version, $initial_version );
	}

	/**
	 * @since 1.27.0
	 * @covers WP_Job_Manager_Cache_Helper::get_listings_count
	 */
	public function test_get_listings_count_default_args() {
		global $wpdb;
		$posts_pending   = $this->factory->job_listing->create_many( 3, [ 'post_status' => 'pending' ] );
		$posts_published = $this->factory->job_listing->create_many( 5, [ 'post_status' => 'publish' ] );
		$posts_shifted   = [];

		$initial_count = WP_Job_Manager_Cache_Helper::get_listings_count();
		$this->assertEquals( count( $posts_pending ), $initial_count );

		// Create posts with normal actions fired.
		$posts_pending_round_two = $this->factory->job_listing->create_many( 2, [ 'post_status' => 'pending' ] );

		$middle_count = WP_Job_Manager_Cache_Helper::get_listings_count();
		$this->assertEquals( count( $posts_pending ) + count( $posts_pending_round_two ), $middle_count );

		// Covertly change post from published to pending.
		$published_post_id = $posts_shifted[] = array_pop( $posts_published );
		$wpdb->update( $wpdb->posts, [ 'post_status' => 'pending' ], [ 'ID' => $published_post_id ] );

		$second_middle_count = WP_Job_Manager_Cache_Helper::get_listings_count();
		$this->assertEquals( $middle_count, $second_middle_count );

		// Call the function that should have fired earlier.
		WP_Job_Manager_Cache_Helper::maybe_clear_count_transients( 'pending', 'publish', get_post( $published_post_id ) );

		$final_count = WP_Job_Manager_Cache_Helper::get_listings_count();
		$this->assertEquals( count( $posts_pending ) + count( $posts_pending_round_two ) + count( $posts_shifted ), $final_count );
	}

	/**
	 * @since 1.27.0
	 * @covers WP_Job_Manager_Cache_Helper::get_listings_count
	 */
	public function test_get_listings_count_nonstandard_args() {
		global $wpdb;
		add_filter( 'wpjm_count_cache_supported_post_types', [ $this, 'helper_add_post_type' ] );
		add_filter( 'wpjm_count_cache_supported_statuses', [ $this, 'helper_add_pending_status' ] );
		$posts_pending   = $this->factory->post->create_many( 4, [ 'post_status' => 'pending' ] );
		$posts_published = $this->factory->post->create_many( 2, [ 'post_status' => 'publish' ] );
		$posts_shifted   = [];

		$initial_count = WP_Job_Manager_Cache_Helper::get_listings_count( 'post', 'publish' );
		$this->assertEquals( count( $posts_published ), $initial_count );

		// Create posts with normal actions fired.
		$posts_published_round_two = $this->factory->post->create_many( 2, [ 'post_status' => 'publish' ] );

		$middle_count = WP_Job_Manager_Cache_Helper::get_listings_count( 'post', 'publish' );
		$this->assertEquals( count( $posts_published ) + count( $posts_published_round_two ), $middle_count );

		// Covertly change post from published to pending.
		$published_post_id = $posts_shifted[] = array_pop( $posts_published );
		$wpdb->update( $wpdb->posts, [ 'post_status' => 'pending' ], [ 'ID' => $published_post_id ] );

		$second_middle_count = WP_Job_Manager_Cache_Helper::get_listings_count( 'post', 'publish' );
		$this->assertEquals( $middle_count, $second_middle_count );

		$final_count = WP_Job_Manager_Cache_Helper::get_listings_count( 'post', 'publish', true );
		$this->assertEquals( count( $posts_published ) + count( $posts_published_round_two ) + count( $posts_shifted ), $final_count );
	}

	/**
	 * @since 1.27.0
	 * @covers WP_Job_Manager_Cache_Helper::maybe_clear_count_transients
	 */
	public function test_maybe_clear_count_transients() {
		global $wpdb;
		$posts_pending   = $this->factory->job_listing->create_many( 3, [ 'post_status' => 'pending' ] );
		$posts_published = $this->factory->job_listing->create_many( 5, [ 'post_status' => 'publish' ] );
		$posts_expired   = $this->factory->job_listing->create_many( 5, [ 'post_status' => 'expired' ] );
		$posts_shifted   = [];

		$expired_count   = WP_Job_Manager_Cache_Helper::get_listings_count( \WP_Job_Manager_Post_Types::PT_LISTING, 'expired' );
		$published_count = WP_Job_Manager_Cache_Helper::get_listings_count( \WP_Job_Manager_Post_Types::PT_LISTING, 'publish' );
		$initial_count   = WP_Job_Manager_Cache_Helper::get_listings_count();
		$this->assertEquals( count( $posts_pending ), $initial_count );

		// Covertly change post from published to pending.
		$published_post_id = $posts_shifted[] = array_pop( $posts_published );
		$wpdb->update( $wpdb->posts, [ 'post_status' => 'pending' ], [ 'ID' => $published_post_id ] );

		$published_to_expired_post_id = array_pop( $posts_published );
		$wpdb->update( $wpdb->posts, [ 'post_status' => 'expired' ], [ 'ID' => $published_to_expired_post_id ] );

		$second_middle_count = WP_Job_Manager_Cache_Helper::get_listings_count();
		$this->assertEquals( count( $posts_pending ), $second_middle_count );

		// Unhandled status.
		WP_Job_Manager_Cache_Helper::maybe_clear_count_transients( 'expired', 'publish', get_post( $published_post_id ) );
		$middle_expired_count = WP_Job_Manager_Cache_Helper::get_listings_count( \WP_Job_Manager_Post_Types::PT_LISTING, 'expired' );
		$this->assertEquals( $expired_count, $middle_expired_count );

		add_filter( 'wpjm_count_cache_supported_statuses', [ $this, 'helper_add_expired_status' ] );

		WP_Job_Manager_Cache_Helper::maybe_clear_count_transients( 'expired', 'publish', get_post( $published_post_id ) );
		$second_middle_expired_count = WP_Job_Manager_Cache_Helper::get_listings_count( \WP_Job_Manager_Post_Types::PT_LISTING, 'expired' );
		$this->assertLessThan( $second_middle_expired_count, $middle_expired_count );

		// Legit call for method.
		WP_Job_Manager_Cache_Helper::maybe_clear_count_transients( 'pending', 'publish', get_post( $published_post_id ) );

		$final_count = WP_Job_Manager_Cache_Helper::get_listings_count();
		$this->assertEquals( count( $posts_pending ) + count( $posts_shifted ), $final_count );
	}


	public function helper_add_expired_status( $post_status ) {
		$post_status[] = 'expired';
		return $post_status;
	}

	public function helper_add_pending_status( $post_status ) {
		$post_status[] = 'publish';
		return $post_status;
	}

	public function helper_add_post_type( $post_types ) {
		$post_types[] = 'post';
		return $post_types;
	}

	/**
	 * Makes a group's version a second older. Versions are timestamps in seconds, so a new version
	 * would otherwise be the same as one from earlier in the same test.
	 *
	 * @param string $group Group of transients.
	 *
	 * @return int The older version.
	 */
	private function make_version_older( $group ) {
		$stored = get_transient( $group . '-transient-version' );
		$this->assertNotFalse( $stored, 'The version should have been saved.' );

		$version = $stored - 1;
		set_transient( $group . '-transient-version', $version );

		return $version;
	}
}
