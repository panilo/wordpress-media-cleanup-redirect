<?php
/**
 * Plugin Name: Webbame Media Cleanup for Redirection
 * Description: Finds media by title pattern, detaches it, adds a 301 redirect (Redirection plugin) to a new URL and deletes it. Includes a dry-run mode, a WP-CLI command and an admin page.
 * Version:     1.0.5
 * Requires PHP: 7.4
 * License:     MIT
 * License URI: https://opensource.org/license/mit
 * Text Domain: webbame-media-cleanup-for-redirection
 */

defined( 'ABSPATH' ) || exit;

define( 'WEBBAME_MCR_VERSION', '1.0.5' );
define( 'WEBBAME_MCR_DIR', plugin_dir_path( __FILE__ ) );
define( 'WEBBAME_MCR_URL', plugin_dir_url( __FILE__ ) );

require_once WEBBAME_MCR_DIR . 'includes/class-webbame-mcr-core.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once WEBBAME_MCR_DIR . 'includes/class-webbame-mcr-cli.php';
	WP_CLI::add_command( 'webbame-mcr', 'WEBBAME_MCR_CLI' );
}

if ( is_admin() ) {
	require_once WEBBAME_MCR_DIR . 'includes/class-webbame-mcr-admin.php';
	WEBBAME_MCR_Admin::init();
}
