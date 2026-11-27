<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

/**
 * Settings API registration: option groups, sanitize and validate callbacks
 * for the legacy (global) plugin settings pages.
 *
 * Extracted from NinjaiBot_Legacy_Admin. The admin_init hook is registered in
 * NinjaiBot_Plugin::define_admin_hooks() through the Loader. The chatbot-scoped
 * option routing (the pre_option and pre_update_option filters) stays in
 * NinjaiBot_Legacy_Admin and is independent from these callbacks.
 */
class NinjaiBot_Settings_Admin {

  /**
   * Registra tutte le impostazioni del plugin.
   */
  public function register_settings() {
    // Registrazione impostazioni API
    $this->register_api_settings();

    // Registrazione impostazioni Display & Placement
    $this->register_display_settings();

    // Registrazione impostazioni Base Prompt
    $this->register_base_prompt_settings();

    // Registrazione impostazioni di Training Data
    $this->register_training_settings();

    // Registrazione impostazioni di Appearance
    $this->register_appearance_settings();

    // Registrazione impostazioni GDPR
    $this->register_gdpr_settings();

    // Registrazione impostazioni per Quick Questions
    $this->register_quick_questions_settings();
  }

  private function register_api_settings() {
    register_setting( 'custom_ai_chatbot_settings_group_api', 'custom_ai_chatbot_provider', 'sanitize_text_field' );

    register_setting( 'custom_ai_chatbot_settings_group_api', 'ninjaibot_openai_api_key', array( $this, 'sanitize_api_key' ) );
    register_setting( 'custom_ai_chatbot_settings_group_api', 'ninjaibot_mistral_api_key', array( $this, 'sanitize_mistral_api_key' ) );
    register_setting( 'custom_ai_chatbot_settings_group_api', 'ninjaibot_anthropic_api_key', array( $this, 'sanitize_anthropic_api_key' ) );
    register_setting( 'custom_ai_chatbot_settings_group_api', 'ninjaibot_grok_api_key', array( $this, 'sanitize_grok_api_key' ) );

    register_setting( 'custom_ai_chatbot_settings_group_api', 'custom_ai_chatbot_model', 'sanitize_text_field' );
    register_setting( 'custom_ai_chatbot_settings_group_api', 'custom_ai_chatbot_model_openai', 'sanitize_text_field' );
    register_setting( 'custom_ai_chatbot_settings_group_api', 'custom_ai_chatbot_model_mistral', 'sanitize_text_field' );
    register_setting( 'custom_ai_chatbot_settings_group_api', 'custom_ai_chatbot_model_anthropic', 'sanitize_text_field' );
    register_setting( 'custom_ai_chatbot_settings_group_api', 'custom_ai_chatbot_model_grok', 'sanitize_text_field' );
    //register_setting( 'custom_ai_chatbot_settings_group_api', 'custom_ai_chatbot_reset_sessions', 'sanitize_text_field' );
    register_setting( 'custom_ai_chatbot_settings_group_api', 'ninjaibot_embedding_enabled', 'absint' );
    register_setting( 'custom_ai_chatbot_settings_group_api', 'ninjaibot_embedding_model', array( $this, 'sanitize_embedding_model' ) );
    register_setting( 'custom_ai_chatbot_settings_group_api', 'ninjaibot_embedding_api_key', array( $this, 'sanitize_embedding_api_key' ) );
    // Usage limits: site-wide, shared by all chatbots (never chatbot-scoped).
    register_setting( 'custom_ai_chatbot_settings_group_api', 'ninjaibot_llm_daily_budget', 'absint' );
    register_setting( 'custom_ai_chatbot_settings_group_api', 'ninjaibot_rate_limit_minute', 'absint' );
    register_setting( 'custom_ai_chatbot_settings_group_api', 'ninjaibot_rate_limit_hour', 'absint' );
    register_setting( 'custom_ai_chatbot_settings_group_api', 'ninjaibot_rate_limit_day', 'absint' );
    register_setting( 'custom_ai_chatbot_settings_group_api', 'ninjaibot_budget_alerts_enabled', 'absint' );
    register_setting( 'custom_ai_chatbot_settings_group_api', 'ninjaibot_budget_exhausted_message', 'sanitize_textarea_field' );
    register_setting( 'ninjaibot_integrations_group', 'ninjaibot_wc_integration_enabled', 'absint' );
    // TODO: Restore deferred integration settings after implementation and validation.
    //     register_setting( 'ninjaibot_integrations_group', 'ninjaibot_tec_integration_enabled', 'absint' );
    // TODO: Restore deferred integration settings after implementation and validation.
    //     register_setting( 'ninjaibot_integrations_group', 'ninjaibot_edd_integration_enabled', 'absint' );
  }

