<?php
/**
 * Our own record of every website enquiry, with its Google Ads click ID (#517).
 *
 * @package    Kate_And_Toms_Get_In_Touch
 * @subpackage Kate_And_Toms_Get_In_Touch/includes
 */

/**
 * Stores enquiries in {prefix}kt_enquiries and builds Google Ads offline conversion rows.
 */
class Kate_And_Toms_Enquiry_Log {

	const DB_VERSION        = '1.0.0';
	const DB_VERSION_OPTION = 'kt_enquiries_db_version';
	const PURGE_HOOK        = 'kt_enquiries_purge';
	const RETENTION_MONTHS  = 18;
	const NAMES_OPTION      = 'kt_enquiries_conversion_names';

	/**
	 * Route keys and their default Google Ads conversion names.
	 *
	 * @return array
	 */
	public static function sources() {
		return array(
			'get-in-touch' => __( 'Get in touch', 'kate-and-toms-get-in-touch' ),
			'enquire'      => __( 'Enquire', 'kate-and-toms-get-in-touch' ),
			'book-now'     => __( 'Book now', 'kate-and-toms-get-in-touch' ),
		);
	}

	/**
	 * Statuses staff can set.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array(
			'enquiry' => __( 'Enquiry', 'kate-and-toms-get-in-touch' ),
			'booked'  => __( 'Booked', 'kate-and-toms-get-in-touch' ),
			'lost'    => __( 'Lost', 'kate-and-toms-get-in-touch' ),
		);
	}

	/**
	 * Google Ads conversion action names, editable on the Export screen.
	 *
	 * One per form (route key => name). Bookings are recorded in the Enquiries
	 * screen for the team's own use and aren't uploaded to Google Ads.
	 *
	 * @return array
	 */
	public static function conversion_names() {
		$defaults = self::sources();
		$saved    = get_option( self::NAMES_OPTION, array() );

		return wp_parse_args( is_array( $saved ) ? array_filter( $saved ) : array(), $defaults );
	}

