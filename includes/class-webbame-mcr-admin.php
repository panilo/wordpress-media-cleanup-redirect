<?php
defined( 'ABSPATH' ) || exit;

/**
 * Tools > Media Cleanup page: preview (dry-run), then apply.
 */
class WEBBAME_MCR_Admin {

	const NONCE = 'webbame_mcr_run';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	public static function menu() {
		add_management_page( 'Media Cleanup', 'Media Cleanup', 'manage_options', 'webbame-mcr', array( __CLASS__, 'render' ) );
	}

	public static function enqueue_assets( $hook_suffix ) {
		if ( 'tools_page_webbame-mcr' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_script(
			'webbame-mcr-admin',
			WEBBAME_MCR_URL . 'assets/admin.js',
			array(),
			WEBBAME_MCR_VERSION,
			true
		);
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'You do not have permission to access this page.' );
		}

		$input   = self::read_input();
		$action  = '';
		$plan    = null;
		$results = null;
		$error   = null;

		if ( isset( $_POST['webbame_mcr_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified below.
			check_admin_referer( self::NONCE );
			$action = sanitize_key( wp_unslash( $_POST['webbame_mcr_action'] ) );

			// The plan is always rebuilt on the server, also when applying.
			$plan = WEBBAME_MCR_Core::build_plan(
				$input['pattern'],
				$input['target'],
				array(
					'mime'            => $input['mime'],
					'attachment_page' => $input['attachment_page'],
					'delete'          => $input['delete'],
					'only_ids'        => 'apply' === $action ? $input['ids'] : null,
				)
			);
			if ( is_wp_error( $plan ) ) {
				$error = $plan->get_error_message();
				$plan  = null;
			} elseif ( 'apply' === $action && $plan['items'] ) {
				$results = WEBBAME_MCR_Core::execute( $plan );
				if ( is_wp_error( $results ) ) {
					$error   = $results->get_error_message();
					$results = null;
				}
			}
		}

		echo '<div class="wrap"><h1>Media Cleanup</h1>';
		if ( ! WEBBAME_MCR_Core::redirection_available() ) {
			echo '<div class="notice notice-error"><p>The Redirection plugin must be installed and active.</p></div>';
		}
		if ( $error ) {
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $error ) );
		}

		self::render_form( $input );

