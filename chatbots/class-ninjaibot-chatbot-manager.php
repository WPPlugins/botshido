<?php
/**
 * Chatbot manager.
 *
 * @package Botshido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides chatbot domain operations.
 */
class NinjaiBot_Chatbot_Manager {

	/**
	 * Database manager.
	 *
	 * @var NinjaiBot_Database_Manager
	 */
	protected $database_manager;

	/**
	 * Chatbot storage service.
	 *
	 * @var NinjaiBot_Chatbot_Storage
	 */
	protected $storage;

	/**
	 * Constructor.
	 *
	 * @param NinjaiBot_Database_Manager $database_manager Database manager.
	 */
	public function __construct( NinjaiBot_Database_Manager $database_manager ) {
		$this->database_manager = $database_manager;
		$this->storage          = new NinjaiBot_Chatbot_Storage( $database_manager );
	}

	/**
	 * Return a chatbot by ID.
	 *
	 * @param int $chatbot_id Chatbot ID.
	 * @return NinjaiBot_Chatbot_Model|null
	 */
	public function get_chatbot( $chatbot_id ) {
		return $this->storage->get_by_id( $chatbot_id );
	}

	/**
	 * Return all chatbots.
	 *
	 * @param bool $active_only Restrict to active chatbots.
	 * @return array<int, NinjaiBot_Chatbot_Model>
	 */
	public function get_chatbots( $active_only = false ) {
		return $this->storage->get_all( $active_only );
	}

	/**
	 * Return chatbots that can be shown in the public switcher.
	 *
	 * @return array<int, NinjaiBot_Chatbot_Model>
	 */
	public function get_switchable_chatbots() {
		$chatbots = array_filter(
			$this->get_chatbots( true ),
			static function( $chatbot ) {
				return $chatbot instanceof NinjaiBot_Chatbot_Model && $chatbot->show_in_switcher();
			}
		);

		usort(
			$chatbots,
			static function( $a, $b ) {
				$order_a = $a instanceof NinjaiBot_Chatbot_Model ? $a->get_switcher_order() : 100;
				$order_b = $b instanceof NinjaiBot_Chatbot_Model ? $b->get_switcher_order() : 100;

				if ( $order_a === $order_b ) {
					$id_a = $a instanceof NinjaiBot_Chatbot_Model ? $a->get_id() : 0;
					$id_b = $b instanceof NinjaiBot_Chatbot_Model ? $b->get_id() : 0;
					return $id_a - $id_b;
				}

				return $order_a - $order_b;
			}
		);

		return array_values( $chatbots );
	}

	/**
	 * Create a chatbot.
	 *
	 * @param array<string, mixed> $data Raw chatbot data.
	 * @return NinjaiBot_Chatbot_Model|null
	 */
	public function create_chatbot( array $data ) {
		// Free allows one chatbot; existing ones are never hidden or deleted.
		if ( ! $this->can_create_chatbot() ) {
			return null;
		}
		// Seed only absent settings, never explicit empty or supplied welcome messages.
		$ui = isset( $data['ui_settings'] ) && is_array( $data['ui_settings'] ) ? $data['ui_settings'] : array();
		$cfg = isset( $data['configuration'] ) && is_array( $data['configuration'] ) ? $data['configuration'] : array();
		$has_openers = array_key_exists( 'opening_messages', $cfg );
		foreach ( array( 'opening_message_1', 'opening_message_2', 'opening_message_3' ) as $field ) {
			$has_openers = $has_openers || array_key_exists( $field, $ui );
		}
		if ( ! $has_openers ) {
			$ui['opening_message_1'] = ninjaibot_default_opening_message();
			$data['ui_settings'] = $ui;
		}
		$normalized_data = $this->normalize_data( $data );
		$chatbot = $this->storage->create( $normalized_data );

		$this->maybe_sync_training_data( $chatbot, $normalized_data );

		return $chatbot;
	}

	/**
	 * Maximum number of chatbots: 1 in Free, 0 (no limit) with the Pro module.
	 *
	 * @return int
	 */
	public static function max_chatbots() {
		return function_exists( 'ninjaibot_pro_max_chatbots' ) ? (int) ninjaibot_pro_max_chatbots() : 1;
	}

	/**
	 * Whether another chatbot can be created.
	 *
	 * @return bool
	 */
	public function can_create_chatbot() {
		$max = self::max_chatbots();
		return 0 === $max || count( $this->get_chatbots() ) < $max;
	}

	/**
	 * Update a chatbot.
	 *
	 * @param int                  $chatbot_id Chatbot ID.
	 * @param array<string, mixed> $data       Raw chatbot data.
	 * @return NinjaiBot_Chatbot_Model|null
	 */
	public function update_chatbot( $chatbot_id, array $data ) {
		$existing_chatbot = $this->get_chatbot( $chatbot_id );
		$normalized_data  = $this->normalize_data( $data );
		$chatbot          = $this->storage->update( $chatbot_id, $normalized_data );

		$this->maybe_sync_training_data( $chatbot, $normalized_data, $existing_chatbot );

		return $chatbot;
	}

