<?php
/**
 * Plugin Name: WordPress Media Cleanup Redirect
 * Description: Finds media by title pattern, detaches it, adds a 301 redirect (Redirection plugin) to a new URL and deletes it. Includes a dry-run mode, a WP-CLI command and an admin page.
 * Version:     1.0.0
 * Requires PHP: 7.4
 * License:     MIT
 * License URI: https://opensource.org/license/mit
 * Text Domain: wordpress-media-cleanup-redirect
 */

defined( 'ABSPATH' ) || exit;

define( 'MCR_VERSION', '1.0.0' );
define( 'MCR_DIR', plugin_dir_path( __FILE__ ) );

require_once MCR_DIR . 'includes/class-mcr-core.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once MCR_DIR . 'includes/class-mcr-cli.php';
	WP_CLI::add_command( 'mcr', 'MCR_CLI' );
}

if ( is_admin() ) {
	require_once MCR_DIR . 'includes/class-mcr-admin.php';
	MCR_Admin::init();
}
