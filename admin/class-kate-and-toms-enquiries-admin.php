<?php
/**
 * Enquiries admin screens and Google Ads export (#517).
 *
 * @package    Kate_And_Toms_Get_In_Touch
 * @subpackage Kate_And_Toms_Get_In_Touch/admin
 */

/**
 * "Enquiries" menu: list, update status/booking value, export for Google Ads.
 */
class Kate_And_Toms_Enquiries_Admin {

	const SLUG        = 'kt-enquiries';
	const EXPORT_SLUG = 'kt-enquiries-export';

	/**
	 * Capability needed to see and edit enquiries.
	 *
	 * Administrators only by default, because the log holds names and email
	 * addresses. Use the 'kt_enquiries_capability' filter to open it up.
	 *
	 * @return string
	 */
	public static function capability() {
		return apply_filters( 'kt_enquiries_capability', 'manage_options' );
	}

	/**
	 * Register the menu.
	 */
	public function add_menu() {
		add_menu_page(
			__( 'Enquiries', 'kate-and-toms-get-in-touch' ),
			__( 'Enquiries', 'kate-and-toms-get-in-touch' ),
			self::capability(),
			self::SLUG,
			array( $this, 'render_list_page' ),
			'dashicons-email-alt',
			26
		);
		add_submenu_page(
			self::SLUG,
			__( 'All enquiries', 'kate-and-toms-get-in-touch' ),
			__( 'All enquiries', 'kate-and-toms-get-in-touch' ),
			self::capability(),
			self::SLUG,
			array( $this, 'render_list_page' )
		);
		add_submenu_page(
			self::SLUG,
			__( 'Export for Google Ads', 'kate-and-toms-get-in-touch' ),
			__( 'Export for Google Ads', 'kate-and-toms-get-in-touch' ),
			self::capability(),
			self::EXPORT_SLUG,
			array( $this, 'render_export_page' )
		);
	}