	/**
	 * Delete a chatbot.
	 *
	 * @param int $chatbot_id Chatbot ID.
	 * @return bool
	 */
	public function delete_chatbot( $chatbot_id ) {
		$deleted = $this->storage->delete( $chatbot_id );
		if ( $deleted ) { delete_option( 'ninjaibot_template_undo_' . absint( $chatbot_id ) ); delete_option( 'ninjaibot_template_lock_' . absint( $chatbot_id ) ); }
		return $deleted;
	}

	/**
	 * Return the default chatbot.
	 *
	 * @return NinjaiBot_Chatbot_Model|null
	 */
	public function get_default_chatbot() {
		return $this->storage->get_default();
	}

	/**
	 * Ensure at least one chatbot exists.
	 *
	 * @return void
	 */
	public function maybe_seed_default_chatbot() {
		$this->storage->maybe_seed_default_chatbot();
	}

	/**
	 * Sync training data to the KB after create/update when it changes.
	 *
	 * @param NinjaiBot_Chatbot_Model|null $chatbot          Persisted chatbot.
	 * @param array<string, mixed>         $normalized_data  Normalized chatbot payload.
	 * @param NinjaiBot_Chatbot_Model|null $existing_chatbot Previous chatbot state.
	 * @return void
	 */
	protected function maybe_sync_training_data( $chatbot, array $normalized_data, $existing_chatbot = null ) {
		if ( ! $chatbot instanceof NinjaiBot_Chatbot_Model || ! function_exists( 'ninjaibot_reindex_training_data_kb' ) ) {
			return;
		}

		$new_configuration = isset( $normalized_data['configuration'] ) && is_array( $normalized_data['configuration'] ) ? $normalized_data['configuration'] : array();
		$new_training_data = isset( $new_configuration['training_data'] ) ? (string) $new_configuration['training_data'] : '';

		$old_training_data = null;
		if ( $existing_chatbot instanceof NinjaiBot_Chatbot_Model ) {
			$old_configuration = $existing_chatbot->get_configuration();
			$old_training_data = isset( $old_configuration['training_data'] ) ? (string) $old_configuration['training_data'] : '';
		}

		if ( null !== $old_training_data && $old_training_data === $new_training_data ) {
			return;
		}

		ninjaibot_reindex_training_data_kb( $new_training_data, $chatbot->get_id() );
	}

	/**
	 * Normalize chatbot data.
	 *
	 * @param array<string, mixed> $data Raw data.
	 * @return array<string, mixed>
	 */
	protected function normalize_data( array $data ) {
		$status = isset( $data['status'] ) ? sanitize_key( $data['status'] ) : 'inactive';
		if ( ! in_array( $status, array( 'active', 'inactive', 'archived' ), true ) ) {
			$status = 'inactive';
		}

		return array(
			'name'          => isset( $data['name'] ) ? sanitize_text_field( $data['name'] ) : '',
			'status'        => $status,
			'configuration' => $this->normalize_configuration( isset( $data['configuration'] ) && is_array( $data['configuration'] ) ? $data['configuration'] : array() ),
			'api_settings'  => $this->normalize_api_settings( isset( $data['api_settings'] ) && is_array( $data['api_settings'] ) ? $data['api_settings'] : array() ),
			'ui_settings'   => $this->normalize_ui_settings( isset( $data['ui_settings'] ) && is_array( $data['ui_settings'] ) ? $data['ui_settings'] : array() ),
		);
	}

	/**
	 * Normalize chatbot configuration.
	 *
	 * @param array<string, mixed> $configuration Raw configuration.
	 * @return array<string, mixed>
	 */
	/**
	 * Parse the "custom intents" textarea into slugs and descriptions.
	 *
	 * One intent per line, "slug: description" (description optional). Slugs are
	 * sanitized with sanitize_key and capped at 32 chars, descriptions at 140;
	 * at most 10 intents are kept. The reserved label 'none' is ignored.
	 *
	 * @param string $text Raw textarea content.
	 * @return array{intents: array<string>, intent_hints: array<string, string>}
	 */
	public static function parse_custom_intents( $text ) {
		$result = array( 'intents' => array(), 'intent_hints' => array() );
		$lines  = preg_split( '/[\r\n]+/', (string) $text );
		if ( ! is_array( $lines ) ) {
			return $result;
		}
		foreach ( $lines as $line ) {
			if ( count( $result['intents'] ) >= 10 ) {
				break;
			}
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$slug        = $line;
			$description = '';
			$colon       = strpos( $line, ':' );
			if ( false !== $colon ) {
				$slug        = substr( $line, 0, $colon );
				$description = trim( substr( $line, $colon + 1 ) );
			}
			$slug = substr( sanitize_key( str_replace( array( ' ', '-' ), '_', trim( $slug ) ) ), 0, 32 );
			if ( '' === $slug || 'none' === $slug || in_array( $slug, $result['intents'], true ) ) {
				continue;
			}
			$result['intents'][] = $slug;
			if ( '' !== $description ) {
				$result['intent_hints'][ $slug ] = substr( sanitize_text_field( $description ), 0, 140 );
			}
		}
		return $result;
	}

