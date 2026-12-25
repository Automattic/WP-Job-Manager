<?php
/**
 * Load 3rd party compatibility tweaks.
 *
 * @package wp-job-manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

// Require files for each 3rd-party plugin.
require_once JOB_MANAGER_PLUGIN_DIR . '/includes/3rd-party/jetpack.php';
require_once JOB_MANAGER_PLUGIN_DIR . '/includes/3rd-party/wpml.php';
require_once JOB_MANAGER_PLUGIN_DIR . '/includes/3rd-party/polylang.php';
require_once JOB_MANAGER_PLUGIN_DIR . '/includes/3rd-party/yoast.php';
require_once JOB_MANAGER_PLUGIN_DIR . '/includes/3rd-party/all-in-one-seo-pack.php';
require_once JOB_MANAGER_PLUGIN_DIR . '/includes/3rd-party/rp4wp.php';
require_once JOB_MANAGER_PLUGIN_DIR . '/includes/3rd-party/wp-all-import.php';
require_once JOB_MANAGER_PLUGIN_DIR . '/includes/3rd-party/wpcom.php';
