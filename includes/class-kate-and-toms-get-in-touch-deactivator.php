<?php

/**
 * Fired during plugin deactivation
 *
 * @link       https://elliottrichmond.co.uk
 * @since      1.0.0
 *
 * @package    Kate_And_Toms_Get_In_Touch
 * @subpackage Kate_And_Toms_Get_In_Touch/includes
 */

/**
 * Fired during plugin deactivation.
 *
 * This class defines all code necessary to run during the plugin's deactivation.
 *
 * @since      1.0.0
 * @package    Kate_And_Toms_Get_In_Touch
 * @subpackage Kate_And_Toms_Get_In_Touch/includes
 * @author     Elliott Richmond <elliott@squareonemd.co.uk>
 */
class Kate_And_Toms_Get_In_Touch_Deactivator {

	/**
	 * Short Description. (use period)
	 *
	 * Long Description.
	 *
	 * @since    1.0.0
	 */
	public static function deactivate() {

		// Stop the enquiries retention purge (#517). Data is kept.
		wp_clear_scheduled_hook( 'kt_enquiries_purge' );

	}

}