	/**
	 * Full table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'kt_enquiries';
	}

	/**
	 * Create or upgrade the table when the stored version is behind.
	 *
	 * Runs on plugins_loaded because git deploys don't trigger the activation hook.
	 */
	public static function maybe_install() {
		if ( get_option( self::DB_VERSION_OPTION ) === self::DB_VERSION ) {
			return;
		}

		global $wpdb;
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			source varchar(20) NOT NULL,
			ipro_enquiry_id varchar(64) NOT NULL DEFAULT '',
			house_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			house_name varchar(255) NOT NULL DEFAULT '',
			first_name varchar(100) NOT NULL DEFAULT '',
			last_name varchar(100) NOT NULL DEFAULT '',
			email varchar(191) NOT NULL DEFAULT '',
			click_id_type varchar(10) NOT NULL DEFAULT '',
			click_id varchar(255) NOT NULL DEFAULT '',
			clicked_at datetime DEFAULT NULL,
			status varchar(10) NOT NULL DEFAULT 'enquiry',
			booking_value decimal(10,2) DEFAULT NULL,
			booked_at datetime DEFAULT NULL,
			notes text NULL,
			enquiry_exported_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY status (status),
			KEY ipro_enquiry_id (ipro_enquiry_id),
			KEY email (email)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * Make sure the daily purge is scheduled.
	 */
	public static function schedule_purge() {
		if ( ! wp_next_scheduled( self::PURGE_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::PURGE_HOOK );
		}
	}

	/**
	 * Delete enquiries older than the retention period (18 months, agreed with Andy).
	 */
	public static function purge() {
		global $wpdb;
		$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( '-' . self::RETENTION_MONTHS . ' months' ) );
		$table  = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) );
	}

	/**
	 * Record an enquiry. Hooked to 'kateandtoms_enquiry_submitted'.
	 *
	 * Fired by this plugin's Get in touch / Enquire handler and by kate-toms-core's
	 * Book now flow, with the raw form data from either form.
	 *
	 * @param array  $form    Form data (field names differ between forms).
	 * @param string $ipro_id iPro's enquiry Id ('' if iPro rejected it).
	 * @param string $source  Route key: get-in-touch, enquire or book-now.
	 */
	public static function record( $form, $ipro_id, $source ) {
		if ( ! array_key_exists( $source, self::sources() ) ) {
			return;
		}

		$form  = is_array( $form ) ? wp_unslash( $form ) : array();
		$click = Kate_And_Toms_Click_Ids::get_current();

		$house_post_id = absint( $form['post_id'] ?? 0 );
		$house_name    = $form['property_name'] ?? '';
		if ( '' === $house_name && $house_post_id ) {
			$house_name = get_the_title( $house_post_id );
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			self::table(),
			array(
				'created_at'      => current_time( 'mysql', true ),
				'source'          => $source,
				'ipro_enquiry_id' => mb_substr( sanitize_text_field( (string) $ipro_id ), 0, 64 ),
				'house_post_id'   => $house_post_id,
				'house_name'      => mb_substr( sanitize_text_field( $house_name ), 0, 255 ),
				'first_name'      => mb_substr( sanitize_text_field( $form['first-name'] ?? '' ), 0, 100 ),
				'last_name'       => mb_substr( sanitize_text_field( $form['last-name'] ?? '' ), 0, 100 ),
				'email'           => mb_substr( sanitize_email( $form['email-address'] ?? ( $form['email'] ?? '' ) ), 0, 191 ),
				'click_id_type'   => $click ? $click['type'] : '',
				'click_id'        => $click ? $click['id'] : '',
				'clicked_at'      => $click ? $click['clicked_at'] : null,
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * A single enquiry.
	 *
	 * @param int $id Row id.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
	}

	/**
	 * Save staff changes (status, booking value, booked date, notes).
	 *
	 * @param int   $id     Row id.
	 * @param array $fields Already sanitised values.
	 */
	public static function update( $id, $fields ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( self::table(), $fields, array( 'id' => (int) $id ) );
	}

	/**
	 * Build the WHERE clause shared by the list screen.
	 *
	 * @param array $filters source, status, has_click (yes|no), from, to (Y-m-d, UK dates), s.
	 * @return string Prepared SQL fragment starting with WHERE.
	 */
	public static function where( $filters ) {
		global $wpdb;
		$where = array( '1=1' );

		if ( ! empty( $filters['source'] ) && array_key_exists( $filters['source'], self::sources() ) ) {
			$where[] = $wpdb->prepare( 'source = %s', $filters['source'] );
		}
		if ( ! empty( $filters['status'] ) && array_key_exists( $filters['status'], self::statuses() ) ) {
			$where[] = $wpdb->prepare( 'status = %s', $filters['status'] );
		}
		if ( ! empty( $filters['has_click'] ) ) {
			$where[] = 'yes' === $filters['has_click'] ? "click_id <> ''" : "click_id = ''";
		}
		$from = empty( $filters['from'] ) ? '' : self::uk_date_to_utc( $filters['from'], '00:00:00' );
		$to   = empty( $filters['to'] ) ? '' : self::uk_date_to_utc( $filters['to'], '23:59:59' );
		if ( $from ) {
			$where[] = $wpdb->prepare( 'created_at >= %s', $from );
		}
		if ( $to ) {
			$where[] = $wpdb->prepare( 'created_at <= %s', $to );
		}
		if ( ! empty( $filters['s'] ) ) {
			$like    = '%' . $wpdb->esc_like( $filters['s'] ) . '%';
			$where[] = $wpdb->prepare(
				'(email LIKE %s OR ipro_enquiry_id LIKE %s OR first_name LIKE %s OR last_name LIKE %s OR house_name LIKE %s)',
				$like,
				$like,
				$like,
				$like,
				$like
			);
		}

		return 'WHERE ' . implode( ' AND ', $where );
	}

	/**
	 * Every enquiry matching the list filters, newest first, for the team's CSV.
	 *
	 * @param array $filters Same keys as where().
	 * @return array[]
	 */
	public static function all( $filters ) {
		global $wpdb;
		$table = self::table();
		$where = self::where( $filters );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is built with prepare() in where().
		return $wpdb->get_results( "SELECT * FROM {$table} {$where} ORDER BY created_at DESC, id DESC", ARRAY_A );
	}

	/**
	 * Share of enquiries with a click ID, per route, over the last N days.
	 *
	 * @param int $days Window in days.
	 * @return array source => { total, with_click }
	 */
	public static function coverage( $days ) {
		global $wpdb;
		$table = self::table();
		$since = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT source, COUNT(*) AS total, SUM(click_id <> '') AS with_click FROM {$table} WHERE created_at >= %s GROUP BY source",
				$since
			),
			ARRAY_A
		);

		$out = array();
		foreach ( $rows as $row ) {
			$out[ $row['source'] ] = array(
				'total'      => (int) $row['total'],
				'with_click' => (int) $row['with_click'],
			);
		}
		return $out;
	}

	/**
	 * Rows for a Google Ads offline conversion upload.
	 *
	 * One row per enquiry that came from an ad, timed at the enquiry and named
	 * after the form it came through. An enquiry already marked booked with a
	 * booking value carries that value. Rows Google would reject (conversion
	 * before the click, or more than 90 days after it) are returned in 'skipped'.
	 *
	 * @param string $from          UK date Y-m-d or ''.
	 * @param string $to            UK date Y-m-d or ''.
	 * @param bool   $only_new      Skip rows already exported.
	 * @return array { rows: array, ids: int[], skipped: int }
	 */
	public static function conversion_rows( $from, $to, $only_new ) {
		global $wpdb;
		$table    = self::table();
		$time_col = 'created_at';

		$where = array( "click_id <> ''" );
		if ( $only_new ) {
			$where[] = 'enquiry_exported_at IS NULL';
		}
		$from = $from ? self::uk_date_to_utc( $from, '00:00:00' ) : '';
		$to   = $to ? self::uk_date_to_utc( $to, '23:59:59' ) : '';
		if ( $from ) {
			$where[] = $wpdb->prepare( "{$time_col} >= %s", $from ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		if ( $to ) {
			$where[] = $wpdb->prepare( "{$time_col} <= %s", $to ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$records = $wpdb->get_results( "SELECT * FROM {$table} WHERE " . implode( ' AND ', $where ) . " ORDER BY {$time_col} ASC", ARRAY_A );

		$names   = self::conversion_names();
		$rows    = array();
		$ids     = array();
		$skipped = 0;

		foreach ( $records as $record ) {
			$converted = strtotime( $record[ $time_col ] . ' UTC' );
			$clicked   = strtotime( $record['clicked_at'] . ' UTC' );
			if ( $converted < $clicked || $converted - $clicked > 90 * DAY_IN_SECONDS ) {
				++$skipped;
				continue;
			}

			$rows[] = array(
				'Google Click ID'     => 'gclid' === $record['click_id_type'] ? $record['click_id'] : '',
				'GBRAID'              => 'gbraid' === $record['click_id_type'] ? $record['click_id'] : '',
				'WBRAID'              => 'wbraid' === $record['click_id_type'] ? $record['click_id'] : '',
				'Conversion Name'     => $names[ $record['source'] ],
				'Conversion Time'     => self::google_time( $record[ $time_col ] ),
				'Conversion Value'    => ( 'booked' === $record['status'] && null !== $record['booking_value'] ) ? number_format( (float) $record['booking_value'], 2, '.', '' ) : '',
				'Conversion Currency' => 'GBP',
				'Order ID'            => '' !== $record['ipro_enquiry_id'] ? $record['ipro_enquiry_id'] : 'KT' . $record['id'],
				// Click IDs are only stored after advertisement consent.
				'Ad User Data'        => 'Granted',
				'Ad Personalization'  => 'Granted',
			);
			$ids[]  = (int) $record['id'];
		}

		return array(
			'rows'    => $rows,
			'ids'     => $ids,
			'skipped' => $skipped,
		);
	}

	/**
	 * Mark rows as exported.
	 *
	 * @param int[] $ids Row ids.
	 */
	public static function mark_exported( $ids ) {
		if ( empty( $ids ) ) {
			return;
		}
		global $wpdb;
		$table        = self::table();
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET enquiry_exported_at = %s WHERE id IN ({$placeholders})", array_merge( array( current_time( 'mysql', true ) ), $ids ) ) );
	}

	/**
	 * UTC datetime → Google's 'yyyy-mm-dd hh:mm:ss+hh:mm' in UK time (handles GMT/BST).
	 *
	 * @param string $utc UTC 'Y-m-d H:i:s'.
	 * @return string
	 */
	public static function google_time( $utc ) {
		$date = new DateTime( $utc, new DateTimeZone( 'UTC' ) );
		$date->setTimezone( new DateTimeZone( 'Europe/London' ) );
		return $date->format( 'Y-m-d H:i:sP' );
	}

	/**
	 * UTC datetime → UK time for display.
	 *
	 * @param string|null $utc    UTC 'Y-m-d H:i:s'.
	 * @param string      $format PHP date format.
	 * @return string
	 */
	public static function uk_time( $utc, $format = 'j M Y, H:i' ) {
		if ( empty( $utc ) ) {
			return '';
		}
		$date = new DateTime( $utc, new DateTimeZone( 'UTC' ) );
		$date->setTimezone( new DateTimeZone( 'Europe/London' ) );
		return $date->format( $format );
	}

	/**
	 * UK local date (and time) → UTC 'Y-m-d H:i:s'. Returns '' for invalid input.
	 *
	 * @param string $date Y-m-d, or Y-m-d\TH:i from a datetime-local input.
	 * @param string $time Time to use when $date has none.
	 * @return string
	 */
	public static function uk_date_to_utc( $date, $time = '00:00:00' ) {
		$value = str_replace( 'T', ' ', (string) $date );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			$value .= ' ' . $time;
		} elseif ( preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value ) ) {
			$value .= ':00';
		}
		$parsed = DateTime::createFromFormat( 'Y-m-d H:i:s', $value, new DateTimeZone( 'Europe/London' ) );
		if ( ! $parsed ) {
			return '';
		}
		$parsed->setTimezone( new DateTimeZone( 'UTC' ) );
		return $parsed->format( 'Y-m-d H:i:s' );
	}
}
