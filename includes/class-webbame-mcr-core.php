<?php
defined( 'ABSPATH' ) || exit;

/**
 * Shared logic used by both the WP-CLI command and the admin page.
 */
class WEBBAME_MCR_Core {

	const MIN_PATTERN_LENGTH = 3;

	/**
	 * Returns true when the Redirection plugin API is available.
	 */
	public static function redirection_available() {
		return class_exists( 'Red_Item' );
	}

	/**
	 * Redirection creates its tables during its setup, not on activation.
	 */
	public static function redirection_tables_exist() {
		global $wpdb;

		foreach ( array( 'redirection_items', 'redirection_groups' ) as $table ) {
			if ( $wpdb->prefix . $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . $table ) ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Validates the target: an absolute http(s) URL or a site-relative path.
	 *
	 * @return string|WP_Error Sanitized target.
	 */
	public static function validate_target( $target ) {
		$target = trim( (string) $target );
		if ( '' === $target ) {
			return new WP_Error( 'webbame_mcr_target', 'The target URL is required.' );
		}
		if ( 0 === strpos( $target, '/' ) && 0 !== strpos( $target, '//' ) ) {
			return esc_url_raw( $target );
		}
		if ( preg_match( '#^https?://#i', $target ) && wp_http_validate_url( $target ) ) {
			return esc_url_raw( $target );
		}
		return new WP_Error( 'webbame_mcr_target', 'The target must be an absolute http(s) URL or a path starting with "/".' );
	}

	/**
	 * Finds attachments whose title (media friendly name) contains the pattern, case-insensitively.
	 *
	 * @param string $pattern Substring to look for.
	 * @param string $mime    Optional mime type or prefix, e.g. "application/pdf" or "image".
	 * @return int[]|WP_Error
	 */
	public static function find( $pattern, $mime = '' ) {
		global $wpdb;

		$pattern = trim( (string) $pattern );
		if ( strlen( $pattern ) < self::MIN_PATTERN_LENGTH ) {
			return new WP_Error( 'webbame_mcr_pattern', sprintf( 'The pattern must be at least %d characters long.', self::MIN_PATTERN_LENGTH ) );
		}

		$title_like = '%' . $wpdb->esc_like( $pattern ) . '%';
		$mime       = trim( (string) $mime );
		if ( '' !== $mime ) {
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND LOWER(post_title) LIKE LOWER(%s) AND post_mime_type LIKE %s ORDER BY ID ASC",
					$title_like,
					$wpdb->esc_like( $mime ) . '%'
				)
			);
		} else {
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND LOWER(post_title) LIKE LOWER(%s) ORDER BY ID ASC",
					$title_like
				)
			);
		}
		return array_map( 'intval', $ids );
	}

	/**
	 * Builds the list of changes without touching anything.
	 *
	 * @param string $pattern Title pattern.
	 * @param string $target  New URL.
	 * @param array  $opts    mime, attachment_page (bool), delete (bool), group_id (int),
	 *                        only_ids (int[], keep only these), exclude_ids (int[], leave these untouched).
	 * @return array|WP_Error Plan with keys: target, opts, items.
	 */
	public static function build_plan( $pattern, $target, array $opts = array() ) {
		$opts = wp_parse_args(
			$opts,
			array(
				'mime'            => '',
				'attachment_page' => true,
				'delete'          => true,
				'group_id'        => 0,
				'only_ids'        => null,
				'exclude_ids'     => array(),
			)
		);

		if ( ! self::redirection_available() ) {
			return new WP_Error( 'webbame_mcr_redirection', 'The Redirection plugin must be installed and active.' );
		}
		if ( ! self::redirection_tables_exist() ) {
			return new WP_Error( 'webbame_mcr_redirection', 'The Redirection database tables are missing. Finish the Redirection setup in Tools > Redirection first.' );
		}

		$target = self::validate_target( $target );
		if ( is_wp_error( $target ) ) {
			return $target;
		}

		$ids = self::find( $pattern, $opts['mime'] );
		if ( is_wp_error( $ids ) ) {
			return $ids;
		}

		// Selection can only narrow the matches, never add media that does not match.
		if ( null !== $opts['only_ids'] ) {
			$ids = array_values( array_intersect( $ids, array_map( 'intval', (array) $opts['only_ids'] ) ) );
		}
		$ids = array_values( array_diff( $ids, array_map( 'intval', (array) $opts['exclude_ids'] ) ) );

		$items = array();

		foreach ( $ids as $id ) {
			$parent_id = (int) wp_get_post_parent_id( $id );

			$sources = array();
			$file    = wp_get_attachment_url( $id );
			if ( $file ) {
				$sources[] = array(
					'type' => 'file',
					'path' => self::url_to_path( $file ),
				);
			}
			if ( $opts['attachment_page'] ) {
				$page = get_attachment_link( $id );
				// Plain permalinks (?attachment_id=N) cannot be matched reliably as a redirect source.
				if ( $page && false === strpos( $page, '?' ) ) {
					$sources[] = array(
						'type' => 'page',
						'path' => self::url_to_path( $page ),
					);
				}
			}

			foreach ( $sources as $i => $source ) {
				$sources[ $i ]['status'] = self::source_status( $source['path'], $target );
			}

			$items[] = array(
				'id'           => $id,
				'title'        => get_the_title( $id ),
				'mime'         => get_post_mime_type( $id ),
				'parent_id'    => $parent_id,
				'parent_title' => $parent_id ? get_the_title( $parent_id ) : '',
				'sources'      => $sources,
				'delete'       => (bool) $opts['delete'],
			);
		}

		return array(
			'target' => $target,
			'opts'   => $opts,
			'items'  => $items,
		);
	}

	/**
	 * Applies a plan. Order per item: detach, redirects, delete.
	 * Deletion is skipped if any redirect failed.
	 *
	 * @return array|WP_Error One result row per item.
	 */
	public static function execute( array $plan ) {
		$group_id = self::resolve_group_id( (int) $plan['opts']['group_id'] );
		if ( is_wp_error( $group_id ) ) {
			return $group_id;
		}

		$results = array();
		foreach ( $plan['items'] as $item ) {
			$result = array(
				'id'        => $item['id'],
				'title'     => $item['title'],
				'detached'  => false,
				'redirects' => 0,
				'skipped'   => 0,
				'deleted'   => false,
				'errors'    => array(),
			);

			if ( $item['parent_id'] ) {
				$updated = wp_update_post(
					array(
						'ID'          => $item['id'],
						'post_parent' => 0,
					),
					true
				);
				if ( is_wp_error( $updated ) ) {
					$result['errors'][] = 'Detach failed: ' . $updated->get_error_message();
				} else {
					$result['detached'] = true;
				}
			}

			$redirect_failed = false;
			foreach ( $item['sources'] as $source ) {
				if ( 'will-create' !== $source['status'] ) {
					++$result['skipped'];
					continue;
				}
				$created = self::create_redirect( $source['path'], $plan['target'], $group_id );
				if ( is_wp_error( $created ) ) {
					$redirect_failed    = true;
					$result['errors'][] = sprintf( 'Redirect %s failed: %s', $source['path'], $created->get_error_message() );
				} else {
					++$result['redirects'];
				}
			}

			if ( $item['delete'] ) {
				if ( $redirect_failed ) {
					$result['errors'][] = 'Deletion skipped because a redirect failed.';
				} elseif ( wp_delete_attachment( $item['id'], true ) ) {
					$result['deleted'] = true;
				} else {
					$result['errors'][] = 'Deletion failed.';
				}
			}

			$results[] = $result;
		}

		return $results;
	}

	/**
	 * Redirect source status: "will-create", "exists" or "same-as-target".
	 */
	private static function source_status( $path, $target ) {
		global $wpdb;

		if ( self::url_to_path( $target ) === $path ) {
			return 'same-as-target';
		}

		$found = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}redirection_items WHERE url = %s LIMIT 1", $path ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $found ? 'exists' : 'will-create';
	}

	private static function create_redirect( $path, $target, $group_id ) {
		$item = Red_Item::create(
			array(
				'url'         => $path,
				'match_type'  => 'url',
				'action_type' => 'url',
				'action_code' => 301,
				'action_data' => array( 'url' => $target ),
				'group_id'    => $group_id,
				'status'      => 'enabled',
			)
		);
		return $item;
	}

	/**
	 * Uses the given group, otherwise the Redirection default group, otherwise the first group.
	 */
	private static function resolve_group_id( $requested ) {
		global $wpdb;

		if ( $requested > 0 ) {
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}redirection_groups WHERE id = %d", $requested ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return $exists ? (int) $exists : new WP_Error( 'webbame_mcr_group', sprintf( 'Redirection group %d does not exist.', $requested ) );
		}

		if ( function_exists( 'red_get_options' ) ) {
			$options = red_get_options();
			if ( ! empty( $options['last_group_id'] ) ) {
				$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}redirection_groups WHERE id = %d", (int) $options['last_group_id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( $exists ) {
					return (int) $exists;
				}
			}
		}

		$first = $wpdb->get_var( "SELECT id FROM {$wpdb->prefix}redirection_groups ORDER BY id ASC LIMIT 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $first ? (int) $first : new WP_Error( 'webbame_mcr_group', 'No Redirection group found. Create one in Tools > Redirection.' );
	}

	/**
	 * Converts a URL to its path (without host), as Redirection matches requests.
	 */
	public static function url_to_path( $url ) {
		$path = wp_parse_url( $url, PHP_URL_PATH );
		return $path ? $path : '/';
	}
}
