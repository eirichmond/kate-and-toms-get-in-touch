<?php
/**
 * Enquiries list screen (#517).
 *
 * @package    Kate_And_Toms_Get_In_Touch
 * @subpackage Kate_And_Toms_Get_In_Touch/admin
 */

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * WP_List_Table over {prefix}kt_enquiries.
 */
class Kate_And_Toms_Enquiries_List_Table extends WP_List_Table {

	/**
	 * Active filters, read from the query string.
	 *
	 * @var array
	 */
	private $filters;

	/**
	 * Constructor.
	 *
	 * @param array $filters Active filters.
	 */
	public function __construct( $filters ) {
		parent::__construct(
			array(
				'singular' => 'enquiry',
				'plural'   => 'enquiries',
				'ajax'     => false,
			)
		);
		$this->filters = $filters;
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'created_at'      => __( 'Date (UK)', 'kate-and-toms-get-in-touch' ),
			'ipro_enquiry_id' => __( 'iPro enquiry ID', 'kate-and-toms-get-in-touch' ),
			'name'            => __( 'Name', 'kate-and-toms-get-in-touch' ),
			'source'          => __( 'Form', 'kate-and-toms-get-in-touch' ),
			'house_name'      => __( 'House', 'kate-and-toms-get-in-touch' ),
			'click'           => __( 'Google Ads click', 'kate-and-toms-get-in-touch' ),
			'status'          => __( 'Status', 'kate-and-toms-get-in-touch' ),
			'booking_value'   => __( 'Booking value', 'kate-and-toms-get-in-touch' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'created_at'    => array( 'created_at', true ),
			'status'        => array( 'status', false ),
			'booking_value' => array( 'booking_value', false ),
		);
	}

