<?php
/**
 * Adds additional compatibility with Jetpack.
 *
 * @package wp-job-manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Skip filled job listings.
 *
 * @param bool    $skip_post
 * @param WP_Post $post
 * @return bool
 */
function wpjm_jetpack_skip_filled_job_listings( $skip_post, $post ) {
	if ( \WP_Job_Manager_Post_Types::PT_LISTING !== $post->post_type ) {
		return $skip_post;
	}

	if ( is_position_filled( $post ) ) {
		return true;
	}

	// Keep listings restricted by the View Job Capability out of the Jetpack sitemap: it is
	// crawled anonymously, and an anonymous requester cannot satisfy a configured capability.
	if ( ! job_manager_user_can_view_job_listing( $post->ID ) ) {
		return true;
	}

	// A browse-capability restriction makes listing indexes non-public, and a sitemap is
	// such an index.
	if ( ! job_manager_user_can_browse_job_listings() ) {
		return true;
	}

	return $skip_post;
}
add_action( 'jetpack_sitemap_skip_post', 'wpjm_jetpack_skip_filled_job_listings', 10, 2 );

/**
 * Add `job_listing` post type to sitemap.
 *
 * @param array $post_types
 * @return array
 */
function wpjm_jetpack_add_post_type( $post_types ) {
	$post_types[] = \WP_Job_Manager_Post_Types::PT_LISTING;
	return $post_types;
}
add_filter( 'jetpack_sitemap_post_types', 'wpjm_jetpack_add_post_type' );
