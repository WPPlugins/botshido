<?php
/**
 * Plugin deactivator.
 *
 * @package Botshido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles plugin deactivation tasks.
 */
class NinjaiBot_Deactivator {

	/**
	 * Run deactivation logic.
	 *
	 * @param bool $network_wide True when network-deactivated on multisite.
	 * @return void
	 */
	public static function deactivate( $network_wide = false ) {
		if ( $network_wide && is_multisite() ) {
			$site_ids = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::deactivate_single_site();
				restore_current_blog();
			}
			return;
		}

		self::deactivate_single_site();
	}

	/**
	 * Clear this site's scheduled events.
	 *
	 * @return void
	 */
	public static function deactivate_single_site() {
		wp_clear_scheduled_hook( 'ninjaibot_expire_pending_handoffs' );
		wp_clear_scheduled_hook( 'ninjaibot_cleanup_event' );
		wp_clear_scheduled_hook( 'ninjaibot_process_kb_reindex_queue' );
	}
}