		if ( $results ) {
			self::render_results( $results );
		} elseif ( $plan && 'apply' === $action && ! $plan['items'] ) {
			echo '<p>No media was selected. Nothing was changed.</p>';
		} elseif ( $plan && ! $plan['items'] ) {
			echo '<p>No media matches the pattern.</p>';
		} elseif ( $plan && 'apply' !== $action ) {
			self::render_plan( $plan, $input );
		}
		echo '</div>';
	}

	private static function read_input() {
		$submitted = isset( $_POST['webbame_mcr_action'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$get       = function ( $key ) {
			$field = 'webbame_mcr_' . $key;
			return isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		};

		return array(
			'ids'             => isset( $_POST['webbame_mcr_ids'] ) ? array_map( 'intval', (array) $_POST['webbame_mcr_ids'] ) : array(), // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'pattern'         => $get( 'pattern' ),
			'target'          => $get( 'target' ),
			'mime'            => $get( 'mime' ),
			'attachment_page' => $submitted ? ! empty( $_POST['webbame_mcr_attachment_page'] ) : true, // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'delete'          => $submitted ? ! empty( $_POST['webbame_mcr_delete'] ) : true, // phpcs:ignore WordPress.Security.NonceVerification.Missing
		);
	}

	private static function render_form( array $input ) {
		?>
		<form method="post">
			<?php wp_nonce_field( self::NONCE ); ?>
			<table class="form-table" role="presentation">
				<tr><th><label for="webbame-mcr-pattern">Title pattern</label></th>
					<td><input id="webbame-mcr-pattern" name="webbame_mcr_pattern" type="text" class="regular-text" value="<?php echo esc_attr( $input['pattern'] ); ?>" required>
					<p class="description">Case-insensitive, matches the media title (not the file name). Minimum 3 characters.</p></td></tr>
				<tr><th><label for="webbame-mcr-target">Redirect to</label></th>
					<td><input id="webbame-mcr-target" name="webbame_mcr_target" type="text" class="regular-text" value="<?php echo esc_attr( $input['target'] ); ?>" required placeholder="https://example.com/new-page"></td></tr>
				<tr><th><label for="webbame-mcr-mime">Mime type filter</label></th>
					<td><input id="webbame-mcr-mime" name="webbame_mcr_mime" type="text" class="regular-text" value="<?php echo esc_attr( $input['mime'] ); ?>" placeholder="application/pdf (empty = all media)"></td></tr>
				<tr><th>Options</th>
					<td><label><input type="checkbox" name="webbame_mcr_attachment_page" value="1" <?php checked( $input['attachment_page'] ); ?>> Also redirect the attachment page</label><br>
					<label><input type="checkbox" name="webbame_mcr_delete" value="1" <?php checked( $input['delete'] ); ?>> Permanently delete the media after redirecting</label></td></tr>
			</table>
			<p><button type="submit" name="webbame_mcr_action" value="preview" class="button button-primary">Preview (dry-run)</button></p>
		</form>
		<?php
	}

	private static function render_plan( array $plan, array $input ) {
		?>
		<h2>Dry-run: <?php echo (int) count( $plan['items'] ); ?> media item(s) match</h2>
		<p>Target: <code><?php echo esc_html( $plan['target'] ); ?></code>. Nothing has been modified yet. Untick the media you want to keep: unticked items are not detached, redirected or deleted.</p>
		<form method="post" id="webbame-mcr-apply">
			<?php wp_nonce_field( self::NONCE ); ?>
			<input type="hidden" name="webbame_mcr_pattern" value="<?php echo esc_attr( $input['pattern'] ); ?>">
			<input type="hidden" name="webbame_mcr_target" value="<?php echo esc_attr( $input['target'] ); ?>">
			<input type="hidden" name="webbame_mcr_mime" value="<?php echo esc_attr( $input['mime'] ); ?>">
			<?php if ( $input['attachment_page'] ) : ?><input type="hidden" name="webbame_mcr_attachment_page" value="1"><?php endif; ?>
			<?php if ( $input['delete'] ) : ?><input type="hidden" name="webbame_mcr_delete" value="1"><?php endif; ?>
			<table class="widefat striped">
				<thead><tr>
					<td class="check-column"><input type="checkbox" id="webbame-mcr-all" checked aria-label="Select all"></td>
					<th>ID</th><th>Title</th><th>Mime</th><th>Parent (will be detached)</th><th>Redirect sources</th><th>Delete</th>
				</tr></thead>
				<tbody>
				<?php foreach ( $plan['items'] as $item ) : ?>
					<tr>
						<th scope="row" class="check-column"><input type="checkbox" class="webbame-mcr-item" name="webbame_mcr_ids[]" value="<?php echo (int) $item['id']; ?>" checked></th>
						<td><?php echo (int) $item['id']; ?></td>
						<td><?php echo esc_html( $item['title'] ); ?></td>
						<td><?php echo esc_html( $item['mime'] ); ?></td>
						<td><?php echo $item['parent_id'] ? esc_html( sprintf( '#%d %s', $item['parent_id'], $item['parent_title'] ) ) : '-'; ?></td>
						<td>
							<?php foreach ( $item['sources'] as $source ) : ?>
								<code><?php echo esc_html( $source['path'] ); ?></code> (<?php echo esc_html( $source['status'] ); ?>)<br>
							<?php endforeach; ?>
						</td>
						<td><?php echo $item['delete'] ? 'yes' : 'no'; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p><strong>Back up the database and uploads first. Deletion cannot be undone.</strong></p>
			<p><button type="submit" name="webbame_mcr_action" value="apply" class="button button-primary">Apply to selected</button></p>
		</form>
		<?php
	}

	private static function render_results( array $results ) {
		echo '<h2>Result</h2><table class="widefat striped"><thead><tr><th>ID</th><th>Title</th><th>Detached</th><th>Redirects created</th><th>Skipped</th><th>Deleted</th><th>Errors</th></tr></thead><tbody>';
		foreach ( $results as $r ) {
			printf(
				'<tr><td>%d</td><td>%s</td><td>%s</td><td>%d</td><td>%d</td><td>%s</td><td>%s</td></tr>',
				(int) $r['id'],
				esc_html( $r['title'] ),
				$r['detached'] ? 'yes' : 'no',
				(int) $r['redirects'],
				(int) $r['skipped'],
				$r['deleted'] ? 'yes' : 'no',
				esc_html( implode( ' | ', $r['errors'] ) )
			);
		}
		echo '</tbody></table>';
	}
}
