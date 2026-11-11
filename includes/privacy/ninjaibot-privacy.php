<?php
/**
 * Privacy tools integration.
 *
 * @package Botshido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register plugin exporters.
 *
 * @param array<string, array<string, mixed>> $exporters Registered exporters.
 * @return array<string, array<string, mixed>>
 */
function ninjaibot_register_privacy_exporters( $exporters ) {
	$exporters['ninjaibot-conversations'] = array(
		'exporter_friendly_name' => __( 'Botshido Conversations', 'botshido' ),
		'callback'               => 'ninjaibot_privacy_export_conversations',
	);

	$exporters['botshido-analytics'] = array(
		'exporter_friendly_name' => __( 'Botshido Analytics', 'botshido' ),
		'callback'               => 'ninjaibot_privacy_export_analytics',
	);

	return $exporters;
}
add_filter( 'wp_privacy_personal_data_exporters', 'ninjaibot_register_privacy_exporters' );

/**
 * Register plugin erasers.
 *
 * @param array<string, array<string, mixed>> $erasers Registered erasers.
 * @return array<string, array<string, mixed>>
 */
function ninjaibot_register_privacy_erasers( $erasers ) {
	$erasers['ninjaibot-conversations'] = array(
		'eraser_friendly_name' => __( 'Botshido Conversations', 'botshido' ),
		'callback'             => 'ninjaibot_privacy_erase_conversations',
	);

	$erasers['botshido-analytics'] = array(
		'eraser_friendly_name' => __( 'Botshido Analytics', 'botshido' ),
		'callback'             => 'ninjaibot_privacy_erase_analytics',
	);

	return $erasers;
}
add_filter( 'wp_privacy_personal_data_erasers', 'ninjaibot_register_privacy_erasers' );

/**
 * Add privacy policy guidance.
 *
 * @return void
 */
function ninjaibot_add_privacy_policy_content() {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}

	$content  = '<p>' . esc_html__( 'Botshido can store chatbot conversations, session identifiers, and usage analytics to provide chat responses and measure feature usage.', 'botshido' ) . '</p>';
	$content .= '<p>' . esc_html__( 'If lead collection is enabled, the plugin can also send contact details and related conversation references to site administrators and approved webhook destinations.', 'botshido' ) . '</p>';
	$content .= '<p>' . esc_html__( 'When a visitor enters their email address in a chatbot lead form or guided flow, that conversation is linked to the address so it can be included in personal data export and erasure requests.', 'botshido' ) . '</p>';
	$content .= '<p>' . esc_html__( 'Chat prompts may be transmitted to configured third-party AI providers such as OpenAI, Mistral, Anthropic, or xAI to generate responses.', 'botshido' ) . '</p>';

	wp_add_privacy_policy_content( __( 'Botshido', 'botshido' ), wp_kses_post( $content ) );
}
add_action( 'admin_init', 'ninjaibot_add_privacy_policy_content' );

/**
 * Whether a plugin table exists.
 *
 * @param string $table_name Table name.
 * @return bool
 */
function ninjaibot_privacy_table_exists( $table_name ) {
	global $wpdb;

	$found_table = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) );

	return $table_name === $found_table;
}

/**
 * Normalize an email address the way ninjaibot_link_conversation_contact() stores it.
 *
 * @param string $email_address Email address.
 * @return string
 */
function ninjaibot_privacy_normalize_email( $email_address ) {
	return strtolower( sanitize_email( (string) $email_address ) );
}

/**
 * Whether the conversations table can hold verified contact links.
 *
 * Conversations are matched to a person only through contact_email, which is
 * written when the visitor types their address into a lead form or guided
 * flow from their own browser session. A mere mention of an address inside a
 * transcript is not proof of ownership and is never exported or erased
 * automatically (see ninjaibot_privacy_count_unlinked_mentions()).
 *
 * @param string $table_name Conversations table.
 * @return bool
 */
function ninjaibot_privacy_has_contact_links( $table_name ) {
	return ninjaibot_privacy_table_exists( $table_name )
		&& function_exists( 'ninjaibot_table_has_column' )
		&& ninjaibot_table_has_column( $table_name, 'contact_email' );
}

/**
 * Count conversations that mention the address but are not linked to it.
 *
 * These are left for manual review by the administrator.
 *
 * @param string $email_address Normalized email address.
 * @return int
 */
