<?php
/**
 * Chatbot storage.
 *
 * @package Botshido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles chatbot persistence.
 */
class NinjaiBot_Chatbot_Storage {

	/**
	 * Database manager.
	 *
	 * @var NinjaiBot_Database_Manager
	 */
	protected $database_manager;

	/**
	 * Per-request memoization: a single chat request resolves the same
	 * chatbot 2-3 times (config resolver, KB helpers, embedding service),
	 * each resolution previously costing a fresh SHOW TABLES + SELECT.
	 *
	 * @var bool|null
	 */
	protected $table_exists_cache = null;

	/**
	 * Per-request model cache, id => NinjaiBot_Chatbot_Model|null.
	 *
	 * @var array<int, NinjaiBot_Chatbot_Model|null>
	 */
	protected $model_cache = array();

	/**
	 * Per-request list cache, keyed by the active_only flag.
	 *
	 * @var array<string, array<int, NinjaiBot_Chatbot_Model>>
	 */
	protected $list_cache = array();

	/**
	 * Constructor.
	 *
	 * @param NinjaiBot_Database_Manager $database_manager Database manager.
	 */
	public function __construct( NinjaiBot_Database_Manager $database_manager ) {
		$this->database_manager = $database_manager;
	}

	/**
	 * Drop all per-request caches after any write.
	 *
	 * @return void
	 */
	protected function flush_request_cache() {
		$this->model_cache = array();
		$this->list_cache  = array();
	}