  /**
   * Display & Placement settings live in their own group: options.php resets
   * every registered option of the submitted group that is absent from the
   * POST, so sharing the API group would wipe these values on every API-tab
   * save (and vice versa).
   */
  private function register_display_settings() {
    register_setting( 'custom_ai_chatbot_settings_group_display', 'custom_ai_chatbot_enabled', 'absint' );
    register_setting( 'custom_ai_chatbot_settings_group_display', 'custom_ai_chatbot_display_pages', array( $this, 'sanitize_page_selection' ) );
    register_setting( 'custom_ai_chatbot_settings_group_display', 'custom_ai_chatbot_display_archives', 'absint' );
    register_setting( 'custom_ai_chatbot_settings_group_display', 'custom_ai_chatbot_display_all_posts', 'absint' );
    register_setting( 'custom_ai_chatbot_settings_group_display', 'custom_ai_chatbot_max_chars', 'absint' );
  }

  public function sanitize_embedding_model( $value ) {
    $allowed = array( 'text-embedding-3-small', 'text-embedding-3-large', 'text-embedding-ada-002', 'mistral-embed' );
    $value   = in_array( $value, $allowed, true ) ? $value : 'text-embedding-3-small';

    // Vectors from different models are not comparable (different sizes and
    // spaces): drop the old ones so search falls back to keywords and the
    // knowledge base shows its "re-index required" notice until re-indexed.
    $previous = (string) get_option( 'ninjaibot_embedding_model', 'text-embedding-3-small' );
    if ( $value !== $previous && function_exists( 'ninjaibot_clear_kb_embeddings' ) && ninjaibot_clear_kb_embeddings() > 0 ) {
      add_settings_error(
        'ninjaibot_embedding_model',
        'ninjaibot_embedding_model_changed',
        __( 'The embedding model changed: existing embeddings were removed because they are not compatible with the new model. Keyword search stays active. Run Re-index All Sources in Sources to generate new embeddings.', 'botshido' ),
        'warning'
      );
    }

    return $value;
  }

  public function sanitize_embedding_api_key( $input ) {
    if ( empty( $input ) ) {
      return get_option( 'ninjaibot_embedding_api_key', '' );
    }
    return sanitize_text_field( $input );
  }

  private function register_base_prompt_settings() {
    register_setting( 'custom_ai_chatbot_settings_group_base_prompt', 'custom_ai_chatbot_base_prompt', array( $this, 'validate_base_prompt' ) );
    register_setting( 'custom_ai_chatbot_settings_group_base_prompt', 'custom_ai_chatbot_temperature', 'floatval' );
    register_setting( 'custom_ai_chatbot_settings_group_base_prompt', 'custom_ai_chatbot_custom_intents', array( $this, 'validate_custom_intents' ) );
    register_setting( 'custom_ai_chatbot_settings_group_base_prompt', 'custom_ai_chatbot_tone_funny_serious', 'intval' );
    register_setting( 'custom_ai_chatbot_settings_group_base_prompt', 'custom_ai_chatbot_tone_formal_casual', 'intval' );
    register_setting( 'custom_ai_chatbot_settings_group_base_prompt', 'custom_ai_chatbot_tone_respectful_irreverent', 'intval' );
    register_setting( 'custom_ai_chatbot_settings_group_base_prompt', 'custom_ai_chatbot_tone_enthusiastic_matteroffact', 'intval' );
  }

  private function register_training_settings() {
    register_setting( 'custom_ai_chatbot_settings_group_training', 'custom_ai_chatbot_training_data', array( $this, 'validate_training_data' ) );
  }