	protected function normalize_configuration( array $configuration ) {
		$normalized = array(
			'enabled'                       => ! empty( $configuration['enabled'] ) ? 1 : 0,
			'max_chars'                     => isset( $configuration['max_chars'] ) ? max( 50, min( 2000, absint( $configuration['max_chars'] ) ) ) : 500,
			'max_message_length'            => isset( $configuration['max_message_length'] ) ? max( 50, min( 2000, absint( $configuration['max_message_length'] ) ) ) : 500,
			'show_in_switcher'              => ! empty( $configuration['show_in_switcher'] ) ? 1 : 0,
			'switcher_order'                => isset( $configuration['switcher_order'] ) ? max( 1, absint( $configuration['switcher_order'] ) ) : 100,
			'switcher_role'                 => isset( $configuration['switcher_role'] ) ? substr( sanitize_text_field( $configuration['switcher_role'] ), 0, 40 ) : '',
			'display_pages'                 => $this->normalize_display_pages( isset( $configuration['display_pages'] ) ? $configuration['display_pages'] : array() ),
			'display_archives'              => ! empty( $configuration['display_archives'] ) ? 1 : 0,
			'display_all_posts'             => ! empty( $configuration['display_all_posts'] ) ? 1 : 0,
			'base_prompt'                   => isset( $configuration['base_prompt'] ) ? sanitize_textarea_field( $configuration['base_prompt'] ) : '',
			'training_data'                 => isset( $configuration['training_data'] ) ? sanitize_textarea_field( $configuration['training_data'] ) : '',
			'temperature'                   => $this->normalize_float( isset( $configuration['temperature'] ) ? $configuration['temperature'] : 0.7, 0, 1, 0.7 ),
			'tone_funny_serious'            => isset( $configuration['tone_funny_serious'] ) ? intval( $configuration['tone_funny_serious'] ) : 0,
			'tone_formal_casual'            => isset( $configuration['tone_formal_casual'] ) ? intval( $configuration['tone_formal_casual'] ) : 0,
			'tone_respectful_irreverent'    => isset( $configuration['tone_respectful_irreverent'] ) ? intval( $configuration['tone_respectful_irreverent'] ) : 0,
			'tone_enthusiastic_matteroffact'=> isset( $configuration['tone_enthusiastic_matteroffact'] ) ? intval( $configuration['tone_enthusiastic_matteroffact'] ) : 0,
			'opening_messages'              => $this->normalize_text_array( isset( $configuration['opening_messages'] ) ? $configuration['opening_messages'] : array(), 3 ),
			'opening_message_mode'          => $this->normalize_enum( isset( $configuration['opening_message_mode'] ) ? $configuration['opening_message_mode'] : 'random', array( 'random', 'rotate' ), 'random' ),
			'gdpr_enabled'                  => ! empty( $configuration['gdpr_enabled'] ) ? 1 : 0,
			'gdpr_message'                  => isset( $configuration['gdpr_message'] ) ? sanitize_textarea_field( $configuration['gdpr_message'] ) : '',
			'gdpr_privacy_url'              => isset( $configuration['gdpr_privacy_url'] ) ? esc_url_raw( $configuration['gdpr_privacy_url'] ) : '',
			'gdpr_consent_button_text'      => isset( $configuration['gdpr_consent_button_text'] ) ? sanitize_text_field( $configuration['gdpr_consent_button_text'] ) : '',
			'gdpr_decline_button_text'      => isset( $configuration['gdpr_decline_button_text'] ) ? sanitize_text_field( $configuration['gdpr_decline_button_text'] ) : '',
			'quick_questions'               => $this->normalize_quick_questions( isset( $configuration['quick_questions'] ) ? $configuration['quick_questions'] : array(), 10 ),
			'quick_questions_label'         => isset( $configuration['quick_questions_label'] ) ? sanitize_text_field( $configuration['quick_questions_label'] ) : '',
			'delete_after_days'             => isset( $configuration['delete_after_days'] ) ? max( 1, absint( $configuration['delete_after_days'] ) ) : 90,
			'content_blocks'                => $this->normalize_content_blocks( isset( $configuration['content_blocks'] ) ? $configuration['content_blocks'] : array() ),
			'kb_post_types'                 => array_values( array_unique( array_filter( array_map( 'sanitize_key', isset( $configuration['kb_post_types'] ) ? (array) $configuration['kb_post_types'] : array() ) ) ) ),
			'kb_language'                   => isset( $configuration['kb_language'] ) ? sanitize_key( $configuration['kb_language'] ) : '',
			'kb_selected_posts'             => array_values( array_unique( array_filter( array_map( 'absint', isset( $configuration['kb_selected_posts'] ) ? (array) $configuration['kb_selected_posts'] : array() ) ) ) ),
			'kb_excluded_sources'           => array_values( array_unique( array_filter( array_map( 'sanitize_text_field', isset( $configuration['kb_excluded_sources'] ) ? (array) $configuration['kb_excluded_sources'] : array() ) ) ) ),
			'kb_url_map'                    => $this->normalize_url_map( isset( $configuration['kb_url_map'] ) ? $configuration['kb_url_map'] : array() ),
			'faq_pairs'                     => $this->normalize_faq_pairs( isset( $configuration['faq_pairs'] ) ? $configuration['faq_pairs'] : array() ),
			'kb_faq_hash'                   => isset( $configuration['kb_faq_hash'] ) ? sanitize_text_field( $configuration['kb_faq_hash'] ) : '',
			'kb_training_hash'              => isset( $configuration['kb_training_hash'] ) ? sanitize_text_field( $configuration['kb_training_hash'] ) : '',
		);

		// Custom intents (Pro: used by content-block intent triggers).
		// Canonical source is the admin textarea (intents_text, one "slug: description"
		// per line); 'intents' and 'intent_hints' are derived from it. When a caller
		// sets 'intents' programmatically (templates, imports) without text, keep it.
		$normalized['intents_text'] = isset( $configuration['intents_text'] ) ? sanitize_textarea_field( $configuration['intents_text'] ) : '';
		$parsed_intents             = self::parse_custom_intents( $normalized['intents_text'] );
		if ( empty( $parsed_intents['intents'] ) && isset( $configuration['intents'] ) && is_array( $configuration['intents'] ) ) {
			$parsed_intents['intents'] = array_values( array_unique( array_filter( array_map( 'sanitize_key', $configuration['intents'] ) ) ) );
			if ( isset( $configuration['intent_hints'] ) && is_array( $configuration['intent_hints'] ) ) {
				foreach ( $configuration['intent_hints'] as $hint_slug => $hint_text ) {
					$hint_slug = sanitize_key( $hint_slug );
					if ( '' !== $hint_slug ) {
						$parsed_intents['intent_hints'][ $hint_slug ] = sanitize_text_field( (string) $hint_text );
					}
				}
			}
		}
		$normalized['intents']      = $parsed_intents['intents'];
		$normalized['intent_hints'] = $parsed_intents['intent_hints'];

		// Handoff fields.
		$normalized['handoff_enabled']             = ! empty( $configuration['handoff_enabled'] ) ? 1 : 0;
		$normalized['handoff_availability_mode']   = isset( $configuration['handoff_availability_mode'] ) ? sanitize_key( $configuration['handoff_availability_mode'] ) : 'schedule';
		$normalized['handoff_timezone']            = isset( $configuration['handoff_timezone'] ) ? sanitize_text_field( $configuration['handoff_timezone'] ) : '';
		$normalized['handoff_notify_email']        = isset( $configuration['handoff_notify_email'] ) ? sanitize_email( $configuration['handoff_notify_email'] ) : '';
		$normalized['handoff_button_label']        = isset( $configuration['handoff_button_label'] ) ? sanitize_text_field( $configuration['handoff_button_label'] ) : '';
		$normalized['handoff_available_message']   = isset( $configuration['handoff_available_message'] ) ? sanitize_textarea_field( $configuration['handoff_available_message'] ) : '';
		$normalized['handoff_unavailable_message'] = isset( $configuration['handoff_unavailable_message'] ) ? sanitize_textarea_field( $configuration['handoff_unavailable_message'] ) : '';
		$normalized['handoff_connecting_message']  = isset( $configuration['handoff_connecting_message'] ) ? sanitize_textarea_field( $configuration['handoff_connecting_message'] ) : '';
		$normalized['handoff_operator_name']       = isset( $configuration['handoff_operator_name'] ) ? sanitize_text_field( $configuration['handoff_operator_name'] ) : '';
		$normalized['handoff_operator_avatar_url'] = isset( $configuration['handoff_operator_avatar_url'] ) ? esc_url_raw( $configuration['handoff_operator_avatar_url'] ) : '';
		$normalized['handoff_timeout_minutes']     = isset( $configuration['handoff_timeout_minutes'] ) ? max( 0, absint( $configuration['handoff_timeout_minutes'] ) ) : 0;
		$normalized['handoff_timeout_block_id']    = isset( $configuration['handoff_timeout_block_id'] ) ? sanitize_key( $configuration['handoff_timeout_block_id'] ) : '';
		$normalized['handoff_webhook_url']         = isset( $configuration['handoff_webhook_url'] ) ? esc_url_raw( $configuration['handoff_webhook_url'] ) : '';
		// Schedule: array of validated {day,start,end} entries.
		$raw_schedule = isset( $configuration['handoff_schedule'] ) && is_array( $configuration['handoff_schedule'] ) ? $configuration['handoff_schedule'] : array();
		$normalized['handoff_schedule'] = array_values( array_filter( array_map( static function ( $slot ) {
			if ( ! is_array( $slot ) ) { return null; }
			$day   = isset( $slot['day'] )   ? (int) $slot['day']                    : 0;
			$start = isset( $slot['start'] ) ? sanitize_text_field( $slot['start'] ) : '09:00';
			$end   = isset( $slot['end'] )   ? sanitize_text_field( $slot['end'] )   : '18:00';
			return ( $day >= 1 && $day <= 7 ) ? array( 'day' => $day, 'start' => $start, 'end' => $end ) : null;
		}, $raw_schedule ) ) );
		// Manual override: null = no override (will be removed by array_filter below), true/false = forced.
		$normalized['handoff_manual_available'] = isset( $configuration['handoff_manual_available'] ) ? $configuration['handoff_manual_available'] : null;

		if ( ! empty( $normalized['gdpr_enabled'] ) ) {
			if ( empty( $normalized['gdpr_message'] ) ) {
				$normalized['gdpr_message'] = __( 'Privacy & AI Notice: This chatbot is powered by an AI system. By continuing, you consent to your messages being processed to generate responses. Your data is handled in accordance with our privacy policy. Do not share sensitive personal information (financial, health, or legal details) in the chat.', 'botshido' );
			}

			if ( empty( $normalized['gdpr_consent_button_text'] ) ) {
				$normalized['gdpr_consent_button_text'] = __( 'Accept', 'botshido' );
			}

			if ( empty( $normalized['gdpr_decline_button_text'] ) ) {
				$normalized['gdpr_decline_button_text'] = __( 'Decline', 'botshido' );
			}
		}

		return array_filter(
			$normalized,
			static function( $value ) {
				return null !== $value;
			}
		);
	}

