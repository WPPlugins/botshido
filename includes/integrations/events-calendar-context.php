<?php
/**
 * The Events Calendar context provider for Botshido.
 *
 * @package Botshido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Return whether the Events Calendar integration is enabled.
 *
 * @return bool
 */
function ninjaibot_tec_integration_enabled() {
    // TODO: Deferred to the project roadmap; ignore saved options until reimplemented.
    // 	return (bool) get_option( 'ninjaibot_tec_integration_enabled', 0 );
    return false;
}

/**
 * Query upcoming events relevant to a user query and return formatted context.
 *
 * @param string $query       Last user message.
 * @param int    $max_results Maximum events to include (default 5).
 * @return string
 */
function ninjaibot_get_events_calendar_context( $query, $max_results = 5 ) {
	if ( ! ninjaibot_tec_integration_enabled() ) {
		return '';
	}

	if ( ! function_exists( 'tribe_get_events' ) ) {
		return '';
	}

	$query = sanitize_text_field( (string) $query );
	if ( '' === $query ) {
		return '';
	}

	$max_results = max( 1, min( 10, (int) $max_results ) );

	$events = array();
	foreach ( ninjaibot_integration_search_queries( $query ) as $search_query ) {
		$events = tribe_get_events( array(
			's'              => $search_query,
			'post_status'    => 'publish',
			'has_password'   => false,
			'posts_per_page' => $max_results,
			'start_date'     => current_time( 'Y-m-d' ),
			'orderby'        => 'event_date',
			'order'          => 'ASC',
		) );
		if ( ! empty( $events ) && is_array( $events ) ) { break; }
	}

	if ( empty( $events ) || ! is_array( $events ) ) {
		return '';
	}

	$lines = array( 'Upcoming events relevant to the query:' );

	foreach ( $events as $event ) {
		$title     = get_the_title( $event );
		$start     = function_exists( 'tribe_get_start_date' ) ? tribe_get_start_date( $event, false, 'Y-m-d H:i' ) : '';
		$end       = function_exists( 'tribe_get_end_date' )   ? tribe_get_end_date( $event, false, 'Y-m-d H:i' )   : '';
		$venue     = function_exists( 'tribe_get_venue' )      ? wp_strip_all_tags( tribe_get_venue( $event->ID ) )  : '';
		$url       = esc_url( get_permalink( $event ) );

		$line = "- {$title}";
		if ( $start ) {
			$line .= " | Start: {$start}";
		}
		if ( $end ) {
			$line .= " | End: {$end}";
		}
		if ( $venue ) {
			$line .= " | Venue: {$venue}";
		}
		$line .= " | {$url}";

		$lines[] = $line;
	}

	if ( count( $lines ) <= 1 ) {
		return '';
	}

	return implode( "\n", $lines ) . "\n";
}