	/**
	 * Current list filters from the query string.
	 *
	 * @return array
	 */
	private function filters() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$get = function ( $key ) {
			return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
		};
		// phpcs:enable
		return array(
			'source'    => $get( 'source' ),
			'status'    => $get( 'status' ),
			'has_click' => $get( 'has_click' ),
			'from'      => $get( 'from' ),
			'to'        => $get( 'to' ),
			's'         => $get( 's' ),
		);
	}

	/**
	 * List page, or the edit form when ?id= is set.
	 */
	public function render_list_page() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to view enquiries.', 'kate-and-toms-get-in-touch' ) );
		}

		if ( ! empty( $_GET['id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$this->render_edit_page( absint( $_GET['id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$table = new Kate_And_Toms_Enquiries_List_Table( $this->filters() );
		$table->prepare_items();
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Enquiries', 'kate-and-toms-get-in-touch' ); ?></h1>
			<a class="page-title-action" href="<?php echo esc_url( $this->table_export_url() ); ?>"><?php esc_html_e( 'Download CSV', 'kate-and-toms-get-in-touch' ); ?></a>
			<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::EXPORT_SLUG ) ); ?>"><?php esc_html_e( 'Export for Google Ads', 'kate-and-toms-get-in-touch' ); ?></a>
			<hr class="wp-header-end">
			<?php $this->maybe_notice(); ?>
			<p class="description">
				<?php
				/* translators: %d: retention period in months */
				echo esc_html( sprintf( __( 'Every enquiry from the Get in touch, Enquire and Book now forms. Match them to iPro using the iPro enquiry ID. Records are deleted automatically after %d months.', 'kate-and-toms-get-in-touch' ), Kate_And_Toms_Enquiry_Log::RETENTION_MONTHS ) );
				?>
			</p>
			<?php $this->render_coverage(); ?>
			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
				<?php
				$table->search_box( __( 'Search name, email, house or iPro ID', 'kate-and-toms-get-in-touch' ), 'kt-enquiries' );
				$table->display();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * "What share of enquiries came from ads" summary.
	 */
	private function render_coverage() {
		$sources = Kate_And_Toms_Enquiry_Log::sources();
		$windows = array(
			30 => Kate_And_Toms_Enquiry_Log::coverage( 30 ),
			90 => Kate_And_Toms_Enquiry_Log::coverage( 90 ),
		);
		?>
		<table class="widefat striped" style="max-width:640px;margin:1em 0">
			<thead>
				<tr>
					<th><?php esc_html_e( 'From a Google ad', 'kate-and-toms-get-in-touch' ); ?></th>
					<th><?php esc_html_e( 'Last 30 days', 'kate-and-toms-get-in-touch' ); ?></th>
					<th><?php esc_html_e( 'Last 90 days', 'kate-and-toms-get-in-touch' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $sources as $key => $label ) : ?>
					<tr>
						<td><?php echo esc_html( $label ); ?></td>
						<?php foreach ( $windows as $coverage ) : ?>
							<td>
								<?php
								$total = $coverage[ $key ]['total'] ?? 0;
								$hits  = $coverage[ $key ]['with_click'] ?? 0;
								echo esc_html( $total ? sprintf( '%d of %d (%d%%)', $hits, $total, round( 100 * $hits / $total ) ) : '—' );
								?>
							</td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Update status / booking value form.
	 *
	 * @param int $id Row id.
	 */
	private function render_edit_page( $id ) {
		$item = Kate_And_Toms_Enquiry_Log::get( $id );
		$back = admin_url( 'admin.php?page=' . self::SLUG );

		if ( ! $item ) {
			echo '<div class="wrap"><p>' . esc_html__( 'Enquiry not found.', 'kate-and-toms-get-in-touch' ) . '</p><p><a href="' . esc_url( $back ) . '">&larr; ' . esc_html__( 'Back to enquiries', 'kate-and-toms-get-in-touch' ) . '</a></p></div>';
			return;
		}

		$sources   = Kate_And_Toms_Enquiry_Log::sources();
		$booked_at = $item['booked_at'] ? Kate_And_Toms_Enquiry_Log::uk_time( $item['booked_at'], 'Y-m-d\TH:i' ) : '';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Enquiry', 'kate-and-toms-get-in-touch' ); ?></h1>
			<p><a href="<?php echo esc_url( $back ); ?>">&larr; <?php esc_html_e( 'Back to enquiries', 'kate-and-toms-get-in-touch' ); ?></a></p>
			<?php $this->maybe_notice(); ?>

			<table class="form-table" role="presentation">
				<tr><th><?php esc_html_e( 'Received (UK)', 'kate-and-toms-get-in-touch' ); ?></th><td><?php echo esc_html( Kate_And_Toms_Enquiry_Log::uk_time( $item['created_at'] ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'iPro enquiry ID', 'kate-and-toms-get-in-touch' ); ?></th><td><?php echo '' !== $item['ipro_enquiry_id'] ? '<code>' . esc_html( $item['ipro_enquiry_id'] ) . '</code>' : esc_html__( 'Not received by iPro (staff were emailed the details)', 'kate-and-toms-get-in-touch' ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Form', 'kate-and-toms-get-in-touch' ); ?></th><td><?php echo esc_html( $sources[ $item['source'] ] ?? $item['source'] ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Name', 'kate-and-toms-get-in-touch' ); ?></th><td><?php echo esc_html( trim( $item['first_name'] . ' ' . $item['last_name'] ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Email', 'kate-and-toms-get-in-touch' ); ?></th><td><?php echo esc_html( $item['email'] ); ?></td></tr>
				<tr><th><?php esc_html_e( 'House', 'kate-and-toms-get-in-touch' ); ?></th><td><?php echo esc_html( $item['house_name'] ? $item['house_name'] : '—' ); ?></td></tr>
				<tr>
					<th><?php esc_html_e( 'Google Ads click', 'kate-and-toms-get-in-touch' ); ?></th>
					<td>
						<?php if ( '' === $item['click_id'] ) : ?>
							<?php esc_html_e( 'None (not from an ad, or advertising cookies were declined)', 'kate-and-toms-get-in-touch' ); ?>
						<?php else : ?>
							<?php echo esc_html( strtoupper( $item['click_id_type'] ) ); ?> <code style="word-break:break-all"><?php echo esc_html( $item['click_id'] ); ?></code><br>
							<?php
							/* translators: %s: date and time of the ad click */
							echo esc_html( sprintf( __( 'Clicked %s', 'kate-and-toms-get-in-touch' ), Kate_And_Toms_Enquiry_Log::uk_time( $item['clicked_at'] ) ) );
							?>
						<?php endif; ?>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Outcome', 'kate-and-toms-get-in-touch' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="kt_enquiry_save">
				<input type="hidden" name="id" value="<?php echo esc_attr( $item['id'] ); ?>">
				<?php wp_nonce_field( 'kt_enquiry_save_' . $item['id'] ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th><label for="kt-status"><?php esc_html_e( 'Status', 'kate-and-toms-get-in-touch' ); ?></label></th>
						<td>
							<select id="kt-status" name="status">
								<?php foreach ( Kate_And_Toms_Enquiry_Log::statuses() as $key => $label ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $item['status'], $key ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th><label for="kt-value"><?php esc_html_e( 'Booking value (£)', 'kate-and-toms-get-in-touch' ); ?></label></th>
						<td><input id="kt-value" name="booking_value" type="number" min="0" step="0.01" value="<?php echo esc_attr( null === $item['booking_value'] ? '' : $item['booking_value'] ); ?>"></td>
					</tr>
					<tr>
						<th><label for="kt-booked"><?php esc_html_e( 'Booked on (UK time)', 'kate-and-toms-get-in-touch' ); ?></label></th>
						<td>
							<input id="kt-booked" name="booked_at" type="datetime-local" value="<?php echo esc_attr( $booked_at ); ?>">
							<p class="description"><?php esc_html_e( 'Leave blank to use now when you mark it booked.', 'kate-and-toms-get-in-touch' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="kt-notes"><?php esc_html_e( 'Notes', 'kate-and-toms-get-in-touch' ); ?></label></th>
						<td><textarea id="kt-notes" name="notes" rows="4" class="large-text"><?php echo esc_textarea( (string) $item['notes'] ); ?></textarea></td>
					</tr>
				</table>
				<?php submit_button( __( 'Save', 'kate-and-toms-get-in-touch' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Save the edit form. Hooked to admin_post_kt_enquiry_save.
	 */
	public function handle_save() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		check_admin_referer( 'kt_enquiry_save_' . $id );
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to edit enquiries.', 'kate-and-toms-get-in-touch' ) );
		}

		$item = Kate_And_Toms_Enquiry_Log::get( $id );
		if ( ! $item ) {
			wp_die( esc_html__( 'Enquiry not found.', 'kate-and-toms-get-in-touch' ) );
		}

		$status = isset( $_POST['status'] ) ? sanitize_key( $_POST['status'] ) : 'enquiry';
		if ( ! array_key_exists( $status, Kate_And_Toms_Enquiry_Log::statuses() ) ) {
			$status = 'enquiry';
		}

		$value_raw = isset( $_POST['booking_value'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['booking_value'] ) ) ) : '';
		$value     = '' === $value_raw ? null : round( max( 0, (float) $value_raw ), 2 );

		$booked_raw = isset( $_POST['booked_at'] ) ? sanitize_text_field( wp_unslash( $_POST['booked_at'] ) ) : '';
		$booked_at  = $booked_raw ? Kate_And_Toms_Enquiry_Log::uk_date_to_utc( $booked_raw ) : '';

		$fields = array(
			'status'        => $status,
			'booking_value' => $value,
			'notes'         => isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '',
		);

		if ( 'booked' === $status ) {
			$fields['booked_at'] = $booked_at ? $booked_at : current_time( 'mysql', true );
		} else {
			$fields['booked_at'] = null;
		}

		$notice = 'saved';
		if ( 'booked' === $status && null === $value ) {
			$notice = 'saved_no_value';
		}

		Kate_And_Toms_Enquiry_Log::update( $id, $fields );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'      => self::SLUG,
					'id'        => $id,
					'kt_notice' => $notice,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Export page: download form plus the conversion names.
	 */
	public function render_export_page() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to export enquiries.', 'kate-and-toms-get-in-touch' ) );
		}
		$names   = Kate_And_Toms_Enquiry_Log::conversion_names();
		$sources = Kate_And_Toms_Enquiry_Log::sources();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Export for Google Ads', 'kate-and-toms-get-in-touch' ); ?></h1>
			<?php $this->maybe_notice(); ?>
			<p><?php esc_html_e( 'Downloads a CSV in Google\'s offline conversion format, ready to upload in Google Ads (Goals > Conversions > Uploads). Only enquiries with a Google Ads click are included. Times are UK time with the GMT/BST offset, and the iPro enquiry ID is used as the order ID so uploading the same row twice doesn\'t double count. Enquiries already marked booked include their booking value; Google keeps the first upload of each enquiry, so a value added after it has been exported won\'t reach Google.', 'kate-and-toms-get-in-touch' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="kt_enquiries_export">
				<?php wp_nonce_field( 'kt_enquiries_export' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th><?php esc_html_e( 'Date range (optional)', 'kate-and-toms-get-in-touch' ); ?></th>
						<td>
							<input type="date" name="from" aria-label="<?php esc_attr_e( 'From', 'kate-and-toms-get-in-touch' ); ?>">
							&ndash;
							<input type="date" name="to" aria-label="<?php esc_attr_e( 'To', 'kate-and-toms-get-in-touch' ); ?>">
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Rows', 'kate-and-toms-get-in-touch' ); ?></th>
						<td><label><input type="checkbox" name="only_new" value="1" checked> <?php esc_html_e( 'Only rows not exported before', 'kate-and-toms-get-in-touch' ); ?></label></td>
					</tr>
				</table>
				<?php submit_button( __( 'Download CSV', 'kate-and-toms-get-in-touch' ) ); ?>
			</form>

			<h2><?php esc_html_e( 'Google Ads conversion names', 'kate-and-toms-get-in-touch' ); ?></h2>
			<p class="description"><?php esc_html_e( 'These must match the names of the conversion actions in Google Ads exactly, and those actions must be set up to import conversions from clicks. Google won\'t accept uploads into a conversion action that is tracked by the website tag on the thank-you page.', 'kate-and-toms-get-in-touch' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="kt_enquiries_names">
				<?php wp_nonce_field( 'kt_enquiries_names' ); ?>
				<table class="form-table" role="presentation">
					<?php foreach ( $sources as $key => $label ) : ?>
						<tr>
							<th><label for="kt-name-<?php echo esc_attr( $key ); ?>">
								<?php
								/* translators: %s: form name */
								echo esc_html( sprintf( __( '%s form', 'kate-and-toms-get-in-touch' ), $label ) );
								?>
							</label></th>
							<td><input class="regular-text" id="kt-name-<?php echo esc_attr( $key ); ?>" name="names[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $names[ $key ] ); ?>"></td>
						</tr>
					<?php endforeach; ?>
				</table>
				<?php submit_button( __( 'Save names', 'kate-and-toms-get-in-touch' ), 'secondary' ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Save conversion names. Hooked to admin_post_kt_enquiries_names.
	 */
	public function handle_names() {
		check_admin_referer( 'kt_enquiries_names' );
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'kate-and-toms-get-in-touch' ) );
		}

		$allowed = array_keys( Kate_And_Toms_Enquiry_Log::sources() );
		$posted  = isset( $_POST['names'] ) && is_array( $_POST['names'] ) ? wp_unslash( $_POST['names'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per key below.
		$names   = array();
		foreach ( $allowed as $key ) {
			$names[ $key ] = isset( $posted[ $key ] ) ? sanitize_text_field( $posted[ $key ] ) : '';
		}
		update_option( Kate_And_Toms_Enquiry_Log::NAMES_OPTION, $names, false );

		wp_safe_redirect( add_query_arg( 'kt_notice', 'names_saved', admin_url( 'admin.php?page=' . self::EXPORT_SLUG ) ) );
		exit;
	}

	/**
	 * Stream the CSV. Hooked to admin_post_kt_enquiries_export.
	 */
	public function handle_export() {
		check_admin_referer( 'kt_enquiries_export' );
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to export enquiries.', 'kate-and-toms-get-in-touch' ) );
		}

		$from     = isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '';
		$to       = isset( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : '';
		$only_new = ! empty( $_POST['only_new'] );

		$result = Kate_And_Toms_Enquiry_Log::conversion_rows( $from, $to, $only_new );

		if ( empty( $result['rows'] ) ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'kt_notice'  => 'export_empty',
						'kt_skipped' => $result['skipped'],
					),
					admin_url( 'admin.php?page=' . self::EXPORT_SLUG )
				)
			);
			exit;
		}

		Kate_And_Toms_Enquiry_Log::mark_exported( $result['ids'] );

		$filename = sprintf( 'google-ads-enquiry-conversions-%s.csv', wp_date( 'Y-m-d-His' ) );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fputcsv( $out, array_keys( $result['rows'][0] ) );
		foreach ( $result['rows'] as $row ) {
			fputcsv( $out, array_values( $row ) );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Link to download the enquiries table as a CSV, carrying the current filters.
	 *
	 * @return string
	 */
	private function table_export_url() {
		$args           = array_filter( $this->filters(), 'strlen' );
		$args['action'] = 'kt_enquiries_table_export';
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), 'kt_enquiries_table_export' );
	}

	/**
	 * Stream the enquiries table (current filters) as a CSV for the team.
	 * Includes names and email addresses, so it never goes to Google.
	 * Hooked to admin_post_kt_enquiries_table_export.
	 */
	public function handle_table_export() {
		check_admin_referer( 'kt_enquiries_table_export' );
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to export enquiries.', 'kate-and-toms-get-in-touch' ) );
		}

		$records  = Kate_And_Toms_Enquiry_Log::all( $this->filters() );
		$sources  = Kate_And_Toms_Enquiry_Log::sources();
		$statuses = Kate_And_Toms_Enquiry_Log::statuses();

		$filename = sprintf( 'kt-enquiries-%s.csv', wp_date( 'Y-m-d-His' ) );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- BOM so Excel reads £ and accents correctly.
		fputcsv(
			$out,
			array(
				__( 'Date (UK)', 'kate-and-toms-get-in-touch' ),
				__( 'Form', 'kate-and-toms-get-in-touch' ),
				__( 'House', 'kate-and-toms-get-in-touch' ),
				__( 'First name', 'kate-and-toms-get-in-touch' ),
				__( 'Last name', 'kate-and-toms-get-in-touch' ),
				__( 'Email', 'kate-and-toms-get-in-touch' ),
				__( 'iPro enquiry ID', 'kate-and-toms-get-in-touch' ),
				__( 'Click ID type', 'kate-and-toms-get-in-touch' ),
				__( 'Click ID', 'kate-and-toms-get-in-touch' ),
				__( 'Ad clicked (UK)', 'kate-and-toms-get-in-touch' ),
				__( 'Status', 'kate-and-toms-get-in-touch' ),
				__( 'Booking value (GBP)', 'kate-and-toms-get-in-touch' ),
				__( 'Booked (UK)', 'kate-and-toms-get-in-touch' ),
				__( 'Notes', 'kate-and-toms-get-in-touch' ),
			)
		);
		foreach ( $records as $record ) {
			$row = array(
				Kate_And_Toms_Enquiry_Log::uk_time( $record['created_at'], 'Y-m-d H:i' ),
				$sources[ $record['source'] ] ?? $record['source'],
				$record['house_name'],
				$record['first_name'],
				$record['last_name'],
				$record['email'],
				$record['ipro_enquiry_id'],
				$record['click_id_type'],
				$record['click_id'],
				Kate_And_Toms_Enquiry_Log::uk_time( $record['clicked_at'], 'Y-m-d H:i' ),
				$statuses[ $record['status'] ] ?? $record['status'],
				null === $record['booking_value'] ? '' : number_format( (float) $record['booking_value'], 2, '.', '' ),
				Kate_And_Toms_Enquiry_Log::uk_time( $record['booked_at'], 'Y-m-d H:i' ),
				$record['notes'],
			);
			fputcsv( $out, array_map( array( __CLASS__, 'csv_safe' ), $row ) );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Stop a spreadsheet treating visitor-typed text as a formula.
	 *
	 * @param string|null $value Cell value.
	 * @return string
	 */
	public static function csv_safe( $value ) {
		$value = (string) $value;
		return ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) ? "'" . $value : $value;
	}

	/**
	 * Admin notices passed back by the handlers.
	 */
	private function maybe_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		$notice  = isset( $_GET['kt_notice'] ) ? sanitize_key( $_GET['kt_notice'] ) : '';
		$skipped = isset( $_GET['kt_skipped'] ) ? absint( $_GET['kt_skipped'] ) : 0;
		// phpcs:enable

		$messages = array(
			'saved'          => array( 'success', __( 'Enquiry saved.', 'kate-and-toms-get-in-touch' ) ),
			'saved_no_value' => array( 'warning', __( 'Saved. This enquiry is marked booked but has no booking value yet.', 'kate-and-toms-get-in-touch' ) ),
			'names_saved'    => array( 'success', __( 'Conversion names saved.', 'kate-and-toms-get-in-touch' ) ),
			'export_empty'   => array( 'info', __( 'Nothing to export for that selection.', 'kate-and-toms-get-in-touch' ) ),
		);
		if ( ! isset( $messages[ $notice ] ) ) {
			return;
		}

		$text = $messages[ $notice ][1];
		if ( $skipped ) {
			/* translators: %d: number of rows */
			$text .= ' ' . sprintf( _n( '%d row was left out because the conversion is more than 90 days after the ad click (or before it), which Google rejects.', '%d rows were left out because the conversion is more than 90 days after the ad click (or before it), which Google rejects.', $skipped, 'kate-and-toms-get-in-touch' ), $skipped );
		}
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $notice ][0] ), esc_html( $text ) );
	}
}
