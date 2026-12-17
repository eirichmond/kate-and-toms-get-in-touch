/**
 * Google Ads click ID capture (#517).
 *
 * When a visitor lands from a Google ad, save the click ID (gclid, gbraid or
 * wbraid) in a first-party cookie for 90 days so it can be attached to any
 * enquiry they send later. The PHP side reads the cookie when a form is
 * submitted, so no hidden form fields are needed.
 *
 * Rules (from Andy's brief):
 * - Only stored when the visitor has accepted CookieYes "advertisement" cookies.
 * - A new ad click replaces the stored ID; visits without a click ID leave it alone.
 * - One ID per record, preferring gclid, then gbraid, then wbraid.
 * - Withdrawing advertisement consent deletes the cookie.
 */
( function () {
	'use strict';

	var COOKIE = 'kt_click_ids';
	var MAX_AGE = 90 * 24 * 60 * 60;
	var VALID = /^[A-Za-z0-9_\-.]{1,255}$/;

	function clickFromUrl() {
		var params;
		try {
			params = new URLSearchParams( window.location.search );
		} catch ( e ) {
			return null;
		}
		var types = [ 'gclid', 'gbraid', 'wbraid' ];
		for ( var i = 0; i < types.length; i++ ) {
			var value = params.get( types[ i ] );
			if ( value && VALID.test( value ) ) {
				return { t: types[ i ], v: value, ts: Math.floor( Date.now() / 1000 ) };
			}
		}
		return null;
	}

	function hasAdConsent() {
		try {
			return typeof window.getCkyConsent === 'function' &&
				true === window.getCkyConsent().categories.advertisement;
		} catch ( e ) {
			return false;
		}
	}

	function cookieAttrs() {
		return '; path=/; SameSite=Lax' + ( 'https:' === window.location.protocol ? '; Secure' : '' );
	}

	function writeCookie( record ) {
		document.cookie = COOKIE + '=' + encodeURIComponent( JSON.stringify( record ) ) +
			'; max-age=' + MAX_AGE + cookieAttrs();
	}

	function deleteCookie() {
		document.cookie = COOKIE + '=; max-age=0' + cookieAttrs();
	}

	// Held in memory only, never in storage, until consent is known.
	var pending = clickFromUrl();

	function captureIfAllowed() {
		if ( pending && hasAdConsent() ) {
			writeCookie( pending );
			pending = null;
		}
	}

	// CookieYes loads asynchronously, so check now and again once it is ready.
	captureIfAllowed();
	document.addEventListener( 'cookieyes_banner_load', captureIfAllowed );
	window.addEventListener( 'load', captureIfAllowed );

	document.addEventListener( 'cookieyes_consent_update', function ( event ) {
		var detail = ( event && event.detail ) || {};
		var rejected = detail.rejected || [];
		if ( rejected.indexOf( 'advertisement' ) !== -1 ) {
			deleteCookie();
			pending = null;
			return;
		}
		captureIfAllowed();
	} );
}() );
