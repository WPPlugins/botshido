<?php
/**
 * Cleanup and retention service.
 *
 * @package Botshido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles conversation and analytics retention cleanup.
 */
class NinjaiBot_Cleanup_Service {

	/**
	 * Cleanup old conversation records according to retention settings.
	 *
	 * @return void
	 */
	public function cleanup_old_conversations() {
		global $wpdb;

		$table_name          = $wpdb->prefix . 'ninjaibot_conversations';
		$table_has_chatbot_id = function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $table_name, 'chatbot_id' );

		if ( ! function_exists( 'ninjaibot_table_exists' ) || ! ninjaibot_table_exists( $table_name ) ) {
			return;
		}

		$retention_config = ninjaibot_get_conversation_retention_configuration();
		$default_days     = isset( $retention_config['default_days'] ) ? max( 1, absint( $retention_config['default_days'] ) ) : 90;
		$grouped_ids      = isset( $retention_config['grouped_ids'] ) && is_array( $retention_config['grouped_ids'] ) ? $retention_config['grouped_ids'] : array();
		$known_chatbot_ids = isset( $retention_config['known_chatbot_ids'] ) && is_array( $retention_config['known_chatbot_ids'] ) ? array_values( array_filter( array_map( 'absint', $retention_config['known_chatbot_ids'] ) ) ) : array();

		// Rows are written with current_time( 'mysql' ) (site-local clock), so
		// cutoffs must be computed on the same clock or the retention window
		// shifts by the site's UTC offset.
		if ( ! $table_has_chatbot_id ) {
			$date_limit = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - $default_days * DAY_IN_SECONDS );
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM $table_name WHERE last_interaction < %s",
					$date_limit
				)
			);
			return;
		}

		foreach ( $grouped_ids as $delete_after_days => $chatbot_ids ) {
			$chatbot_ids = array_values( array_filter( array_map( 'absint', (array) $chatbot_ids ) ) );
			if ( empty( $chatbot_ids ) ) {
				continue;
			}

			$date_limit   = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - max( 1, absint( $delete_after_days ) ) * DAY_IN_SECONDS );
			$placeholders = implode( ',', array_fill( 0, count( $chatbot_ids ), '%d' ) );
			$query        = "DELETE FROM $table_name WHERE chatbot_id IN ($placeholders) AND last_interaction < %s";
			$values       = array_merge( $chatbot_ids, array( $date_limit ) );

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
			$wpdb->query( $wpdb->prepare( $query, $values ) );
		}

		$default_date_limit = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - $default_days * DAY_IN_SECONDS );

		if ( ! empty( $known_chatbot_ids ) ) {
			$placeholders = implode( ',', array_fill( 0, count( $known_chatbot_ids ), '%d' ) );
			$query        = "DELETE FROM $table_name WHERE ( chatbot_id IS NULL OR chatbot_id = 0 OR chatbot_id NOT IN ($placeholders) ) AND last_interaction < %s";
			$values       = array_merge( $known_chatbot_ids, array( $default_date_limit ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
			$wpdb->query( $wpdb->prepare( $query, $values ) );
			return;
		}

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM $table_name WHERE last_interaction < %s",
				$default_date_limit
			)
		);
	}

	/**
	 * Cleanup old analytics events according to retention settings.
	 *
	 * @return void
	 */
	public function cleanup_old_analytics_events() {
		global $wpdb;

		$table_name     = $wpdb->prefix . 'ninjaibot_analytics_events';
		$retention_days = absint( get_option( 'custom_ai_chatbot_analytics_retention_days', 180 ) );
		if ( $retention_days < 7 ) {
			$retention_days = 7;
		}

		// Same clock rule as cleanup_old_conversations(): created_at is written
		// with current_time( 'mysql' ).
		$date_limit = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - $retention_days * DAY_IN_SECONDS );

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM $table_name WHERE created_at < %s",
				$date_limit
			)
		);
	}

	/**
	 * Delete expired rate-limit counters from wp_options.
	 *
	 * ninjaibot_is_rate_limited() only deletes a counter when the same IP
	 * comes back after its window has elapsed, so one-off visitors leave
	 * their ninjaibot_rl_* option pairs behind permanently. This sweep
	 * removes every pair whose expiry marker has passed, plus counters left
	 * without a marker. Deleting a counter mid-window at worst restarts that
	 * IP's window (fail-open), same as the limiter's own reset path.
	 *
	 * @return void
	 */
	public function cleanup_expired_rate_limits() {
		global $wpdb;

		$now          = time();
		$counter_like = $wpdb->esc_like( 'ninjaibot_rl_' ) . '%';
		$expiry_like  = $wpdb->esc_like( 'ninjaibot_rl_' ) . '%' . $wpdb->esc_like( '_exp' );

		// Counters whose expiry marker has passed.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE c FROM {$wpdb->options} c
				 INNER JOIN {$wpdb->options} e ON e.option_name = CONCAT( c.option_name, '_exp' )
				 WHERE c.option_name LIKE %s AND c.option_name NOT LIKE %s AND e.option_value + 0 < %d",
				$counter_like,
				$expiry_like,
				$now
			)
		);

		// Expired expiry markers.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value + 0 < %d",
				$expiry_like,
				$now
			)
		);

		// Counters orphaned without a marker (request interrupted between the
		// counter INSERT and the expiry add_option).
		$wpdb->query(
			$wpdb->prepare(
				"DELETE c FROM {$wpdb->options} c
				 LEFT JOIN {$wpdb->options} e ON e.option_name = CONCAT( c.option_name, '_exp' )
				 WHERE c.option_name LIKE %s AND c.option_name NOT LIKE %s AND e.option_id IS NULL",
				$counter_like,
				$expiry_like
			)
		);
	}
}