	/**
	 * Normalize chatbot API settings.
	 *
	 * @param array<string, mixed> $api_settings Raw API settings.
	 * @return array<string, mixed>
	 */
	protected function normalize_api_settings( array $api_settings ) {
		return array(
			'provider'          => $this->normalize_enum( isset( $api_settings['provider'] ) ? $api_settings['provider'] : 'openai', array( 'openai', 'mistral', 'anthropic', 'grok' ), 'openai' ),
			'model'             => isset( $api_settings['model'] ) ? sanitize_text_field( $api_settings['model'] ) : 'gpt-6-luna',
			'model_openai'      => isset( $api_settings['model_openai'] ) ? sanitize_text_field( $api_settings['model_openai'] ) : 'gpt-6-luna',
			'model_mistral'     => isset( $api_settings['model_mistral'] ) ? sanitize_text_field( $api_settings['model_mistral'] ) : 'mistral-small-latest',
			'model_anthropic'   => isset( $api_settings['model_anthropic'] ) ? sanitize_text_field( $api_settings['model_anthropic'] ) : 'claude-sonnet-5-5',
			'model_grok'        => isset( $api_settings['model_grok'] ) ? sanitize_text_field( $api_settings['model_grok'] ) : 'grok-4.7',
			'openai_api_key'    => isset( $api_settings['openai_api_key'] ) ? sanitize_text_field( $api_settings['openai_api_key'] ) : '',
			'mistral_api_key'   => isset( $api_settings['mistral_api_key'] ) ? sanitize_text_field( $api_settings['mistral_api_key'] ) : '',
			'anthropic_api_key' => isset( $api_settings['anthropic_api_key'] ) ? sanitize_text_field( $api_settings['anthropic_api_key'] ) : '',
			'grok_api_key'      => isset( $api_settings['grok_api_key'] ) ? sanitize_text_field( $api_settings['grok_api_key'] ) : '',
			'api_key'           => isset( $api_settings['api_key'] ) ? sanitize_text_field( $api_settings['api_key'] ) : '',
		);
	}

