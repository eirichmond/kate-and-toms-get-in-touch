<?php
/**
 * Reads the Google Ads click ID cookie set by public/js/kate-and-toms-click-ids.js (#517).
 *
 * @package    Kate_And_Toms_Get_In_Touch
 * @subpackage Kate_And_Toms_Get_In_Touch/includes
 */

/**
 * Server-side access to the visitor's stored click ID.
 */
class Kate_And_Toms_Click_Ids {

	const COOKIE   = 'kt_click_ids';
	const MAX_DAYS = 90;
	const TYPES    = array( 'gclid', 'gbraid', 'wbraid' );

	/**
	 * The click ID sent with the current request, validated.
	 *
	 * The cookie only exists if the visitor accepted advertisement cookies, so
	 * consent has already been checked by the time it reaches us.
	 *
	 * @return array|null { type: string, id: string, clicked_at: string (UTC Y-m-d H:i:s) } or null.
	 */
	public static function get_current() {
		if ( empty( $_COOKIE[ self::COOKIE ] ) ) {
			return null;
		}

		$raw    = wp_unslash( $_COOKIE[ self::COOKIE ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated field by field below.
		$record = json_decode( $raw, true );

		if ( ! is_array( $record ) || ! isset( $record['t'], $record['v'], $record['ts'] ) ) {
			return null;
		}

		$type = (string) $record['t'];
		$id   = (string) $record['v'];
		$ts   = (int) $record['ts'];

		if ( ! in_array( $type, self::TYPES, true ) ) {
			return null;
		}
		if ( ! preg_match( '/^[A-Za-z0-9_\-.]{1,255}$/', $id ) ) {
			return null;
		}
		// Reject expired or future-dated records (allow a little clock skew).
		$now = time();
		if ( $ts < $now - ( self::MAX_DAYS * DAY_IN_SECONDS ) || $ts > $now + HOUR_IN_SECONDS ) {
			return null;
		}

		return array(
			'type'       => $type,
			'id'         => $id,
			'clicked_at' => gmdate( 'Y-m-d H:i:s', min( $ts, $now ) ),
		);
	}

	/**
	 * Line appended to the iPro enquiry comments so staff can see the click there too.
	 *
	 * Hooked to the 'kateandtoms_enquiry_comments' filter.
	 *
	 * @param string $comments The comments being sent to iPro.
	 * @return string
	 */
	public static function append_to_comments( $comments ) {
		$click = self::get_current();
		if ( null === $click ) {
			return $comments;
		}

		return $comments . sprintf( 'Google Ads click: %1$s %2$s', $click['type'], $click['id'] ) . "\r\n\r\n";
	}
}