	/**
	 * Load the current page of rows.
	 */
	public function prepare_items() {
		global $wpdb;
		$table    = Kate_And_Toms_Enquiry_Log::table();
		$where    = Kate_And_Toms_Enquiry_Log::where( $this->filters );
		$per_page = 50;
		$page     = $this->get_pagenum();

		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( $_GET['orderby'] ) : 'created_at'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $orderby, array( 'created_at', 'status', 'booking_value' ), true ) ) {
			$orderby = 'created_at';
		}
		$order = ( isset( $_GET['order'] ) && 'asc' === strtolower( sanitize_key( $_GET['order'] ) ) ) ? 'ASC' : 'DESC'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is built with prepare(); orderby/order are allow-listed.
		$total       = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} {$where}" );
		$this->items = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} {$where} ORDER BY {$orderby} {$order}, id DESC LIMIT %d OFFSET %d", $per_page, ( $page - 1 ) * $per_page ),
			ARRAY_A
		);
		// phpcs:enable

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Filter controls above the table.
	 *
	 * @param string $which top or bottom.
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		$f = $this->filters;
		?>
		<div class="alignleft actions">
			<select name="source">
				<option value=""><?php esc_html_e( 'All forms', 'kate-and-toms-get-in-touch' ); ?></option>
				<?php foreach ( Kate_And_Toms_Enquiry_Log::sources() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $f['source'], $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<select name="status">
				<option value=""><?php esc_html_e( 'All statuses', 'kate-and-toms-get-in-touch' ); ?></option>
				<?php foreach ( Kate_And_Toms_Enquiry_Log::statuses() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $f['status'], $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<select name="has_click">
				<option value=""><?php esc_html_e( 'With or without ad click', 'kate-and-toms-get-in-touch' ); ?></option>
				<option value="yes" <?php selected( $f['has_click'], 'yes' ); ?>><?php esc_html_e( 'From a Google ad', 'kate-and-toms-get-in-touch' ); ?></option>
				<option value="no" <?php selected( $f['has_click'], 'no' ); ?>><?php esc_html_e( 'Not from an ad', 'kate-and-toms-get-in-touch' ); ?></option>
			</select>
			<label class="screen-reader-text" for="kt-from"><?php esc_html_e( 'From', 'kate-and-toms-get-in-touch' ); ?></label>
			<input type="date" id="kt-from" name="from" value="<?php echo esc_attr( $f['from'] ); ?>">
			<label class="screen-reader-text" for="kt-to"><?php esc_html_e( 'To', 'kate-and-toms-get-in-touch' ); ?></label>
			<input type="date" id="kt-to" name="to" value="<?php echo esc_attr( $f['to'] ); ?>">
			<?php submit_button( __( 'Filter', 'kate-and-toms-get-in-touch' ), '', 'filter_action', false ); ?>
		</div>
		<?php
	}

	/**
	 * Date column, with the edit link.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_created_at( $item ) {
		$edit = add_query_arg(
			array(
				'page' => Kate_And_Toms_Enquiries_Admin::SLUG,
				'id'   => $item['id'],
			),
			admin_url( 'admin.php' )
		);
		$out  = sprintf( '<strong><a href="%1$s">%2$s</a></strong>', esc_url( $edit ), esc_html( Kate_And_Toms_Enquiry_Log::uk_time( $item['created_at'] ) ) );

		return $out . $this->row_actions(
			array(
				'edit' => sprintf( '<a href="%1$s">%2$s</a>', esc_url( $edit ), esc_html__( 'Update status / booking', 'kate-and-toms-get-in-touch' ) ),
			)
		);
	}

	/**
	 * Name and email.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_name( $item ) {
		return esc_html( trim( $item['first_name'] . ' ' . $item['last_name'] ) ) . '<br><span class="description">' . esc_html( $item['email'] ) . '</span>';
	}

	/**
	 * Route label.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_source( $item ) {
		$sources = Kate_And_Toms_Enquiry_Log::sources();
		return esc_html( $sources[ $item['source'] ] ?? $item['source'] );
	}

	/**
	 * The iPro ID, flagged if iPro didn't accept the enquiry.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_ipro_enquiry_id( $item ) {
		if ( '' === $item['ipro_enquiry_id'] ) {
			return '<span style="color:#b32d2e">' . esc_html__( 'Not received by iPro', 'kate-and-toms-get-in-touch' ) . '</span>';
		}
		return '<code>' . esc_html( $item['ipro_enquiry_id'] ) . '</code>';
	}

	/**
	 * Click ID type and when the ad was clicked.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_click( $item ) {
		if ( '' === $item['click_id'] ) {
			return '&mdash;';
		}
		return esc_html( strtoupper( $item['click_id_type'] ) ) . '<br><span class="description">' .
			/* translators: %s: date of the ad click */
			esc_html( sprintf( __( 'clicked %s', 'kate-and-toms-get-in-touch' ), Kate_And_Toms_Enquiry_Log::uk_time( $item['clicked_at'], 'j M Y' ) ) ) . '</span>';
	}

	/**
	 * Status label.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_status( $item ) {
		$statuses = Kate_And_Toms_Enquiry_Log::statuses();
		$out      = esc_html( $statuses[ $item['status'] ] ?? $item['status'] );
		if ( 'booked' === $item['status'] && $item['booked_at'] ) {
			$out .= '<br><span class="description">' . esc_html( Kate_And_Toms_Enquiry_Log::uk_time( $item['booked_at'], 'j M Y' ) ) . '</span>';
		}
		return $out;
	}

	/**
	 * Booking value in pounds.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_booking_value( $item ) {
		return null === $item['booking_value'] ? '&mdash;' : esc_html( '£' . number_format( (float) $item['booking_value'], 2 ) );
	}

	/**
	 * Fallback.
	 *
	 * @param array  $item        Row.
	 * @param string $column_name Column.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		return esc_html( $item[ $column_name ] ?? '' );
	}

	/**
	 * Empty state.
	 */
	public function no_items() {
		esc_html_e( 'No enquiries found.', 'kate-and-toms-get-in-touch' );
	}
}