function ninjaibot_privacy_count_unlinked_mentions( $email_address ) {
	global $wpdb;

	$table_name = $wpdb->prefix . 'ninjaibot_conversations';
	if ( '' === $email_address || ! ninjaibot_privacy_table_exists( $table_name ) ) {
		return 0;
	}

	$like = '%' . $wpdb->esc_like( $email_address ) . '%';
	if ( ninjaibot_privacy_has_contact_links( $table_name ) ) {
		$sql = $wpdb->prepare( "SELECT COUNT(*) FROM {$table_name} WHERE conversation LIKE %s AND ( contact_email IS NULL OR contact_email <> %s )", $like, $email_address );
	} else {
		$sql = $wpdb->prepare( "SELECT COUNT(*) FROM {$table_name} WHERE conversation LIKE %s", $like );
	}

	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
	return (int) $wpdb->get_var( $sql );
}

/**
 * Return session IDs for conversations linked to the supplied email address.
 *
 * @param string $email_address Email address.
 * @return array<int, string>
 */
function ninjaibot_privacy_get_related_session_ids( $email_address ) {
	global $wpdb;

	$email_address = ninjaibot_privacy_normalize_email( $email_address );
	if ( '' === $email_address ) {
		return array();
	}

	$table_name = $wpdb->prefix . 'ninjaibot_conversations';
	if ( ! ninjaibot_privacy_has_contact_links( $table_name ) ) {
		return array();
	}

	$sql     = $wpdb->prepare( "SELECT DISTINCT session_id FROM {$table_name} WHERE contact_email = %s", $email_address );
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
	$results = $wpdb->get_col( $sql );

	if ( ! is_array( $results ) ) {
		return array();
	}

	return array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $results ) ) ) );
}

/**
 * Return raw and pseudonymous analytics session tokens related to the supplied email.
 *
 * @param string $email_address Email address.
 * @return array<int, string>
 */
function ninjaibot_privacy_get_related_analytics_session_ids( $email_address ) {
  $session_ids = ninjaibot_privacy_get_related_session_ids( $email_address );

  if ( empty( $session_ids ) ) {
    return array();
  }

  $analytics_ids = $session_ids;

  if ( function_exists( 'ninjaibot_anonymize_analytics_session_id' ) ) {
    foreach ( $session_ids as $session_id ) {
      $hashed = ninjaibot_anonymize_analytics_session_id( $session_id );
      if ( '' !== $hashed ) {
        $analytics_ids[] = $hashed;
      }
    }
  }

  return array_values( array_unique( array_filter( array_map( "sanitize_text_field", $analytics_ids ) ) ) );
}

/**
 * Delete the analytics events of one conversation session.
 *
 * Events are stored under the pseudonymous session token (older rows may
 * still hold the raw session ID), so both forms are removed.
 *
 * @param string $session_id Raw conversation session ID.
 * @return bool False on a database error.
 */
function ninjaibot_privacy_erase_session_analytics( $session_id ) {
	global $wpdb;

	$table_name = $wpdb->prefix . 'ninjaibot_analytics_events';
	if ( '' === $session_id || ! ninjaibot_privacy_table_exists( $table_name ) ) {
		return true;
	}

	$tokens = array( $session_id );
	if ( function_exists( 'ninjaibot_anonymize_analytics_session_id' ) ) {
		$hashed = ninjaibot_anonymize_analytics_session_id( $session_id );
		if ( '' !== $hashed ) {
			$tokens[] = $hashed;
		}
	}

	$placeholders = implode( ',', array_fill( 0, count( $tokens ), '%s' ) );
	$result       = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table_name} WHERE session_id IN ({$placeholders})", $tokens ) );

	return false !== $result;
}

/**
 * Export conversation data that references the supplied email address.
 *
 * @param string $email_address Email address.
 * @param int    $page          Page number.
 * @return array<string, mixed>
 */