	/**
	 * Check whether the chatbots table exists before querying it.
	 *
	 * @return bool
	 */
	protected function table_exists() {
		global $wpdb;

		if ( null !== $this->table_exists_cache ) {
			return $this->table_exists_cache;
		}

		$table_name  = $this->database_manager->get_chatbots_table_name();
		$found_table = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) );

		// Only memoize a positive result: a missing table may be created
		// later in the same request (activation, upgrade routines).
		if ( $table_name === $found_table ) {
			$this->table_exists_cache = true;
			return true;
		}

		return false;
	}

	/**
	 * Return a chatbot by ID.
	 *
	 * @param int $chatbot_id Chatbot ID.
	 * @return NinjaiBot_Chatbot_Model|null
	 */
	public function get_by_id( $chatbot_id ) {
		global $wpdb;

		$chatbot_id = (int) $chatbot_id;
		if ( $chatbot_id <= 0 || ! $this->table_exists() ) {
			return null;
		}

		if ( array_key_exists( $chatbot_id, $this->model_cache ) ) {
			return $this->model_cache[ $chatbot_id ];
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
				'SELECT * FROM ' . $this->database_manager->get_chatbots_table_name() . ' WHERE id = %d LIMIT 1',
				$chatbot_id
			),
			ARRAY_A
		);

		$model = ( empty( $row ) || ! is_array( $row ) ) ? null : NinjaiBot_Chatbot_Model::from_array( $row );

		$this->model_cache[ $chatbot_id ] = $model;

		return $model;
	}

	/**
	 * Return all chatbots.
	 *
	 * @param bool $active_only Restrict to active chatbots.
	 * @return array<int, NinjaiBot_Chatbot_Model>
	 */
	public function get_all( $active_only = false ) {
		global $wpdb;

		if ( ! $this->table_exists() ) {
			return array();
		}

		$cache_key = $active_only ? 'active' : 'all';
		if ( isset( $this->list_cache[ $cache_key ] ) ) {
			return $this->list_cache[ $cache_key ];
		}

		$table_name = $this->database_manager->get_chatbots_table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is hardcoded internally, not user input.
		$sql        = "SELECT * FROM {$table_name}";

		if ( $active_only ) {
			$sql .= " WHERE status = 'active'";
		}

		$sql .= ' ORDER BY id ASC';

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
		$rows = $wpdb->get_results( $sql, ARRAY_A );
		if ( empty( $rows ) || ! is_array( $rows ) ) {
			$this->list_cache[ $cache_key ] = array();
			return array();
		}

		$chatbots = array();
		foreach ( $rows as $row ) {
			$model      = NinjaiBot_Chatbot_Model::from_array( $row );
			$chatbots[] = $model;
			$this->model_cache[ (int) $model->get_id() ] = $model;
		}

		$this->list_cache[ $cache_key ] = $chatbots;

		return $chatbots;
	}

	/**
	 * Create a chatbot.
	 *
	 * @param array<string, mixed> $data Chatbot data.
	 * @return NinjaiBot_Chatbot_Model|null
	 */
	public function create( array $data ) {
		global $wpdb;

		if ( ! $this->table_exists() ) {
			return null;
		}

		$inserted = $wpdb->insert(
			$this->database_manager->get_chatbots_table_name(),
			array(
				'name'               => (string) $data['name'],
				'status'             => (string) $data['status'],
				'configuration_json' => wp_json_encode( $data['configuration'] ),
				'api_settings_json'  => wp_json_encode( $data['api_settings'] ),
				'ui_settings_json'   => wp_json_encode( $data['ui_settings'] ),
			),
			array( '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return null;
		}

		$this->flush_request_cache();

		return $this->get_by_id( (int) $wpdb->insert_id );
	}

	/**
	 * Update a chatbot.
	 *
	 * @param int                  $chatbot_id Chatbot ID.
	 * @param array<string, mixed> $data       Chatbot data.
	 * @return NinjaiBot_Chatbot_Model|null
	 */
	public function update( $chatbot_id, array $data ) {
		global $wpdb;

		if ( ! $this->table_exists() ) {
			return null;
		}

		$updated = $wpdb->update(
			$this->database_manager->get_chatbots_table_name(),
			array(
				'name'               => (string) $data['name'],
				'status'             => (string) $data['status'],
				'configuration_json' => wp_json_encode( $data['configuration'] ),
				'api_settings_json'  => wp_json_encode( $data['api_settings'] ),
				'ui_settings_json'   => wp_json_encode( $data['ui_settings'] ),
				'updated_at'         => current_time( 'mysql' ),
			),
			array(
				'id' => (int) $chatbot_id,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			return null;
		}

		$this->flush_request_cache();

		return $this->get_by_id( $chatbot_id );
	}

	/**
	 * Delete a chatbot.
	 *
	 * @param int $chatbot_id Chatbot ID.
	 * @return bool
	 */
	public function delete( $chatbot_id ) {
		global $wpdb;

		$chatbot_id = (int) $chatbot_id;

		if ( $chatbot_id <= 0 || ! $this->table_exists() ) {
			return false;
		}

		if ( function_exists( 'ninjaibot_delete_chatbot_related_data' ) ) {
			ninjaibot_delete_chatbot_related_data( $chatbot_id );
		}

		$deleted = $wpdb->delete(
			$this->database_manager->get_chatbots_table_name(),
			array(
				'id' => $chatbot_id,
			),
			array( '%d' )
		);

		$this->flush_request_cache();

		return false !== $deleted;
	}

	/**
	 * Return the first active chatbot.
	 *
	 * @return NinjaiBot_Chatbot_Model|null
	 */
	public function get_default() {
		$chatbots = $this->get_all( true );

		if ( empty( $chatbots ) ) {
			return null;
		}

		return $chatbots[0];
	}

	/**
	 * Create a default chatbot if the table is empty.
	 *
	 * @return void
	 */
	public function maybe_seed_default_chatbot() {
		global $wpdb;

		$table_name = $this->database_manager->get_chatbots_table_name();
		if ( ! $this->table_exists() ) {
			return;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is hardcoded internally, not user input.
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table_name}" );

		if ( $count > 0 ) {
			return;
		}

		$wpdb->insert(
			$table_name,
			array(
				'name'               => __( 'Default Chatbot', 'botshido' ),
				'status'             => 'active',
				'configuration_json' => wp_json_encode(
					array(
						// Hidden until the owner publishes it (setup wizard final
						// step or Settings > Display): a fresh install has no API
						// key, so a visible widget could not answer visitors.
						'enabled'           => false,
						'delete_after_days' => 90,
					)
				),
				'api_settings_json'  => wp_json_encode(
					array(
						'provider' => 'openai',
					)
				),
				'ui_settings_json'   => wp_json_encode(
					array(
						'title' => 'Chatbot',
						'opening_message_1' => ninjaibot_default_opening_message(),
						'opening_message_2' => '',
						'opening_message_3' => '',
					)
				),
			),
			array( '%s', '%s', '%s', '%s', '%s' )
		);

		$this->flush_request_cache();
	}
}