  private function register_appearance_settings() {
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_fab_icon', 'esc_url_raw' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_bot_avatar', 'esc_url_raw' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_user_avatar', 'esc_url_raw' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_side_avatar', 'esc_url_raw' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_side_avatar_enabled', 'absint' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_font_family', 'sanitize_text_field' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_font_size', 'sanitize_text_field' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_topbar_bg_color', 'sanitize_hex_color' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_title', 'sanitize_text_field' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_topbar_icon', 'esc_url_raw' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_bot_name', 'sanitize_text_field' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_user_name', 'sanitize_text_field' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_bot_message_bg_color', 'sanitize_hex_color' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_user_message_bg_color', 'sanitize_hex_color' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_input_placeholder', 'sanitize_text_field' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_opening_message_1', 'sanitize_text_field' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_opening_message_2', 'sanitize_text_field' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_opening_message_3', 'sanitize_text_field' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_opening_message_mode', 'sanitize_text_field' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_topbar_text_color', 'sanitize_hex_color' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_bot_name_color', 'sanitize_hex_color' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_bot_text_color', 'sanitize_hex_color' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_user_name_color', 'sanitize_hex_color' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_user_text_color', 'sanitize_hex_color' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_chat_window_bg_color', 'sanitize_hex_color' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_typing_indicator_enabled', 'absint' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_sound_notifications_enabled', 'absint' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_notification_sound', 'esc_url_raw' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_show_logo', 'absint' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_fab_animation_enabled', 'absint' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_fab_animation_type', array( $this, 'sanitize_fab_animation_type' ) );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_auto_open_enabled', 'absint' );
    register_setting( 'custom_ai_chatbot_settings_group_appearance', 'custom_ai_chatbot_auto_open_delay', array( $this, 'sanitize_auto_open_delay' ) );
  }

  private function register_gdpr_settings() {
    register_setting( 'custom_ai_chatbot_settings_group_gdpr', 'custom_ai_chatbot_gdpr_enabled', 'absint' );
    register_setting( 'custom_ai_chatbot_settings_group_gdpr', 'custom_ai_chatbot_gdpr_message', array( $this, 'sanitize_gdpr_message' ) );
    register_setting( 'custom_ai_chatbot_settings_group_gdpr', 'custom_ai_chatbot_require_login', 'absint' );
    register_setting( 'custom_ai_chatbot_settings_group_gdpr', 'custom_ai_chatbot_login_message', 'sanitize_text_field' );
    register_setting( 'custom_ai_chatbot_settings_group_gdpr', 'custom_ai_chatbot_login_button_text', 'sanitize_text_field' );
    register_setting( 'custom_ai_chatbot_settings_group_gdpr', 'custom_ai_chatbot_gdpr_privacy_url', 'esc_url_raw' );
    register_setting( 'custom_ai_chatbot_settings_group_gdpr', 'custom_ai_chatbot_delete_after_days', 'absint' );
    register_setting( 'custom_ai_chatbot_settings_group_gdpr', 'custom_ai_chatbot_gdpr_consent_button_text', 'sanitize_text_field' );
    register_setting( 'custom_ai_chatbot_settings_group_gdpr', 'custom_ai_chatbot_gdpr_decline_button_text', 'sanitize_text_field' );
  }

  private function register_quick_questions_settings() {
    register_setting( 'ninjaibot_content_blocks_quick_questions', 'custom_ai_chatbot_quick_questions_label', 'sanitize_text_field' );
    for ( $i = 1; $i <= 10; $i++ ) {
      register_setting( 'ninjaibot_content_blocks_quick_questions', 'custom_ai_chatbot_quick_question_' . $i, 'sanitize_text_field' );
      register_setting( 'ninjaibot_content_blocks_quick_questions', 'custom_ai_chatbot_quick_question_block_' . $i, 'sanitize_key' );
    }
    register_setting( 'ninjaibot_content_blocks_quick_questions', 'custom_ai_chatbot_quick_questions_bar_bg_color', 'sanitize_hex_color' );
    register_setting( 'ninjaibot_content_blocks_quick_questions', 'custom_ai_chatbot_quick_questions_bar_text_color', 'sanitize_hex_color' );
    register_setting( 'ninjaibot_content_blocks_quick_questions', 'custom_ai_chatbot_quick_questions_item_bg_color', 'sanitize_hex_color' );
    register_setting( 'ninjaibot_content_blocks_quick_questions', 'custom_ai_chatbot_quick_questions_item_text_color', 'sanitize_hex_color' );
  }

  /* ==========================================================================
     Metodi di sanitizzazione e validazione
     ========================================================================== */

  /**
   * Sanitizza l'informativa privacy ricadendo sul testo predefinito se il campo resta vuoto.
   *
   * Il campo non ha piu' un placeholder, quindi un salvataggio a campo vuoto
   * lascerebbe l'avviso GDPR senza testo senza che l'utente se ne accorga.
   */
  public function sanitize_gdpr_message( $input ) {
    $message = sanitize_textarea_field( (string) $input );
    if ( '' !== trim( $message ) ) {
      return $message;
    }

    if ( function_exists( 'ninjaibot_i18n_translatable_options' ) ) {
      $defaults = ninjaibot_i18n_translatable_options();
      if ( isset( $defaults['custom_ai_chatbot_gdpr_message'] ) ) {
        return (string) $defaults['custom_ai_chatbot_gdpr_message'];
      }
    }

    return $message;
  }

  /**
   * Sanitizza la chiave API mantenendo il valore precedente se il campo resta vuoto.
   */
  public function sanitize_api_key( $input ) {
    if ( defined( 'NINJAIBOT_OPENAI_API_KEY' ) && '' !== trim( (string) NINJAIBOT_OPENAI_API_KEY ) ) {
      return get_option( 'ninjaibot_openai_api_key' );
    }
    if ( empty( $input ) ) {
      return get_option( 'ninjaibot_openai_api_key' );
    }
    return sanitize_text_field( $input );
  }
  public function sanitize_mistral_api_key( $input ) {
    if ( defined( 'NINJAIBOT_MISTRAL_API_KEY' ) && '' !== trim( (string) NINJAIBOT_MISTRAL_API_KEY ) ) {
      return get_option( 'ninjaibot_mistral_api_key' );
    }
    if ( empty( $input ) ) {
      return get_option( 'ninjaibot_mistral_api_key' );
    }
    return sanitize_text_field( $input );
  }

  public function sanitize_anthropic_api_key( $input ) {
    if ( defined( 'NINJAIBOT_ANTHROPIC_API_KEY' ) && '' !== trim( (string) NINJAIBOT_ANTHROPIC_API_KEY ) ) {
      return get_option( 'ninjaibot_anthropic_api_key' );
    }
    if ( empty( $input ) ) {
      return get_option( 'ninjaibot_anthropic_api_key' );
    }
    return sanitize_text_field( $input );
  }

  public function sanitize_grok_api_key( $input ) {
    if ( defined( 'NINJAIBOT_GROK_API_KEY' ) && '' !== trim( (string) NINJAIBOT_GROK_API_KEY ) ) {
      return get_option( 'ninjaibot_grok_api_key' );
    }
    if ( empty( $input ) ) {
      return get_option( 'ninjaibot_grok_api_key' );
    }
    return sanitize_text_field( $input );
  }

  /**
   * Sanitizes the FAB animation type option.
   *
   * @param string $input Raw option value.
   * @return string
   */
  public function sanitize_fab_animation_type( $input ) {
    $value = sanitize_key( $input );
    $allowed = array( 'continuous', 'intermittent', 'move', 'bounce', 'heartbeat', 'wobble', 'swing', 'flash', 'tada' );
    if ( ! in_array( $value, $allowed, true ) ) {
      return 'continuous';
    }

    return $value;
  }

  /**
   * Sanitizes auto-open delay to a safe range.
   *
   * @param mixed $input Raw option value.
   * @return int
   */
  public function sanitize_auto_open_delay( $input ) {
    $delay = absint( $input );
    if ( $delay < 1 ) {
      $delay = 1;
    }
    if ( $delay > 120 ) {
      $delay = 120;
    }

    return $delay;
  }

  /**
   * Sanitizza la selezione delle pagine, mantenendo interi e la stringa 'home'.
   */
  public function sanitize_page_selection( $input ) {
    $input = (array)$input;
    $sanitized = array();
    foreach ( $input as $value ) {
      $sanitized[] = ($value === 'home') ? 'home' : intval( $value );
    }
    return $sanitized;
  }

  /**
   * Length as the editor counts it: characters, with each line break as one.
   *
   * strlen() counts bytes, so accented text was refused well below the limit.
   *
   * @param string $text Text.
   * @return int
   */
  public static function count_characters( $text ) {
    return mb_strlen( str_replace( "\r\n", "\n", (string) $text ), 'UTF-8' );
  }

  /**
   * Validate Base Prompt. Hard limit: 8,000 chars — this text is injected into
   * every LLM system prompt, so keeping it short matters for token cost.
   */
  public function validate_base_prompt( $input ) {
    $max_length = 8000;
    $input      = sanitize_textarea_field( $input );
    if ( self::count_characters( $input ) > $max_length ) {
      add_settings_error(
        'custom_ai_chatbot_base_prompt',
        'base_prompt_error',
        /* translators: %d: character limit */
        sprintf( __( 'Base Prompt exceeds the %d-character limit. This field is sent on every request — keep it concise.', 'botshido' ), $max_length ),
        'error'
      );
      return get_option( 'custom_ai_chatbot_base_prompt' );
    }
    return $input;
  }

  /**
   * Sanitize the custom intents textarea (one "slug: description" per line).
   *
   * Stored as typed; slugs and limits are enforced when the chatbot manager
   * derives the intent list (NinjaiBot_Chatbot_Manager::parse_custom_intents).
   *
   * @param mixed $input Raw textarea value.
   * @return string
   */
  public function validate_custom_intents( $input ) {
    $input = sanitize_textarea_field( (string) $input );
    if ( strlen( $input ) > 2000 ) {
      $input = substr( $input, 0, 2000 );
    }
    return $input;
  }

  /**
   * Validate Training Data. Soft cap: 100,000 chars for the inline text field.
   * This content is chunked into the Knowledge Base (RAG) and is NOT sent
   * verbatim in the system prompt — for larger datasets use file import or URL
   * indexing in the Knowledge Base tab.
   */
  public function validate_training_data( $input ) {
    $max_length = 100000;
    $input      = sanitize_textarea_field( $input );
    if ( self::count_characters( $input ) > $max_length ) {
      add_settings_error(
        'custom_ai_chatbot_training_data',
        'training_data_error',
        /* translators: %d: character limit */
        sprintf( __( 'Training Data exceeds the %d-character limit for the inline field. For larger datasets, use file import or URL indexing in the Knowledge Base tab.', 'botshido' ), $max_length ),
        'error'
      );
      return get_option( 'custom_ai_chatbot_training_data' );
    }
    return $input;
  }

  /**
   * Return per-provider connection-test metadata: models-list endpoint (a
   * cheap authenticated GET that spends no tokens), auth headers, and the
   * stored key sources used when the admin has not typed a new key.
   *
   * @return array<string, array<string, mixed>>
   */
  protected function get_api_test_provider_map() {
    return array(
      'openai'    => array(
        'endpoint' => 'https://api.openai.com/v1/models',
        'option'   => 'ninjaibot_openai_api_key',
        'constant' => 'NINJAIBOT_OPENAI_API_KEY',
        'headers'  => static function ( $key ) {
          return array( 'Authorization' => 'Bearer ' . $key );
        },
      ),
      'mistral'   => array(
        'endpoint' => 'https://api.mistral.ai/v1/models',
        'option'   => 'ninjaibot_mistral_api_key',
        'constant' => 'NINJAIBOT_MISTRAL_API_KEY',
        'headers'  => static function ( $key ) {
          return array( 'Authorization' => 'Bearer ' . $key );
        },
      ),
      'anthropic' => array(
        'endpoint' => 'https://api.anthropic.com/v1/models',
        'option'   => 'ninjaibot_anthropic_api_key',
        'constant' => 'NINJAIBOT_ANTHROPIC_API_KEY',
        'headers'  => static function ( $key ) {
          return array(
            'x-api-key'         => $key,
            'anthropic-version' => '2023-06-01',
          );
        },
      ),
      'grok'      => array(
        'endpoint' => 'https://api.x.ai/v1/models',
        'option'   => 'ninjaibot_grok_api_key',
        'constant' => 'NINJAIBOT_GROK_API_KEY',
        'headers'  => static function ( $key ) {
          return array( 'Authorization' => 'Bearer ' . $key );
        },
      ),
    );
  }

  /**
   * AJAX: test an LLM provider API key against the provider's models endpoint.
   *
   * Tests the key typed in the (unsaved) settings field when provided;
   * otherwise falls back to the configured key (PHP constant first, then the
   * stored option — chatbot-scoped via the posted chatbot_id, matching what
   * the settings page itself reads).
   *
   * @return void
   */
  public function ajax_test_api_key() {
    if ( ! current_user_can( 'manage_options' ) ) {
      wp_send_json_error( array( 'message' => __( 'Not allowed.', 'botshido' ) ), 403 );
    }
    check_ajax_referer( 'ninjaibot_test_api_key', 'nonce' );

    $provider_map = $this->get_api_test_provider_map();
    $provider     = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
    if ( ! isset( $provider_map[ $provider ] ) ) {
      wp_send_json_error( array( 'message' => __( 'Unknown provider.', 'botshido' ) ), 400 );
    }
    $meta = $provider_map[ $provider ];

    $api_key = isset( $_POST['api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) ) : '';
    $source  = 'field';
    if ( defined( $meta['constant'] ) && '' !== trim( (string) constant( $meta['constant'] ) ) ) {
      $api_key = trim( (string) constant( $meta['constant'] ) );
      $source  = 'constant';
    }
    if ( '' === $api_key ) {
      // Chatbot-scoped when chatbot_id is posted (pre_option filter).
      $api_key = trim( (string) get_option( $meta['option'], '' ) );
      $source  = 'saved';
    }
    if ( '' === $api_key ) {
      wp_send_json_error( array( 'message' => __( 'No API key to test: enter a key or save one first.', 'botshido' ) ) );
    }

    if ( isset( $_POST['test_mode'] ) && 'chat' === sanitize_key( wp_unslash( $_POST['test_mode'] ) ) ) {
      $model = isset( $_POST['model'] ) ? sanitize_text_field( wp_unslash( $_POST['model'] ) ) : '';
      if ( '' === trim( $model ) ) {
        wp_send_json_error( array( 'message' => __( 'Select a model to test.', 'botshido' ) ) );
      }
      if ( function_exists( 'set_time_limit' ) ) { @set_time_limit( 150 ); }
      NinjaiBot_LLM_Service::start_request_budget();
      $payload = NinjaiBot_LLM_Request_Builder::build_payload( array(
        'provider' => $provider, 'model' => $model, 'temperature' => 0.7,
        'conversation' => array(
          array( 'role' => 'assistant', 'content' => 'Hello! How can I help?' ),
          array( 'role' => 'user', 'content' => 'This is a connection test. Reply with OK.' ),
        ),
      ) );
      $service = new NinjaiBot_LLM_Service();
      $result = $service->send_chat( $payload, array( 'api_key' => $api_key ) );
      if ( is_wp_error( $result ) ) {
        wp_send_json_error( array( 'message' => $result->get_error_message() ) );
      }
      $label = sprintf( /* translators: %s: model name. */ __( 'Model test succeeded (%s).', 'botshido' ), $result['model'] );
      if ( 'field' === $source ) { $label .= ' ' . __( 'Remember to save your settings.', 'botshido' ); }
      wp_send_json_success( array( 'message' => $label ) );
    }

    $headers  = call_user_func( $meta['headers'], $api_key );
    $response = wp_remote_get(
      $meta['endpoint'],
      array(
        'headers' => $headers,
        'timeout' => 15,
      )
    );

    if ( is_wp_error( $response ) ) {
      wp_send_json_error(
        array(
          /* translators: %s: HTTP error message */
          'message' => sprintf( __( 'Connection failed: %s', 'botshido' ), sanitize_text_field( $response->get_error_message() ) ),
        )
      );
    }

    $status = (int) wp_remote_retrieve_response_code( $response );
    if ( $status >= 200 && $status < 300 ) {
      $label = 'field' === $source
        ? __( 'Authentication succeeded. Model generation has not been tested. Remember to save your settings.', 'botshido' )
        : __( 'Authentication succeeded. Model generation has not been tested.', 'botshido' );
      wp_send_json_success( array( 'message' => $label ) );
    }

    $error = NinjaiBot_LLM_Service::provider_http_error( $provider, $status, json_decode( wp_remote_retrieve_body( $response ), true ), $api_key );
    wp_send_json_error( array( 'message' => $error->get_error_message() ) );
  }
}