function ninjaibot_privacy_export_conversations( $email_address, $page = 1 ) {
	global $wpdb;

	$email_address = ninjaibot_privacy_normalize_email( $email_address );
	$page          = max( 1, (int) $page );
	$number        = 50;
	$offset        = ( $page - 1 ) * $number;
	$table_name    = $wpdb->prefix . 'ninjaibot_conversations';

	// Only conversations explicitly linked to this address are exported:
	// transcripts that merely mention it may belong to someone else.
	if ( '' === $email_address || ! ninjaibot_privacy_has_contact_links( $table_name ) ) {
		return array(
			'data' => array(),
			'done' => true,
		);
	}

	$sql          = $wpdb->prepare(
		"SELECT chatbot_id, session_id, conversation, last_interaction FROM {$table_name} WHERE contact_email = %s ORDER BY last_interaction ASC LIMIT %d OFFSET %d",
		$email_address,
		$number,
		$offset
	);
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
	$rows         = $wpdb->get_results( $sql, ARRAY_A );
	$export_items = array();

	if ( is_array( $rows ) ) {
		foreach ( $rows as $row ) {
			$raw_conversation = isset( $row['conversation'] ) ? $row['conversation'] : '';
			$conversation = function_exists( 'ninjaibot_decode_conversation_string' )
				? ninjaibot_decode_conversation_string( $raw_conversation )
				: array();
			$messages     = array();

			if ( is_array( $conversation ) ) {
				foreach ( $conversation as $entry ) {
					if ( ! is_array( $entry ) ) {
						continue;
					}

					$messages[] = array(
						'role'    => isset( $entry['role'] ) ? sanitize_key( (string) $entry['role'] ) : '',
						'content' => isset( $entry['content'] ) ? sanitize_textarea_field( (string) $entry['content'] ) : '',
					);
				}
			}

			$export_items[] = array(
				'group_id'    => 'ninjaibot-conversations',
				'group_label' => __( 'Botshido Conversations', 'botshido' ),
				'item_id'     => 'conversation-' . md5( (string) $row['session_id'] . '|' . (string) $row['chatbot_id'] ),
				'data'        => array(
					array(
						'name'  => __( 'Chatbot ID', 'botshido' ),
						'value' => isset( $row['chatbot_id'] ) ? (string) absint( $row['chatbot_id'] ) : '0',
					),
					array(
						'name'  => __( 'Session ID', 'botshido' ),
						'value' => isset( $row['session_id'] ) ? sanitize_text_field( (string) $row['session_id'] ) : '',
					),
					array(
						'name'  => __( 'Last Interaction', 'botshido' ),
						'value' => isset( $row['last_interaction'] ) ? sanitize_text_field( (string) $row['last_interaction'] ) : '',
					),
					array(
						'name'  => __( 'Conversation', 'botshido' ),
						'value' => wp_json_encode( $messages, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
					),
				),
			);
		}
	}

	return array(
		'data' => $export_items,
		'done' => count( $export_items ) < $number,
	);
}

/**
 * Export analytics data related to conversations that reference the supplied email address.
 *
 * @param string $email_address Email address.
 * @param int    $page          Page number.
 * @return array<string, mixed>
 */
function ninjaibot_privacy_export_analytics( $email_address, $page = 1 ) {
	global $wpdb;

	$email_address = ninjaibot_privacy_normalize_email( $email_address );
	$page          = max( 1, (int) $page );
	$number        = 50;
	$offset        = ( $page - 1 ) * $number;
	$table_name    = $wpdb->prefix . 'ninjaibot_analytics_events';

	// An empty address would turn the LIKE filters below into '%%' and match
	// every visitor's events.
	if ( ! is_email( $email_address ) ) {
		return array(
			'data' => array(),
			'done' => true,
		);
	}

	$session_ids   = ninjaibot_privacy_get_related_analytics_session_ids( $email_address );
	$export_items  = array();
	$where_parts   = array(
		'page_url LIKE %s',
		'opener_text LIKE %s',
	);
	$params        = array(
		'%' . $wpdb->esc_like( $email_address ) . '%',
		'%' . $wpdb->esc_like( $email_address ) . '%',
	);

	if ( ! ninjaibot_privacy_table_exists( $table_name ) ) {
		return array(
			'data' => array(),
			'done' => true,
		);
	}

	if ( ! empty( $session_ids ) ) {
		$placeholders  = implode( ',', array_fill( 0, count( $session_ids ), '%s' ) );
		$where_parts[] = "session_id IN ({$placeholders})";
		$params        = array_merge( $params, $session_ids );
	}

	$sql      = "SELECT chatbot_id, session_id, event_name, variant, opener_slot, opener_hash, opener_text, page_url, created_at FROM {$table_name} WHERE " . implode( ' OR ', $where_parts ) . ' ORDER BY created_at ASC LIMIT %d OFFSET %d';
	$params[] = $number;
	$params[] = $offset;
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
	$rows     = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );

	if ( is_array( $rows ) ) {
		foreach ( $rows as $row ) {
			$export_items[] = array(
				'group_id'    => 'botshido-analytics',
				'group_label' => __( 'Botshido Analytics', 'botshido' ),
				'item_id'     => 'analytics-' . md5( wp_json_encode( $row ) ),
				'data'        => array(
					array(
						'name'  => __( 'Chatbot ID', 'botshido' ),
						'value' => isset( $row['chatbot_id'] ) ? (string) absint( $row['chatbot_id'] ) : '0',
					),
					array(
						'name'  => __( 'Analytics Session Token', 'botshido' ),
						'value' => isset( $row['session_id'] ) ? sanitize_text_field( (string) $row['session_id'] ) : '',
					),
					array(
						'name'  => __( 'Event', 'botshido' ),
						'value' => isset( $row['event_name'] ) ? sanitize_key( (string) $row['event_name'] ) : '',
					),
					array(
						'name'  => __( 'Variant', 'botshido' ),
						'value' => isset( $row['variant'] ) ? sanitize_text_field( (string) $row['variant'] ) : '',
					),
					array(
						'name'  => __( 'Opener Slot', 'botshido' ),
						'value' => isset( $row['opener_slot'] ) ? sanitize_text_field( (string) $row['opener_slot'] ) : '',
					),
					array(
						'name'  => __( 'Opener Hash', 'botshido' ),
						'value' => isset( $row['opener_hash'] ) ? sanitize_text_field( (string) $row['opener_hash'] ) : '',
					),
					array(
						'name'  => __( 'Opener Text', 'botshido' ),
						'value' => isset( $row['opener_text'] ) ? sanitize_text_field( (string) $row['opener_text'] ) : '',
					),
					array(
						'name'  => __( 'Page URL', 'botshido' ),
						'value' => isset( $row['page_url'] ) ? esc_url_raw( (string) $row['page_url'] ) : '',
					),
					array(
						'name'  => __( 'Created At', 'botshido' ),
						'value' => isset( $row['created_at'] ) ? sanitize_text_field( (string) $row['created_at'] ) : '',
					),
				),
			);
		}
	}

	return array(
		'data' => $export_items,
		'done' => count( $export_items ) < $number,
	);
}