	/**
	 * Normalize chatbot UI settings.
	 *
	 * @param array<string, mixed> $ui_settings Raw UI settings.
	 * @return array<string, mixed>
	 */
	protected function normalize_ui_settings( array $ui_settings ) {
		$normalized = array(
			'title'                       => isset( $ui_settings['title'] ) ? sanitize_text_field( $ui_settings['title'] ) : '',
			'bot_name'                    => isset( $ui_settings['bot_name'] ) ? sanitize_text_field( $ui_settings['bot_name'] ) : '',
			'user_name'                   => isset( $ui_settings['user_name'] ) ? sanitize_text_field( $ui_settings['user_name'] ) : '',
			'input_placeholder'           => isset( $ui_settings['input_placeholder'] ) ? sanitize_text_field( $ui_settings['input_placeholder'] ) : '',
			'show_logo'                   => ! empty( $ui_settings['show_logo'] ) ? 1 : 0,
			'typing_indicator_enabled'    => ! array_key_exists( 'typing_indicator_enabled', $ui_settings ) || ! empty( $ui_settings['typing_indicator_enabled'] ) ? 1 : 0,
			'sound_notifications_enabled' => ! array_key_exists( 'sound_notifications_enabled', $ui_settings ) || ! empty( $ui_settings['sound_notifications_enabled'] ) ? 1 : 0,
			'fab_animation_enabled'       => ! empty( $ui_settings['fab_animation_enabled'] ) ? 1 : 0,
			'fab_animation_type'          => $this->normalize_enum( isset( $ui_settings['fab_animation_type'] ) ? $ui_settings['fab_animation_type'] : 'intermittent', array( 'continuous', 'intermittent', 'move', 'bounce', 'heartbeat', 'wobble', 'swing', 'flash', 'tada' ), 'intermittent' ),
			'auto_open_enabled'           => ! empty( $ui_settings['auto_open_enabled'] ) ? 1 : 0,
			'auto_open_delay'             => isset( $ui_settings['auto_open_delay'] ) ? max( 1, min( 120, absint( $ui_settings['auto_open_delay'] ) ) ) : 10,
			'fab_icon'                    => $this->normalize_ui_url( isset( $ui_settings['fab_icon'] ) ? $ui_settings['fab_icon'] : '' ),
			'bot_avatar'                  => $this->normalize_ui_url( isset( $ui_settings['bot_avatar'] ) ? $ui_settings['bot_avatar'] : '' ),
			'user_avatar'                 => $this->normalize_ui_url( isset( $ui_settings['user_avatar'] ) ? $ui_settings['user_avatar'] : '' ),
			'side_avatar'                 => $this->normalize_ui_url( isset( $ui_settings['side_avatar'] ) ? $ui_settings['side_avatar'] : '' ),
			'side_avatar_enabled'         => ! array_key_exists( 'side_avatar_enabled', $ui_settings ) || ! empty( $ui_settings['side_avatar_enabled'] ) ? 1 : 0,
			'topbar_icon'                 => $this->normalize_ui_url( isset( $ui_settings['topbar_icon'] ) ? $ui_settings['topbar_icon'] : '' ),
			'notification_sound'          => $this->normalize_ui_url( isset( $ui_settings['notification_sound'] ) ? $ui_settings['notification_sound'] : '' ),
			'font_family'                 => isset( $ui_settings['font_family'] ) ? sanitize_text_field( $ui_settings['font_family'] ) : '',
			'font_size'                   => $this->normalize_font_size( isset( $ui_settings['font_size'] ) ? $ui_settings['font_size'] : '' ),
			'topbar_bg_color'             => $this->normalize_ui_color( isset( $ui_settings['topbar_bg_color'] ) ? $ui_settings['topbar_bg_color'] : '' ),
			'topbar_text_color'           => $this->normalize_ui_color( isset( $ui_settings['topbar_text_color'] ) ? $ui_settings['topbar_text_color'] : '' ),
			'chat_window_bg_color'        => $this->normalize_ui_color( isset( $ui_settings['chat_window_bg_color'] ) ? $ui_settings['chat_window_bg_color'] : '' ),
			'bot_name_color'              => $this->normalize_ui_color( isset( $ui_settings['bot_name_color'] ) ? $ui_settings['bot_name_color'] : '' ),
			'bot_text_color'              => $this->normalize_ui_color( isset( $ui_settings['bot_text_color'] ) ? $ui_settings['bot_text_color'] : '' ),
			'bot_message_bg_color'        => $this->normalize_ui_color( isset( $ui_settings['bot_message_bg_color'] ) ? $ui_settings['bot_message_bg_color'] : '' ),
			'user_name_color'             => $this->normalize_ui_color( isset( $ui_settings['user_name_color'] ) ? $ui_settings['user_name_color'] : '' ),
			'user_text_color'             => $this->normalize_ui_color( isset( $ui_settings['user_text_color'] ) ? $ui_settings['user_text_color'] : '' ),
			'user_message_bg_color'       => $this->normalize_ui_color( isset( $ui_settings['user_message_bg_color'] ) ? $ui_settings['user_message_bg_color'] : '' ),
			'opening_message_1'           => isset( $ui_settings['opening_message_1'] ) ? sanitize_text_field( $ui_settings['opening_message_1'] ) : '',
			'opening_message_2'           => isset( $ui_settings['opening_message_2'] ) ? sanitize_text_field( $ui_settings['opening_message_2'] ) : '',
			'opening_message_3'           => isset( $ui_settings['opening_message_3'] ) ? sanitize_text_field( $ui_settings['opening_message_3'] ) : '',
			'opening_message_mode'        => $this->normalize_enum( isset( $ui_settings['opening_message_mode'] ) ? $ui_settings['opening_message_mode'] : 'random', array( 'random', 'rotate' ), 'random' ),
			'quick_questions_label'       => isset( $ui_settings['quick_questions_label'] ) ? sanitize_text_field( $ui_settings['quick_questions_label'] ) : '',
			'quick_questions_bar_bg_color'=> $this->normalize_ui_color( isset( $ui_settings['quick_questions_bar_bg_color'] ) ? $ui_settings['quick_questions_bar_bg_color'] : '' ),
			'quick_questions_bar_text_color'=> $this->normalize_ui_color( isset( $ui_settings['quick_questions_bar_text_color'] ) ? $ui_settings['quick_questions_bar_text_color'] : '' ),
			'quick_questions_item_bg_color'=> $this->normalize_ui_color( isset( $ui_settings['quick_questions_item_bg_color'] ) ? $ui_settings['quick_questions_item_bg_color'] : '' ),
			'quick_questions_item_text_color'=> $this->normalize_ui_color( isset( $ui_settings['quick_questions_item_text_color'] ) ? $ui_settings['quick_questions_item_text_color'] : '' ),
		);

		for ( $i = 1; $i <= 10; $i++ ) {
			$key       = 'quick_question_' . $i;
			$block_key = 'quick_question_block_' . $i;
			$normalized[ $key ]       = isset( $ui_settings[ $key ] ) ? sanitize_text_field( $ui_settings[ $key ] ) : '';
			$normalized[ $block_key ] = isset( $ui_settings[ $block_key ] ) ? sanitize_key( $ui_settings[ $block_key ] ) : '';
		}

		return $normalized;
	}

