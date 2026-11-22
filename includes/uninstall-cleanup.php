<?php
/**
 * Botshido data cleanup, run when the plugin is deleted.
 *
 * Hooked to Freemius' `after_uninstall` action (see botshido.php). A plain
 * uninstall.php is deliberately not shipped: WordPress would run it instead of
 * the uninstall hook the Freemius SDK registers, and Freemius would never learn
 * about the uninstall.
 *
 * @package Botshido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ninjaibot_uninstall_cleanup() {
	$options = array(
		'ninjaibot_template_catalog_cache',
		'custom_ai_chatbot_provider',
		// Only the ninjaibot_-prefixed key options are deleted: the old generic
		// names ('openai_api_key', ...) may belong to other AI plugins and are
		// preserved during both migration and uninstall.
		'ninjaibot_openai_api_key',
		'ninjaibot_anthropic_api_key',
		'ninjaibot_mistral_api_key',
		'ninjaibot_grok_api_key',
		'custom_ai_chatbot_model',
		'custom_ai_chatbot_model_openai',
		'custom_ai_chatbot_model_mistral',
		'custom_ai_chatbot_model_anthropic',
		'custom_ai_chatbot_model_grok',
		'ninjaibot_setup_progress',
		'custom_ai_chatbot_enabled',
		'custom_ai_chatbot_display_pages',
		'custom_ai_chatbot_display_archives',
		'custom_ai_chatbot_display_all_posts',
		// Written by versions up to 1.1.x and no longer used: remove on uninstall
		// so sites upgraded from old releases are left clean.
		'custom_ai_chatbot_display_posts',
		'custom_ai_chatbot_reset_sessions',
		'custom_ai_chatbot_max_chars',
		'custom_ai_chatbot_base_prompt',
		'custom_ai_chatbot_custom_intents',
		'custom_ai_chatbot_temperature',
		'custom_ai_chatbot_tone_funny_serious',
		'custom_ai_chatbot_tone_formal_casual',
		'custom_ai_chatbot_tone_respectful_irreverent',
		'custom_ai_chatbot_tone_enthusiastic_matteroffact',
		'custom_ai_chatbot_training_data',
		'custom_ai_chatbot_fab_icon',
		'custom_ai_chatbot_bot_avatar',
		'custom_ai_chatbot_user_avatar',
		'custom_ai_chatbot_side_avatar',
		'custom_ai_chatbot_side_avatar_enabled',
		'custom_ai_chatbot_font_family',
		'custom_ai_chatbot_font_size',
		'custom_ai_chatbot_topbar_bg_color',
		'custom_ai_chatbot_title',
		'custom_ai_chatbot_topbar_icon',
		'custom_ai_chatbot_bot_name',
		'custom_ai_chatbot_user_name',
		'custom_ai_chatbot_bot_message_bg_color',
		'custom_ai_chatbot_user_message_bg_color',
		'custom_ai_chatbot_input_placeholder',
		'custom_ai_chatbot_opening_message_1',
		'custom_ai_chatbot_opening_message_2',
		'custom_ai_chatbot_opening_message_3',
		'custom_ai_chatbot_opening_message_mode',
		'custom_ai_chatbot_topbar_text_color',
		'custom_ai_chatbot_bot_name_color',
		'custom_ai_chatbot_bot_text_color',
		'custom_ai_chatbot_user_name_color',
		'custom_ai_chatbot_user_text_color',
		'custom_ai_chatbot_chat_window_bg_color',
		'custom_ai_chatbot_typing_indicator_enabled',
		'custom_ai_chatbot_sound_notifications_enabled',
		'custom_ai_chatbot_notification_sound',
		'custom_ai_chatbot_show_logo',
		'custom_ai_chatbot_fab_animation_enabled',
		'custom_ai_chatbot_fab_animation_type',
		'custom_ai_chatbot_auto_open_enabled',
		'custom_ai_chatbot_auto_open_delay',
		'custom_ai_chatbot_gdpr_enabled',
		'custom_ai_chatbot_gdpr_message',
		'custom_ai_chatbot_gdpr_privacy_url',
		'custom_ai_chatbot_delete_after_days',
		'custom_ai_chatbot_analytics_retention_days',
		'custom_ai_chatbot_gdpr_consent_button_text',
		'custom_ai_chatbot_gdpr_decline_button_text',
		'custom_ai_chatbot_quick_questions_label',
		'custom_ai_chatbot_quick_question_1',
		'custom_ai_chatbot_quick_question_2',
		'custom_ai_chatbot_quick_question_3',
		'custom_ai_chatbot_quick_question_4',
		'custom_ai_chatbot_quick_question_5',
		'custom_ai_chatbot_quick_question_6',
		'custom_ai_chatbot_quick_question_7',
		'custom_ai_chatbot_quick_question_8',
		'custom_ai_chatbot_quick_question_9',
		'custom_ai_chatbot_quick_question_10',
		'custom_ai_chatbot_quick_questions_bar_bg_color',
		'custom_ai_chatbot_quick_questions_bar_text_color',
		'custom_ai_chatbot_quick_questions_item_bg_color',
		'custom_ai_chatbot_quick_questions_item_text_color',
		'custom_ai_chatbot_require_login',
		'custom_ai_chatbot_login_message',
		'custom_ai_chatbot_login_button_text',
		'ninjaibot_embedding_enabled',
		'ninjaibot_llm_daily_budget',
		'ninjaibot_rate_limit_minute',
		'ninjaibot_rate_limit_hour',
		'ninjaibot_rate_limit_day',
		'ninjaibot_budget_alerts_enabled',
		'ninjaibot_budget_exhausted_message',
		'ninjaibot_embedding_model',
		'ninjaibot_wc_integration_enabled',
		'ninjaibot_edd_integration_enabled',
		'ninjaibot_tec_integration_enabled',
		'ninjaibot_db_version',
		'ninjaibot_analytics_privacy_migrated',
		'ninjaibot_embedding_api_key',
		'ninjaibot_kb_training_hash',
		'ninjaibot_kb_post_types',
		'ninjaibot_kb_language',
		'ninjaibot_kb_selected_posts',
		'ninjaibot_kb_excluded_sources',
		'ninjaibot_kb_url_map',
		'ninjaibot_kb_reindex_queue',
		'ninjaibot_content_blocks',
		'ninjaibot_faq_pairs',
		'ninjaibot_kb_faq_hash',
		'ninjaibot_version',
		'ninjaibot_review_first_seen',
	);

	foreach ( $options as $option ) {
		delete_option( $option );
	}

	// Per-user choice of the review request.
	delete_metadata( 'user', 0, 'ninjaibot_review_notice', '', true );

	// Per-question content-block bindings (slots 1-10).
	for ( $i = 1; $i <= 10; $i++ ) {
		delete_option( 'custom_ai_chatbot_quick_question_block_' . $i );
	}

	// Plugin transients (guided-flow states, schema caches) and rate-limit counter options.
	global $wpdb;
	$wpdb->query(
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_ninjaibot\_%' OR option_name LIKE '\_transient\_timeout\_ninjaibot\_%' OR option_name LIKE 'ninjaibot\_rl\_%' OR option_name LIKE 'ninjaibot\_template\_undo\_%' OR option_name LIKE 'ninjaibot\_template\_lock\_%'"
	);

		wp_clear_scheduled_hook( 'ninjaibot_expire_pending_handoffs' );
			wp_clear_scheduled_hook( 'ninjaibot_cleanup_event' );
		wp_clear_scheduled_hook( 'ninjaibot_process_kb_reindex_queue' );

	global $wpdb;
	$tables = array(
		$wpdb->prefix . 'ninjaibot_chatbots',
		$wpdb->prefix . 'ninjaibot_conversations',
		$wpdb->prefix . 'ninjaibot_kb_chunks',
		$wpdb->prefix . 'ninjaibot_kb_docs',
		$wpdb->prefix . 'ninjaibot_analytics_events',
	);

	foreach ( $tables as $table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
	}
}