/**
 * Erase conversation data that references the supplied email address.
 *
 * @param string $email_address Email address.
 * @param int    $page          Page number.
 * @return array<string, mixed>
 */
function ninjaibot_privacy_erase_conversations( $email_address, $page = 1 ) {
	global $wpdb;

	$email_address  = ninjaibot_privacy_normalize_email( $email_address );
	$page           = max( 1, (int) $page );
	$number         = 50;
	$table_name     = $wpdb->prefix . 'ninjaibot_conversations';
	$items_removed  = false;
	$items_retained = false;
	$messages       = array();

	if ( '' === $email_address || ! ninjaibot_privacy_table_exists( $table_name ) ) {
		return array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	// Only conversations explicitly linked to this address are erased;
	// transcripts that merely mention it are reported for manual review.
	$rows = array();
	if ( ninjaibot_privacy_has_contact_links( $table_name ) ) {
		// No OFFSET: matched rows are deleted below, so the next page must start
		// from the beginning again or rows would be skipped.
		$sql  = $wpdb->prepare( "SELECT chatbot_id, session_id FROM {$table_name} WHERE contact_email = %s ORDER BY last_interaction ASC LIMIT %d", $email_address, $number );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
		$rows = $wpdb->get_results( $sql, ARRAY_A );
	}

	if ( is_array( $rows ) ) {
		foreach ( $rows as $row ) {
			// The analytics eraser finds a person's events through this row's
			// contact_email; WordPress runs it after this eraser, when the row is
			// gone. Remove the session's events here so they are never orphaned.
			$row_session_id = isset( $row['session_id'] ) ? sanitize_text_field( (string) $row['session_id'] ) : '';
			if ( '' !== $row_session_id && ! ninjaibot_privacy_erase_session_analytics( $row_session_id ) ) {
				$items_retained = true;
				$messages[]     = __( 'Some Botshido analytics records could not be removed.', 'botshido' );
			}

			$where = array(
				'session_id' => isset( $row['session_id'] ) ? sanitize_text_field( (string) $row['session_id'] ) : '',
			);
			$where_format = array( '%s' );

			if ( isset( $row['chatbot_id'] ) ) {
				$where['chatbot_id'] = absint( $row['chatbot_id'] );
				$where_format[]      = '%d';
			}

			$deleted = $wpdb->delete( $table_name, $where, $where_format );
			if ( false === $deleted ) {
				$items_retained = true;
				$messages[]     = __( 'Some Botshido conversations could not be removed.', 'botshido' );
			} elseif ( $deleted > 0 ) {
				$items_removed = true;
			}
		}
	}

	// Done when fewer rows than a full page remain, or when no progress was
	// made on a non-empty page (avoids looping forever on undeletable rows).
	$done = ! is_array( $rows ) || count( $rows ) < $number || ( ! $items_removed && ! empty( $rows ) );

	if ( $done ) {
		$unlinked = ninjaibot_privacy_count_unlinked_mentions( $email_address );
		if ( $unlinked > 0 ) {
			$items_retained = true;
			$messages[]     = sprintf(
				/* translators: %d: number of conversations */
				_n(
					'%d Botshido conversation mentions this email address but is not linked to it (the address was not entered through a lead form or guided flow). It was kept: review it manually in Botshido > Conversations.',
					'%d Botshido conversations mention this email address but are not linked to it (the address was not entered through a lead form or guided flow). They were kept: review them manually in Botshido > Conversations.',
					$unlinked,
					'botshido'
				),
				$unlinked
			);
		}
	}

	return array(
		'items_removed'  => $items_removed,
		'items_retained' => $items_retained,
		'messages'       => array_values( array_unique( $messages ) ),
		'done'           => $done,
	);
}

/**
 * Erase analytics data related to the supplied email address.
 *
 * @param string $email_address Email address.
 * @param int    $page          Page number.
 * @return array<string, mixed>
 */
function ninjaibot_privacy_erase_analytics( $email_address, $page = 1 ) {
	global $wpdb;

	$email_address  = ninjaibot_privacy_normalize_email( $email_address );
	$page           = max( 1, (int) $page );
	$number         = 50;
	$table_name     = $wpdb->prefix . 'ninjaibot_analytics_events';

	// An empty address would turn the LIKE filters below into '%%' and erase
	// every visitor's events.
	if ( ! is_email( $email_address ) ) {
		return array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	$session_ids    = ninjaibot_privacy_get_related_analytics_session_ids( $email_address );
	$where_parts    = array(
		'page_url LIKE %s',
		'opener_text LIKE %s',
	);
	$params         = array(
		'%' . $wpdb->esc_like( $email_address ) . '%',
		'%' . $wpdb->esc_like( $email_address ) . '%',
	);
	$items_removed  = false;
	$items_retained = false;
	$messages       = array();

	if ( ! ninjaibot_privacy_table_exists( $table_name ) ) {
		return array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	if ( ! empty( $session_ids ) ) {
		$placeholders  = implode( ',', array_fill( 0, count( $session_ids ), '%s' ) );
		$where_parts[] = "session_id IN ({$placeholders})";
		$params        = array_merge( $params, $session_ids );
	}

	// No OFFSET: matched rows are deleted below, so each page restarts at 0.
	$sql      = "SELECT id FROM {$table_name} WHERE " . implode( ' OR ', $where_parts ) . ' ORDER BY created_at ASC LIMIT %d';
	$params[] = $number;
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
	$rows     = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );

	if ( is_array( $rows ) ) {
		foreach ( $rows as $row ) {
			$deleted = $wpdb->delete( $table_name, array( 'id' => absint( $row['id'] ) ), array( '%d' ) );
			if ( false === $deleted ) {
				$items_retained = true;
				$messages[]     = __( 'Some Botshido analytics records could not be removed.', 'botshido' );
			} elseif ( $deleted > 0 ) {
				$items_removed = true;
			}
		}
	}

	$done = ! is_array( $rows ) || count( $rows ) < $number || ( ! $items_removed && ! empty( $rows ) );

	return array(
		'items_removed'  => $items_removed,
		'items_retained' => $items_retained,
		'messages'       => array_values( array_unique( $messages ) ),
		'done'           => $done,
	);
}
