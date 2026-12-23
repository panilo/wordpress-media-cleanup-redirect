<?php
defined( 'ABSPATH' ) || exit;

/**
 * Cleans up media matching a title pattern.
 */
class WEBBAME_MCR_CLI {

	/**
	 * Detaches media matching a title pattern, redirects it to a new URL and deletes it.
	 *
	 * Runs as a dry-run unless --execute is given. The title is the media "friendly name",
	 * not the file name. Matching is a case-insensitive substring match.
	 *
	 * ## OPTIONS
	 *
	 * <pattern>
	 * : Text to look for in the media title (min. 3 characters).
	 *
	 * --to=<url>
	 * : New absolute URL (or site-relative path) to redirect to.
	 *
	 * [--mime=<mime>]
	 * : Only media with this mime type or prefix, e.g. application/pdf or image.
	 *
	 * [--group=<id>]
	 * : Redirection group ID. Defaults to the Redirection default group.
	 *
	 * [--exclude=<ids>]
	 * : Comma-separated media IDs to leave untouched (not detached, redirected or deleted).
	 *
	 * [--skip-attachment-page]
	 * : Do not redirect the attachment page, only the file URL.
	 *
	 * [--keep-media]
	 * : Detach and redirect only; keep the media.
	 *
	 * [--execute]
	 * : Apply the changes. Without it nothing is modified.
	 *
	 * [--yes]
	 * : Skip the confirmation before a real run that deletes media.
	 *
	 * ## EXAMPLES
	 *
	 *     # Preview
	 *     wp webbame-mcr clean "catalogo wedding" --to=https://example.com/new-catalogo --mime=application/pdf
	 *
	 *     # Apply
	 *     wp webbame-mcr clean "catalogo wedding" --to=https://example.com/new-catalogo --execute
	 *
	 * @when after_wp_load
	 */
	public function clean( $args, $assoc_args ) {
		$execute = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'execute', false );

		$plan = WEBBAME_MCR_Core::build_plan(
			$args[0],
			WP_CLI\Utils\get_flag_value( $assoc_args, 'to', '' ),
			array(
				'mime'            => WP_CLI\Utils\get_flag_value( $assoc_args, 'mime', '' ),
				'group_id'        => (int) WP_CLI\Utils\get_flag_value( $assoc_args, 'group', 0 ),
				'exclude_ids'     => array_filter( array_map( 'intval', explode( ',', (string) WP_CLI\Utils\get_flag_value( $assoc_args, 'exclude', '' ) ) ) ),
				'attachment_page' => ! WP_CLI\Utils\get_flag_value( $assoc_args, 'skip-attachment-page', false ),
				'delete'          => ! WP_CLI\Utils\get_flag_value( $assoc_args, 'keep-media', false ),
			)
		);
		if ( is_wp_error( $plan ) ) {
			WP_CLI::error( $plan->get_error_message() );
		}

		if ( ! $plan['items'] ) {
			WP_CLI::success( 'No media matches the pattern.' );
			return;
		}

		$rows = array();
		foreach ( $plan['items'] as $item ) {
			$sources = array();
			foreach ( $item['sources'] as $source ) {
				$sources[] = sprintf( '%s (%s)', $source['path'], $source['status'] );
			}
			$rows[] = array(
				'ID'       => $item['id'],
				'title'    => $item['title'],
				'mime'     => $item['mime'],
				'parent'   => $item['parent_id'] ? sprintf( '#%d %s', $item['parent_id'], $item['parent_title'] ) : '-',
				'redirect' => implode( ', ', $sources ),
				'delete'   => $item['delete'] ? 'yes' : 'no',
			);
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'ID', 'title', 'mime', 'parent', 'redirect', 'delete' ) );
		WP_CLI::log( sprintf( 'Target: %s', $plan['target'] ) );

		if ( ! $execute ) {
			WP_CLI::success( sprintf( 'Dry-run: %d media item(s) would be changed. Nothing was modified. Add --execute to apply.', count( $plan['items'] ) ) );
			return;
		}

		if ( $plan['opts']['delete'] ) {
			WP_CLI::confirm( sprintf( 'This will permanently delete %d media item(s). Continue?', count( $plan['items'] ) ), $assoc_args );
		}

		$results = WEBBAME_MCR_Core::execute( $plan );
		if ( is_wp_error( $results ) ) {
			WP_CLI::error( $results->get_error_message() );
		}

		$totals = array(
			'detached'  => 0,
			'redirects' => 0,
			'skipped'   => 0,
			'deleted'   => 0,
			'failed'    => 0,
		);
		foreach ( $results as $result ) {
			$totals['detached']  += (int) $result['detached'];
			$totals['redirects'] += $result['redirects'];
			$totals['skipped']   += $result['skipped'];
			$totals['deleted']   += (int) $result['deleted'];
			if ( $result['errors'] ) {
				++$totals['failed'];
				foreach ( $result['errors'] as $error ) {
					WP_CLI::warning( sprintf( '#%d: %s', $result['id'], $error ) );
				}
			}
		}

		$message = sprintf(
			'Matched %d, detached %d, redirects created %d (existing/skipped %d), deleted %d, with errors %d.',
			count( $results ),
			$totals['detached'],
			$totals['redirects'],
			$totals['skipped'],
			$totals['deleted'],
			$totals['failed']
		);
		if ( $totals['failed'] ) {
			WP_CLI::warning( $message );
		} else {
			WP_CLI::success( $message );
		}
	}
}
