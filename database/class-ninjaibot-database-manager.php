<?php
/**
 * Database manager.
 *
 * @package Botshido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles database tables and defaults.
 */
class NinjaiBot_Database_Manager {

	/**
	 * Return the chatbot table name.
	 *
	 * @return string
	 */
	public function get_chatbots_table_name() {
		global $wpdb;

		return $wpdb->prefix . 'ninjaibot_chatbots';
	}

	/**
	 * Create plugin tables.
	 *
	 * @return void
	 */
	public function create_tables() {
		global $wpdb;

		$table_name      = $this->get_chatbots_table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(255) NOT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			configuration_json LONGTEXT NULL,
			api_settings_json LONGTEXT NULL,
			ui_settings_json LONGTEXT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Seed minimal default options.
	 *
	 * @return void
	 */
	public function set_default_options() {
		add_option( 'ninjaibot_version', NINJAIBOT_VERSION );
	}
}
