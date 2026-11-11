<?php
/**
 * Plugin activator.
 *
 * @package Botshido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles plugin activation tasks.
 */
class NinjaiBot_Activator {

	/**
	 * Run activation logic.
	 *
	 * @param bool $network_wide True when network-activated on multisite.
	 * @return void
	 */
	public static function activate( $network_wide = false ) {
		if ( $network_wide && is_multisite() ) {
			// Tables, options and cron are per-site: run the full routine on
			// every existing site, not just the network-admin one.
			$site_ids = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::activate_single_site();
				restore_current_blog();
			}
			return;
		}

		self::activate_single_site();
	}

	/**
	 * Run activation logic for the current site.
	 *
	 * @return void
	 */
	public static function activate_single_site() {
		$database_manager = new NinjaiBot_Database_Manager();
		$chatbot_manager  = new NinjaiBot_Chatbot_Manager( $database_manager );

		$database_manager->create_tables();
		$database_manager->set_default_options();
		$chatbot_manager->maybe_seed_default_chatbot();

		if ( function_exists( 'ninjaibot_create_table' ) ) {
			ninjaibot_create_table();
		}
		if ( function_exists( 'ninjaibot_create_knowledge_tables' ) ) {
			ninjaibot_create_knowledge_tables();
		}
		if ( function_exists( 'ninjaibot_create_analytics_table' ) ) {
			ninjaibot_create_analytics_table();
		}
		if ( function_exists( 'ninjaibot_maybe_add_chatbot_storage_columns' ) ) {
			ninjaibot_maybe_add_chatbot_storage_columns();
		}

		if ( ! wp_next_scheduled( 'ninjaibot_cleanup_event' ) ) {
			wp_schedule_event( time(), 'daily', 'ninjaibot_cleanup_event' );
		}

		$kb_queue_state = get_option( 'ninjaibot_kb_reindex_queue', array() );
		if (
			is_array( $kb_queue_state )
			&& ! wp_next_scheduled( 'ninjaibot_process_kb_reindex_queue' )
			&& (
				! empty( $kb_queue_state['jobs'] )
				|| ! empty( $kb_queue_state['current_job'] )
				|| ! empty( $kb_queue_state['failed_job'] )
			)
		) {
			wp_schedule_single_event( time() + 15, 'ninjaibot_process_kb_reindex_queue' );
		}

		add_option( 'custom_ai_chatbot_bot_avatar', NINJAIBOT_PLUGIN_URL . 'assets/public/images/bot-avatar.webp' );
		add_option( 'custom_ai_chatbot_user_avatar', NINJAIBOT_PLUGIN_URL . 'assets/public/images/user-avatar.webp' );
		add_option( 'custom_ai_chatbot_side_avatar', NINJAIBOT_PLUGIN_URL . 'assets/public/images/side-avatar.webp' );
		add_option( 'custom_ai_chatbot_side_avatar_enabled', 1 );
		add_option( 'custom_ai_chatbot_fab_icon', NINJAIBOT_PLUGIN_URL . 'assets/public/images/bot-bubble.webp' );
		add_option( 'custom_ai_chatbot_topbar_icon', NINJAIBOT_PLUGIN_URL . 'assets/public/images/chat-icon.webp' );
		add_option( 'custom_ai_chatbot_notification_sound', NINJAIBOT_PLUGIN_URL . 'assets/public/sounds/notification.mp3' );
		add_option( 'custom_ai_chatbot_delete_after_days', 90 );
		add_option( 'custom_ai_chatbot_analytics_retention_days', 180 );
		update_option( 'ninjaibot_db_version', NINJAIBOT_DB_VERSION );
		update_option( 'ninjaibot_analytics_privacy_migrated', NINJAIBOT_DB_VERSION );
	}
}