	/**
	 * Normalize content block data.
	 *
	 * @param mixed $blocks Raw blocks.
	 * @return array<int, array<string, mixed>>
	 */
	protected function normalize_content_blocks( $blocks ) {
		$normalized = array();

		if ( ! is_array( $blocks ) ) {
			return $normalized;
		}

		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$content_type = $this->normalize_enum( isset( $block['content_type'] ) ? $block['content_type'] : 'text', array( 'text', 'html', 'shortcode', 'flow' ), 'text' );
			$content_value = isset( $block['content_value'] ) ? (string) $block['content_value'] : '';
			if ( 'html' === $content_type && function_exists( 'ninjaibot_sanitize_content_with_iframe' ) ) {
				$content_value = ninjaibot_sanitize_content_with_iframe( $content_value );
			} elseif ( 'shortcode' !== $content_type && 'flow' !== $content_type ) {
				$content_value = sanitize_textarea_field( $content_value );
			}

			$normalized_block = array(
				'block_id'      => isset( $block['block_id'] ) ? sanitize_key( $block['block_id'] ) : '',
				'enabled'       => ! empty( $block['enabled'] ) ? 1 : 0,
				'priority'      => isset( $block['priority'] ) ? max( 1, min( 9999, intval( $block['priority'] ) ) ) : 100,
				'content_type'  => $content_type,
				'content_value' => $content_value,
				'trigger_type'  => $this->normalize_enum( isset( $block['trigger_type'] ) ? $block['trigger_type'] : '', array( '', 'message_count', 'intent', 'keyword', 'regex' ), '' ),
				'trigger_value' => isset( $block['trigger_value'] ) ? sanitize_textarea_field( $block['trigger_value'] ) : '',
				'display_once'  => ! empty( $block['display_once'] ) ? 1 : 0,
				'display_delay_ms' => isset( $block['display_delay_ms'] ) ? max( 0, min( 30000, intval( $block['display_delay_ms'] ) ) ) : 0,
			);

			if ( 'flow' === $content_type ) {
				$normalized_block['flow_intro_message']      = isset( $block['flow_intro_message'] ) ? sanitize_textarea_field( $block['flow_intro_message'] ) : '';
				$normalized_block['flow_steps']              = $this->normalize_flow_steps( isset( $block['flow_steps'] ) ? $block['flow_steps'] : array() );
				$normalized_block['flow_completion_message'] = isset( $block['flow_completion_message'] ) ? sanitize_textarea_field( $block['flow_completion_message'] ) : '';
				$normalized_block['flow_completion_email']   = isset( $block['flow_completion_email'] ) ? sanitize_email( $block['flow_completion_email'] ) : '';
			}

			$normalized[] = $normalized_block;
		}

		return array_values(
			array_filter(
				$normalized,
				static function( $block ) {
					return ! empty( $block['block_id'] );
				}
			)
		);
	}

	/**
	 * Normalize guided flow steps inside chatbot configuration blocks.
	 *
	 * @param mixed $steps Raw flow steps.
	 * @return array<int, array<string, mixed>>
	 */
	protected function normalize_flow_steps( $steps ) {
		$normalized = array();

		if ( ! is_array( $steps ) ) {
			return $normalized;
		}

		foreach ( $steps as $index => $step ) {
			if ( ! is_array( $step ) ) {
				continue;
			}

			$field    = isset( $step['field'] ) ? sanitize_key( $step['field'] ) : '';
			$question = isset( $step['question'] ) ? sanitize_textarea_field( $step['question'] ) : '';

			if ( '' === $field || '' === $question ) {
				continue;
			}

			$step_id    = isset( $step['id'] ) ? sanitize_key( $step['id'] ) : '';
			$input_type = isset( $step['input_type'] ) && 'buttons' === $step['input_type'] ? 'buttons' : 'text';
			$options    = array();
			$branches   = array();
			$next       = isset( $step['next'] ) ? sanitize_key( $step['next'] ) : '';

			if ( 'end' === $next ) {
				$next = 'end';
			}

			if ( 'buttons' === $input_type && ! empty( $step['options'] ) && is_array( $step['options'] ) ) {
				foreach ( $step['options'] as $option ) {
					$option = sanitize_text_field( $option );
					if ( '' !== $option ) {
						$options[] = $option;
					}
				}
			}

			if ( 'buttons' === $input_type && ! empty( $step['branches'] ) && is_array( $step['branches'] ) ) {
				foreach ( $step['branches'] as $label => $target ) {
					$label  = sanitize_text_field( $label );
					$target = sanitize_key( $target );
					if ( '' !== $label && '' !== $target ) {
						$branches[ $label ] = $target;
					}
				}
			}

			$normalized_step = array(
				'id'         => '' !== $step_id ? $step_id : 'step_' . count( $normalized ),
				'field'      => $field,
				'question'   => $question,
				'input_type' => $input_type,
				'options'    => $options,
			);

			if ( '' !== $next ) {
				$normalized_step['next'] = $next;
			}
			if ( ! empty( $branches ) ) {
				$normalized_step['branches'] = $branches;
			}

			$normalized[] = $normalized_step;
		}

		return $normalized;
	}

	/**
	 * Normalize display page selection.
	 *
	 * @param mixed $pages Raw pages.
	 * @return array<int, int|string>
	 */
	protected function normalize_display_pages( $pages ) {
		$normalized = array();

		foreach ( (array) $pages as $page ) {
			if ( 'home' === $page ) {
				$normalized[] = 'home';
				continue;
			}

			$page_id = absint( $page );
			if ( $page_id > 0 ) {
				$normalized[] = $page_id;
			}
		}

		return array_values( array_unique( $normalized, SORT_REGULAR ) );
	}

	/**
	 * Normalize a URL map.
	 *
	 * @param mixed $url_map Raw URL map.
	 * @return array<string, string>
	 */
	protected function normalize_url_map( $url_map ) {
		$normalized = array();

		if ( ! is_array( $url_map ) ) {
			return $normalized;
		}

		foreach ( $url_map as $key => $value ) {
			$clean_key = sanitize_text_field( (string) $key );
			$clean_url = esc_url_raw( (string) $value );
			if ( '' !== $clean_key && '' !== $clean_url ) {
				$normalized[ $clean_key ] = $clean_url;
			}
		}

		return $normalized;
	}

	/**
	 * Normalize FAQ pairs into [{question, answer}] entries, dropping incomplete pairs.
	 *
	 * @param mixed $pairs Raw FAQ pairs.
	 * @return array<int, array{question: string, answer: string}>
	 */
	protected function normalize_faq_pairs( $pairs ) {
		$normalized = array();

		if ( ! is_array( $pairs ) ) {
			return $normalized;
		}

		foreach ( $pairs as $pair ) {
			if ( ! is_array( $pair ) ) {
				continue;
			}
			$question = isset( $pair['question'] ) ? sanitize_textarea_field( (string) $pair['question'] ) : '';
			$answer   = isset( $pair['answer'] ) ? sanitize_textarea_field( (string) $pair['answer'] ) : '';
			if ( '' !== $question && '' !== $answer ) {
				$normalized[] = array(
					'question' => $question,
					'answer'   => $answer,
				);
			}
		}

		return $normalized;
	}

	/**
	 * Normalize the quick_questions array into [{text, block_id}] objects.
	 * Accepts old string-only items (backward compat) and new object items.
	 *
	 * @param mixed $values Raw values.
	 * @param int   $limit  Max values.
	 * @return array<int, array{text: string, block_id: string}>
	 */
	protected function normalize_quick_questions( $values, $limit ) {
		$result = array();
		foreach ( (array) $values as $item ) {
			if ( is_string( $item ) ) {
				$text = sanitize_text_field( $item );
				if ( '' === $text ) {
					continue;
				}
				$result[] = array( 'text' => $text, 'block_id' => '' );
			} elseif ( is_array( $item ) ) {
				$text = isset( $item['text'] ) ? sanitize_text_field( (string) $item['text'] ) : '';
				if ( '' === $text ) {
					continue;
				}
				$result[] = array(
					'text'     => $text,
					'block_id' => isset( $item['block_id'] ) ? sanitize_key( (string) $item['block_id'] ) : '',
				);
			}
		}
		if ( $limit > 0 ) {
			$result = array_slice( $result, 0, $limit );
		}
		return array_values( $result );
	}

	/**
	 * Normalize a list of text values.
	 *
	 * @param mixed $values Raw values.
	 * @param int   $limit  Max values.
	 * @return array<int, string>
	 */
	protected function normalize_text_array( $values, $limit ) {
		$values = array_values( array_filter( array_map( 'sanitize_text_field', (array) $values ) ) );
		if ( $limit > 0 ) {
			$values = array_slice( $values, 0, $limit );
		}

		return $values;
	}

	/**
	 * Normalize a simple enum value.
	 *
	 * @param mixed                $value   Raw value.
	 * @param array<int, string>   $allowed Allowed values.
	 * @param string               $default Default value.
	 * @return string
	 */
	protected function normalize_enum( $value, array $allowed, $default ) {
		$value = sanitize_key( (string) $value );
		return in_array( $value, $allowed, true ) ? $value : $default;
	}

	/**
	 * Normalize a float within a range.
	 *
	 * @param mixed $value   Raw value.
	 * @param float $min     Min value.
	 * @param float $max     Max value.
	 * @param float $default Default value.
	 * @return float
	 */
	protected function normalize_float( $value, $min, $max, $default ) {
		$value = floatval( $value );
		if ( $value < $min || $value > $max ) {
			return $default;
		}

		return $value;
	}

	/**
	 * Normalize a URL used in UI configuration.
	 *
	 * @param mixed $value Raw URL.
	 * @return string
	 */
	protected function normalize_ui_url( $value ) {
		$value = esc_url_raw( (string) $value );

		if ( '' === $value ) {
			return '';
		}

		return $value;
	}

	/**
	 * Normalize a CSS color.
	 *
	 * @param mixed $value Raw color.
	 * @return string
	 */
	protected function normalize_ui_color( $value ) {
		$color = sanitize_hex_color( (string) $value );
		return is_string( $color ) ? $color : '';
	}

	/**
	 * Normalize font-size values for inline styles.
	 *
	 * @param mixed $value Raw size.
	 * @return string
	 */
	protected function normalize_font_size( $value ) {
		$value = trim( sanitize_text_field( (string) $value ) );
		if ( '' === $value ) {
			return '';
		}

		return preg_match( '/^\d+(?:\.\d+)?(?:px|em|rem|%)$/', $value ) ? $value : '';
	}
}
