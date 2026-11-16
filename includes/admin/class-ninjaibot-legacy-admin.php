<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

/**
 * Classe per la gestione dell'area amministrativa del plugin Botshido.
 */
class NinjaiBot_Legacy_Admin {

  /**
   * Shared admin chatbot context helper.
   *
   * @var NinjaiBot_Admin_Chatbot_Context
   */
  protected $chatbot_context;

  /**
   * Costruttore: inizializza i vari hook di WordPress.
   */
  public function __construct() {
    $this->chatbot_context = new NinjaiBot_Admin_Chatbot_Context();
    // Menu e pagine di impostazioni
    add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
    // Settings API registration lives in NinjaiBot_Settings_Admin (hooked in NinjaiBot_Plugin).
    // Enqueue di script e stili nel backend
    add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
    // Stili inline per la conversazione
    add_action( 'admin_enqueue_scripts', array( $this, 'admin_styles' ) );
    $this->register_chatbot_scoped_option_hooks();
    // Content block save/delete handlers live in NinjaiBot_Content_Block_Admin (hooked in NinjaiBot_Plugin).
    // KB re-index/queue + FAQ pairs handlers live in NinjaiBot_KB_Admin_Ajax (hooked in NinjaiBot_Plugin).
    // Analytics export/retention handlers live in NinjaiBot_Conversation_Admin (hooked in NinjaiBot_Plugin).
  }

  /* ==========================================================================
     Metodi per la gestione del menu amministrativo
     ========================================================================== */

  /**
   * Aggiunge il menu principale e le sottopagine al pannello di amministrazione.
   */
  public function add_admin_menu() {
    add_menu_page(
      __( 'Botshido', 'botshido' ),
      __( 'Botshido', 'botshido' ),
      'manage_options',
      'botshido',
      array( $this, 'settings_page' ),
      plugins_url( '../../assets/images/ninjaibot-icon.svg', __FILE__ ),
      58.5
    );

    // Sottomenu "Settings"
    add_submenu_page(
      'botshido',
      __( 'Settings', 'botshido' ),
      __( 'Settings', 'botshido' ),
      'manage_options',
      'botshido',
      array( $this, 'settings_page' )
    );

    // Altre sottopagine
    add_submenu_page(
      'botshido',
      __( 'Sources', 'botshido' ),
      __( 'Sources', 'botshido' ),
      'manage_options',
      'botshido-sources',
      array( $this, 'sources_page' )
    );

    add_submenu_page(
      'botshido',
      __( 'Appearance', 'botshido' ),
      __( 'Appearance', 'botshido' ),
      'manage_options',
      'botshido-appearance',
      array( $this, 'appearance_page' )
    );

    add_submenu_page(
      'botshido',
      __( 'Content Blocks', 'botshido' ),
      __( 'Content Blocks', 'botshido' ),
      'manage_options',
      'botshido-content-blocks',
      array( $this, 'content_blocks_page' )
    );

    add_submenu_page(
      'botshido',
      __( 'Preview', 'botshido' ),
      __( 'Preview', 'botshido' ),
      'manage_options',
      'botshido-chatbot-test',
      array( $this, 'render_chatbot_test_page' )
    );

    // The Conversation and Analytics submenu pages are registered by
    // NinjaiBot_Conversation_Admin on admin_menu at priority 11.
  }

  /**
   * Return the chatbot manager from the active plugin instance.
   *
   * @return NinjaiBot_Chatbot_Manager|null
   */
  protected function get_chatbot_manager() {
    $plugin = class_exists( 'NinjaiBot_Plugin' ) ? NinjaiBot_Plugin::get_instance() : null;
    if ( $plugin instanceof NinjaiBot_Plugin ) {
      return $plugin->get_chatbot_manager();
    }

    return null;
  }

  /**
   * Return all available chatbots for admin selection.
   *
   * @return array<int, NinjaiBot_Chatbot_Model>
   */
  public function get_admin_chatbots() {
    $manager = $this->get_chatbot_manager();
    if ( ! $manager instanceof NinjaiBot_Chatbot_Manager ) {
      return array();
    }

    return $manager->get_chatbots();
  }

  /**
   * Return the current admin chatbot ID.
   *
   * @return int
   */
  public function get_current_chatbot_id() {
    return $this->chatbot_context->get_current_chatbot_id();
  }

  /**
   * Return the current admin chatbot model.
   *
   * @return NinjaiBot_Chatbot_Model|null
   */
  public function get_current_chatbot() {
    return $this->chatbot_context->get_current_chatbot();
  }

  /**
   * Whether the given admin page should preserve chatbot context.
   *
   * @param string $page_slug Admin page slug.
   * @return bool
   */
  public function is_chatbot_scoped_page( $page_slug ) {
    return $this->chatbot_context->is_chatbot_scoped_page( $page_slug );
  }

  /**
   * Build an admin URL and preserve chatbot context when needed.
   *
   * @param string $page_slug Admin page slug.
   * @param array  $args      Extra query args.
   * @return string
   */
  public function get_admin_page_url( $page_slug, $args = array() ) {
    return $this->chatbot_context->get_admin_page_url( $page_slug, $args );
  }


  /**
   * Redirect to an admin page preserving shared chatbot context.
   *
   * @param string $page_slug Admin page slug.
   * @param array  $args      Extra query args.
   * @return void
   */
  protected function redirect_to_admin_page( $page_slug, $args = array() ) {
    wp_safe_redirect( $this->get_admin_page_url( $page_slug, $args ) );
    exit;
  }
  /**
   * Register legacy option hooks so admin forms read/write chatbot-scoped values.
   *
   * @return void
   */
  protected function register_chatbot_scoped_option_hooks() {
    foreach ( array_keys( $this->get_chatbot_scoped_option_map() ) as $option_name ) {
      add_filter( 'pre_option_' . $option_name, array( $this, 'filter_chatbot_scoped_option' ), 10, 3 );
      add_filter( 'pre_update_option_' . $option_name, array( $this, 'filter_update_chatbot_scoped_option' ), 10, 3 );
    }
  }

  /**
   * Return the map between legacy option names and chatbot config buckets.
   *
   * @return array<string, array<string, string>>
   */
  protected function get_chatbot_scoped_option_map() {
    return array(
      'custom_ai_chatbot_enabled'                       => array( 'bucket' => 'configuration', 'key' => 'enabled' ),
      'custom_ai_chatbot_display_pages'                 => array( 'bucket' => 'configuration', 'key' => 'display_pages' ),
      'custom_ai_chatbot_display_archives'              => array( 'bucket' => 'configuration', 'key' => 'display_archives' ),
      'custom_ai_chatbot_display_all_posts'             => array( 'bucket' => 'configuration', 'key' => 'display_all_posts' ),
      'custom_ai_chatbot_max_chars'                     => array( 'bucket' => 'configuration', 'key' => 'max_message_length' ), // the key read by chat-ajax and the widget
      'custom_ai_chatbot_base_prompt'                   => array( 'bucket' => 'configuration', 'key' => 'base_prompt' ),
      'custom_ai_chatbot_custom_intents'                => array( 'bucket' => 'configuration', 'key' => 'intents_text' ),
      'custom_ai_chatbot_temperature'                   => array( 'bucket' => 'configuration', 'key' => 'temperature' ),
      'custom_ai_chatbot_tone_funny_serious'            => array( 'bucket' => 'configuration', 'key' => 'tone_funny_serious' ),
      'custom_ai_chatbot_tone_formal_casual'            => array( 'bucket' => 'configuration', 'key' => 'tone_formal_casual' ),
      'custom_ai_chatbot_tone_respectful_irreverent'    => array( 'bucket' => 'configuration', 'key' => 'tone_respectful_irreverent' ),
      'custom_ai_chatbot_tone_enthusiastic_matteroffact'=> array( 'bucket' => 'configuration', 'key' => 'tone_enthusiastic_matteroffact' ),
      'custom_ai_chatbot_training_data'                 => array( 'bucket' => 'configuration', 'key' => 'training_data' ),
      'custom_ai_chatbot_gdpr_enabled'                  => array( 'bucket' => 'configuration', 'key' => 'gdpr_enabled' ),
      'custom_ai_chatbot_gdpr_message'                  => array( 'bucket' => 'configuration', 'key' => 'gdpr_message' ),
      'custom_ai_chatbot_require_login'                 => array( 'bucket' => 'configuration', 'key' => 'require_login' ),
      'custom_ai_chatbot_login_message'                 => array( 'bucket' => 'configuration', 'key' => 'login_message' ),
      'custom_ai_chatbot_login_button_text'             => array( 'bucket' => 'configuration', 'key' => 'login_button_text' ),
      'custom_ai_chatbot_gdpr_privacy_url'              => array( 'bucket' => 'configuration', 'key' => 'gdpr_privacy_url' ),
      'custom_ai_chatbot_delete_after_days'             => array( 'bucket' => 'configuration', 'key' => 'delete_after_days' ),
      'custom_ai_chatbot_gdpr_consent_button_text'      => array( 'bucket' => 'configuration', 'key' => 'gdpr_consent_button_text' ),
      'custom_ai_chatbot_gdpr_decline_button_text'      => array( 'bucket' => 'configuration', 'key' => 'gdpr_decline_button_text' ),
      'custom_ai_chatbot_provider'                      => array( 'bucket' => 'api_settings', 'key' => 'provider' ),
      'ninjaibot_openai_api_key'                        => array( 'bucket' => 'api_settings', 'key' => 'openai_api_key' ),
      'ninjaibot_mistral_api_key'                       => array( 'bucket' => 'api_settings', 'key' => 'mistral_api_key' ),
      'ninjaibot_anthropic_api_key'                     => array( 'bucket' => 'api_settings', 'key' => 'anthropic_api_key' ),
      'ninjaibot_grok_api_key'                          => array( 'bucket' => 'api_settings', 'key' => 'grok_api_key' ),
      'custom_ai_chatbot_model'                         => array( 'bucket' => 'api_settings', 'key' => 'model' ),
      'custom_ai_chatbot_model_openai'                  => array( 'bucket' => 'api_settings', 'key' => 'model_openai' ),
      'custom_ai_chatbot_model_mistral'                 => array( 'bucket' => 'api_settings', 'key' => 'model_mistral' ),
      'custom_ai_chatbot_model_anthropic'               => array( 'bucket' => 'api_settings', 'key' => 'model_anthropic' ),
      'custom_ai_chatbot_model_grok'                    => array( 'bucket' => 'api_settings', 'key' => 'model_grok' ),
      'custom_ai_chatbot_fab_icon'                      => array( 'bucket' => 'ui_settings', 'key' => 'fab_icon' ),
      'custom_ai_chatbot_bot_avatar'                    => array( 'bucket' => 'ui_settings', 'key' => 'bot_avatar' ),
      'custom_ai_chatbot_user_avatar'                   => array( 'bucket' => 'ui_settings', 'key' => 'user_avatar' ),
      'custom_ai_chatbot_side_avatar'                   => array( 'bucket' => 'ui_settings', 'key' => 'side_avatar' ),
      'custom_ai_chatbot_side_avatar_enabled'           => array( 'bucket' => 'ui_settings', 'key' => 'side_avatar_enabled' ),
      'custom_ai_chatbot_font_family'                   => array( 'bucket' => 'ui_settings', 'key' => 'font_family' ),
      'custom_ai_chatbot_font_size'                     => array( 'bucket' => 'ui_settings', 'key' => 'font_size' ),
      'custom_ai_chatbot_topbar_bg_color'               => array( 'bucket' => 'ui_settings', 'key' => 'topbar_bg_color' ),
      'custom_ai_chatbot_title'                         => array( 'bucket' => 'ui_settings', 'key' => 'title' ),
      'custom_ai_chatbot_topbar_icon'                   => array( 'bucket' => 'ui_settings', 'key' => 'topbar_icon' ),
      'custom_ai_chatbot_bot_name'                      => array( 'bucket' => 'ui_settings', 'key' => 'bot_name' ),
      'custom_ai_chatbot_user_name'                     => array( 'bucket' => 'ui_settings', 'key' => 'user_name' ),
      'custom_ai_chatbot_bot_message_bg_color'          => array( 'bucket' => 'ui_settings', 'key' => 'bot_message_bg_color' ),
      'custom_ai_chatbot_user_message_bg_color'         => array( 'bucket' => 'ui_settings', 'key' => 'user_message_bg_color' ),
      'custom_ai_chatbot_input_placeholder'             => array( 'bucket' => 'ui_settings', 'key' => 'input_placeholder' ),
      'custom_ai_chatbot_opening_message_1'             => array( 'bucket' => 'ui_settings', 'key' => 'opening_message_1' ),
      'custom_ai_chatbot_opening_message_2'             => array( 'bucket' => 'ui_settings', 'key' => 'opening_message_2' ),
      'custom_ai_chatbot_opening_message_3'             => array( 'bucket' => 'ui_settings', 'key' => 'opening_message_3' ),
      'custom_ai_chatbot_opening_message_mode'          => array( 'bucket' => 'ui_settings', 'key' => 'opening_message_mode' ),
      'custom_ai_chatbot_topbar_text_color'             => array( 'bucket' => 'ui_settings', 'key' => 'topbar_text_color' ),
      'custom_ai_chatbot_bot_name_color'                => array( 'bucket' => 'ui_settings', 'key' => 'bot_name_color' ),
      'custom_ai_chatbot_bot_text_color'                => array( 'bucket' => 'ui_settings', 'key' => 'bot_text_color' ),
      'custom_ai_chatbot_user_name_color'               => array( 'bucket' => 'ui_settings', 'key' => 'user_name_color' ),
      'custom_ai_chatbot_user_text_color'               => array( 'bucket' => 'ui_settings', 'key' => 'user_text_color' ),
      'custom_ai_chatbot_chat_window_bg_color'          => array( 'bucket' => 'ui_settings', 'key' => 'chat_window_bg_color' ),
      'custom_ai_chatbot_typing_indicator_enabled'      => array( 'bucket' => 'ui_settings', 'key' => 'typing_indicator_enabled' ),
      'custom_ai_chatbot_sound_notifications_enabled'   => array( 'bucket' => 'ui_settings', 'key' => 'sound_notifications_enabled' ),
      'custom_ai_chatbot_notification_sound'            => array( 'bucket' => 'ui_settings', 'key' => 'notification_sound' ),
      'custom_ai_chatbot_show_logo'                     => array( 'bucket' => 'ui_settings', 'key' => 'show_logo' ),
      'custom_ai_chatbot_fab_animation_enabled'         => array( 'bucket' => 'ui_settings', 'key' => 'fab_animation_enabled' ),
      'custom_ai_chatbot_fab_animation_type'            => array( 'bucket' => 'ui_settings', 'key' => 'fab_animation_type' ),
      'custom_ai_chatbot_auto_open_enabled'             => array( 'bucket' => 'ui_settings', 'key' => 'auto_open_enabled' ),
      'custom_ai_chatbot_auto_open_delay'               => array( 'bucket' => 'ui_settings', 'key' => 'auto_open_delay' ),
      'custom_ai_chatbot_quick_questions_label'         => array( 'bucket' => 'ui_settings', 'key' => 'quick_questions_label' ),
      'custom_ai_chatbot_quick_question_1'              => array( 'bucket' => 'ui_settings', 'key' => 'quick_question_1' ),
      'custom_ai_chatbot_quick_question_2'              => array( 'bucket' => 'ui_settings', 'key' => 'quick_question_2' ),
      'custom_ai_chatbot_quick_question_3'              => array( 'bucket' => 'ui_settings', 'key' => 'quick_question_3' ),
      'custom_ai_chatbot_quick_question_4'              => array( 'bucket' => 'ui_settings', 'key' => 'quick_question_4' ),
      'custom_ai_chatbot_quick_question_5'              => array( 'bucket' => 'ui_settings', 'key' => 'quick_question_5' ),
      'custom_ai_chatbot_quick_question_6'              => array( 'bucket' => 'ui_settings', 'key' => 'quick_question_6' ),
      'custom_ai_chatbot_quick_question_7'              => array( 'bucket' => 'ui_settings', 'key' => 'quick_question_7' ),
      'custom_ai_chatbot_quick_question_8'              => array( 'bucket' => 'ui_settings', 'key' => 'quick_question_8' ),
      'custom_ai_chatbot_quick_question_9'              => array( 'bucket' => 'ui_settings', 'key' => 'quick_question_9' ),
      'custom_ai_chatbot_quick_question_10'             => array( 'bucket' => 'ui_settings', 'key' => 'quick_question_10' ),
      'custom_ai_chatbot_quick_question_block_1'        => array( 'bucket' => 'ui_settings', 'key' => 'quick_question_block_1' ),
      'custom_ai_chatbot_quick_question_block_2'        => array( 'bucket' => 'ui_settings', 'key' => 'quick_question_block_2' ),
      'custom_ai_chatbot_quick_question_block_3'        => array( 'bucket' => 'ui_settings', 'key' => 'quick_question_block_3' ),
      'custom_ai_chatbot_quick_question_block_4'        => array( 'bucket' => 'ui_settings', 'key' => 'quick_question_block_4' ),
      'custom_ai_chatbot_quick_question_block_5'        => array( 'bucket' => 'ui_settings', 'key' => 'quick_question_block_5' ),
      'custom_ai_chatbot_quick_question_block_6'        => array( 'bucket' => 'ui_settings', 'key' => 'quick_question_block_6' ),
      'custom_ai_chatbot_quick_question_block_7'        => array( 'bucket' => 'ui_settings', 'key' => 'quick_question_block_7' ),
      'custom_ai_chatbot_quick_question_block_8'        => array( 'bucket' => 'ui_settings', 'key' => 'quick_question_block_8' ),
      'custom_ai_chatbot_quick_question_block_9'        => array( 'bucket' => 'ui_settings', 'key' => 'quick_question_block_9' ),
      'custom_ai_chatbot_quick_question_block_10'       => array( 'bucket' => 'ui_settings', 'key' => 'quick_question_block_10' ),
      'custom_ai_chatbot_quick_questions_bar_bg_color'  => array( 'bucket' => 'ui_settings', 'key' => 'quick_questions_bar_bg_color' ),
      'custom_ai_chatbot_quick_questions_bar_text_color' => array( 'bucket' => 'ui_settings', 'key' => 'quick_questions_bar_text_color' ),
      'custom_ai_chatbot_quick_questions_item_bg_color' => array( 'bucket' => 'ui_settings', 'key' => 'quick_questions_item_bg_color' ),
      'custom_ai_chatbot_quick_questions_item_text_color' => array( 'bucket' => 'ui_settings', 'key' => 'quick_questions_item_text_color' ),
    );
  }

  /**
   * Resolve the chatbot model used by scoped admin option hooks.
   *
   * @return NinjaiBot_Chatbot_Model|null
   */
  protected function get_scoped_option_chatbot() {
    // is_admin() is also true for admin-ajax.php (including nopriv actions):
    // without this guard an unauthenticated request could POST an arbitrary
    // chatbot_id and have legacy option reads served from that chatbot's
    // config (disabled bots, require_login/gdpr flags, API keys).
    if ( ! current_user_can( 'manage_options' ) ) {
      return null;
    }

    if ( isset( $_POST['chatbot_id'] ) ) {
      $chatbot_id = absint( wp_unslash( $_POST['chatbot_id'] ) );
      $manager = $this->get_chatbot_manager();
      if ( $manager instanceof NinjaiBot_Chatbot_Manager && $chatbot_id > 0 ) {
        $chatbot = $manager->get_chatbot( $chatbot_id );
        if ( $chatbot instanceof NinjaiBot_Chatbot_Model ) {
          return $chatbot;
        }
      }
    }

    if ( ! $this->is_chatbot_scoped_page( isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '' ) ) {
      return null;
    }

    return $this->get_current_chatbot();
  }

  /**
   * Read a chatbot-scoped option value.
   *
   * @param mixed  $pre_option Existing short-circuit value.
   * @param string $option     Option name.
   * @return mixed
   */
  public function filter_chatbot_scoped_option( $pre_option, $option, $default_value = false ) {
    $map = $this->get_chatbot_scoped_option_map();
    if ( ! isset( $map[ $option ] ) ) {
      return $pre_option;
    }

    $chatbot = $this->get_scoped_option_chatbot();
    if ( ! $chatbot instanceof NinjaiBot_Chatbot_Model ) {
      return $pre_option;
    }

    $bucket = $map[ $option ]['bucket'];
    $key = $map[ $option ]['key'];
    $bucket_values = 'api_settings' === $bucket ? $chatbot->get_api_settings() : ( 'ui_settings' === $bucket ? $chatbot->get_ui_settings() : $chatbot->get_configuration() );

    if ( is_array( $bucket_values ) && array_key_exists( $key, $bucket_values ) ) {
      return $bucket_values[ $key ];
    }

    return $pre_option;
  }

  /**
   * Persist chatbot-scoped option updates into the chatbot record.
   *
   * @param mixed  $value     New option value.
   * @param mixed  $old_value Previous option value.
   * @param string $option    Option name.
   * @return mixed
   */
  public function filter_update_chatbot_scoped_option( $value, $old_value, $option ) {
    $map = $this->get_chatbot_scoped_option_map();
    if ( ! isset( $map[ $option ] ) || empty( $_POST['chatbot_id'] ) ) {
      return $value;
    }

    // Same admin-ajax exposure as get_scoped_option_chatbot(): only admins
    // may redirect option updates into a chatbot record chosen via POST.
    if ( ! current_user_can( 'manage_options' ) ) {
      return $value;
    }

    // Only route Settings API submissions after verifying their own nonce.
    // update_option() can also run during bootstrap, cron, or unrelated requests.
    $option_page = isset( $_POST['option_page'] ) ? sanitize_key( wp_unslash( $_POST['option_page'] ) ) : '';
    $settings_groups = array(
      'custom_ai_chatbot_settings_group_api',
      'custom_ai_chatbot_settings_group_display',
      'custom_ai_chatbot_settings_group_base_prompt',
      'custom_ai_chatbot_settings_group_training',
      'custom_ai_chatbot_settings_group_appearance',
      'custom_ai_chatbot_settings_group_gdpr',
      'ninjaibot_content_blocks_quick_questions',
    );
    // Two independent gates, each returning on its own: the option page must be
    // one of ours, and the Settings API nonce for exactly that page must verify.
    if ( ! in_array( $option_page, $settings_groups, true ) ) {
      return $value;
    }

    $nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
    if ( '' === $nonce ) {
      return $value;
    }

    $nonce_valid = wp_verify_nonce( $nonce, $option_page . '-options' );
    if ( false === $nonce_valid ) {
      return $value;
    }

    $chatbot_id = absint( wp_unslash( $_POST['chatbot_id'] ) );
    if ( $chatbot_id <= 0 ) {
      return $value;
    }

    $manager = $this->get_chatbot_manager();
    if ( ! $manager instanceof NinjaiBot_Chatbot_Manager ) {
      return $value;
    }

    $chatbot = $manager->get_chatbot( $chatbot_id );
    if ( ! $chatbot instanceof NinjaiBot_Chatbot_Model ) {
      return $value;
    }

    $payload = $chatbot->to_array();
    $bucket = $map[ $option ]['bucket'];
    $key = $map[ $option ]['key'];

    if ( ! isset( $payload[ $bucket ] ) || ! is_array( $payload[ $bucket ] ) ) {
      $payload[ $bucket ] = array();
    }

    $payload[ $bucket ][ $key ] = $value;

    // Appearance owns these slots after an explicit edit. Templates also write
    // configuration.opening_messages, which otherwise masks the updated UI.
    // Keep the UI slots authoritative (including empty slots and their i18n keys).
    if ( 'ui_settings' === $bucket && in_array( $key, array( 'opening_message_1', 'opening_message_2', 'opening_message_3' ), true ) ) {
      $payload['configuration']['opening_messages'] = array();
    }
    if ( 'ui_settings' === $bucket && 'opening_message_mode' === $key ) {
      $payload['configuration']['opening_message_mode'] = $value;
    }

    $manager->update_chatbot(
      $chatbot_id,
      array(
        'name'          => $chatbot->get_name(),
        'status'        => $chatbot->get_status(),
        'configuration' => isset( $payload['configuration'] ) && is_array( $payload['configuration'] ) ? $payload['configuration'] : array(),
        'api_settings'  => isset( $payload['api_settings'] ) && is_array( $payload['api_settings'] ) ? $payload['api_settings'] : array(),
        'ui_settings'   => isset( $payload['ui_settings'] ) && is_array( $payload['ui_settings'] ) ? $payload['ui_settings'] : array(),
      )
    );

    return $value;
  }

  /* ==========================================================================
     Metodi per il rendering delle pagine di amministrazione
     ========================================================================== */
  public function settings_page() {
    include NINJAIBOT_PLUGIN_DIR . 'templates/admin/settings-page.php';
  }

  public function sources_page() {
    $active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'base_prompt';
    $knowledge_base_view_data = 'knowledge_base' === $active_tab
      ? wp_parse_args( $this->get_knowledge_base_view_data(), $this->get_default_knowledge_base_view_data() )
      : array();
    include NINJAIBOT_PLUGIN_DIR . 'templates/admin/sources-page.php';
  }

  public function appearance_page() {
    include NINJAIBOT_PLUGIN_DIR . 'templates/admin/appearance-page.php';
  }

  public function content_blocks_page() {
    $active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'quick_questions';
    include NINJAIBOT_PLUGIN_DIR . 'templates/admin/content-blocks-page.php';
  }

  /**
   * Build Knowledge Base tab data.
   *
   * @return array<string, mixed>
   */
  protected function get_knowledge_base_view_data() {
    global $wpdb;

    $chatbot_id        = $this->get_current_chatbot_id();
    $docs_table        = $wpdb->prefix . 'ninjaibot_kb_docs';
    $chunks_table      = $wpdb->prefix . 'ninjaibot_kb_chunks';
    $docs_exists       = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $docs_table ) ) === $docs_table );
    $chunks_exists     = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $chunks_table ) ) === $chunks_table );
    $docs_has_chatbot_id   = $docs_exists && function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $docs_table, 'chatbot_id' );
    $chunks_has_chatbot_id = $chunks_exists && function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $chunks_table, 'chatbot_id' );

    $docs_count          = 0;
    $chunks_count        = 0;
    $training_docs_count = 0;
    $wp_docs_count       = 0;
    $url_docs_count      = 0;

    if ( $docs_exists ) {
      if ( $docs_has_chatbot_id && $chatbot_id > 0 ) {
        $docs_count          = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $docs_table WHERE chatbot_id = %d", $chatbot_id ) );
        $training_docs_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $docs_table WHERE source_type = 'option' AND chatbot_id = %d", $chatbot_id ) );
        $wp_docs_count       = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $docs_table WHERE source_type = 'post' AND chatbot_id = %d", $chatbot_id ) );
        $url_docs_count      = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $docs_table WHERE source_type = 'url' AND chatbot_id = %d", $chatbot_id ) );
      } else {
        $docs_count          = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $docs_table" );
        $training_docs_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $docs_table WHERE source_type = 'option'" );
        $wp_docs_count       = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $docs_table WHERE source_type = 'post'" );
        $url_docs_count      = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $docs_table WHERE source_type = 'url'" );
      }
    }

    if ( $chunks_exists ) {
      if ( $chunks_has_chatbot_id && $chatbot_id > 0 ) {
        $chunks_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $chunks_table WHERE chatbot_id = %d", $chatbot_id ) );
      } else {
        $chunks_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $chunks_table" );
      }
    }

    $training_data  = function_exists( 'ninjaibot_get_kb_config_value' ) ? (string) ninjaibot_get_kb_config_value( $chatbot_id, 'training_data', 'custom_ai_chatbot_training_data', '' ) : (string) get_option( 'custom_ai_chatbot_training_data', '' );
    $training_chars = strlen( $training_data );
    $training_hash  = function_exists( 'ninjaibot_get_kb_config_value' ) ? (string) ninjaibot_get_kb_config_value( $chatbot_id, 'kb_training_hash', 'ninjaibot_kb_training_hash', '' ) : (string) get_option( 'ninjaibot_kb_training_hash', '' );

    $public_post_types = get_post_types( array( 'public' => true ), 'objects' );
    if ( isset( $public_post_types['attachment'] ) ) {
      unset( $public_post_types['attachment'] );
    }

    $selected_post_types = function_exists( 'ninjaibot_get_kb_config_value' ) ? (array) ninjaibot_get_kb_config_value( $chatbot_id, 'kb_post_types', 'ninjaibot_kb_post_types', array( 'page', 'post' ) ) : (array) get_option( 'ninjaibot_kb_post_types', array( 'page', 'post' ) );
    if ( empty( $selected_post_types ) ) {
      $selected_post_types = array( 'page', 'post' );
    }

    $kb_languages = function_exists( 'ninjaibot_get_active_content_languages' ) ? ninjaibot_get_active_content_languages() : array();
    $kb_language  = function_exists( 'ninjaibot_get_kb_language' ) ? ninjaibot_get_kb_language( $chatbot_id ) : '';

    $post_type_counts = array();
    if ( '' !== $kb_language && function_exists( 'ninjaibot_add_kb_language_query_args' ) ) {
      // wp_count_posts() cannot filter by language: count with a
      // language-aware query so the numbers match what gets indexed.
      $count_previous_language = ninjaibot_switch_kb_language( $kb_language );
      foreach ( array_keys( $public_post_types ) as $pt_slug ) {
        $count_query = new WP_Query( ninjaibot_add_kb_language_query_args( array(
          'post_type'              => $pt_slug,
          'post_status'            => 'publish',
          'posts_per_page'         => 1,
          'fields'                 => 'ids',
          'update_post_meta_cache' => false,
          'update_post_term_cache' => false,
        ), $kb_language ) );
        $post_type_counts[ $pt_slug ] = (int) $count_query->found_posts;
      }
      ninjaibot_restore_kb_language( $count_previous_language );
    } else {
      foreach ( array_keys( $public_post_types ) as $pt_slug ) {
        $count_obj = wp_count_posts( $pt_slug );
        $post_type_counts[ $pt_slug ] = isset( $count_obj->publish ) ? (int) $count_obj->publish : 0;
      }
    }
    $training_char_limit = 100000;

    $selected_posts = function_exists( 'ninjaibot_get_kb_config_value' ) ? (array) ninjaibot_get_kb_config_value( $chatbot_id, 'kb_selected_posts', 'ninjaibot_kb_selected_posts', array() ) : (array) get_option( 'ninjaibot_kb_selected_posts', array() );
    $selected_posts = array_values( array_unique( array_filter( array_map( 'intval', $selected_posts ) ) ) );

    $kb_previous_language = function_exists( 'ninjaibot_switch_kb_language' ) ? ninjaibot_switch_kb_language( $kb_language ) : null;
    $available_posts_args = array(
      'post_type'      => array( 'page', 'post' ),
      'post_status'    => 'publish',
      'posts_per_page' => 300,
      'orderby'        => 'title',
      'order'          => 'ASC',
      'fields'         => 'ids',
      'no_found_rows'  => true,
    );
    if ( function_exists( 'ninjaibot_add_kb_language_query_args' ) ) {
      $available_posts_args = ninjaibot_add_kb_language_query_args( $available_posts_args, $kb_language );
    }
    $available_posts = get_posts( $available_posts_args );
    if ( function_exists( 'ninjaibot_restore_kb_language' ) ) {
      ninjaibot_restore_kb_language( $kb_previous_language );
    }

    $url_docs = array();
    if ( $docs_exists ) {
      if ( $docs_has_chatbot_id && $chatbot_id > 0 ) {
        $url_docs = $wpdb->get_results(
          $wpdb->prepare( "SELECT id, source_key, title, updated_at FROM $docs_table WHERE source_type = 'url' AND chatbot_id = %d ORDER BY updated_at DESC LIMIT 200", $chatbot_id ),
          ARRAY_A
        );
      } else {
        $url_docs = $wpdb->get_results(
          "SELECT id, source_key, title, updated_at FROM $docs_table WHERE source_type = 'url' ORDER BY updated_at DESC LIMIT 200",
          ARRAY_A
        );
      }
    }

    $indexed_docs = array();
    if ( $docs_exists ) {
      if ( $chunks_exists ) {
        $indexed_select = "SELECT d.id, d.source_key, d.source_type, d.title, d.updated_at, COUNT(c.id) AS chunk_count FROM $docs_table d LEFT JOIN $chunks_table c ON c.doc_id = d.id";
        $indexed_tail   = ' GROUP BY d.id ORDER BY d.updated_at DESC LIMIT 200';
      } else {
        $indexed_select = "SELECT d.id, d.source_key, d.source_type, d.title, d.updated_at, 0 AS chunk_count FROM $docs_table d";
        $indexed_tail   = ' ORDER BY d.updated_at DESC LIMIT 200';
      }

      if ( $docs_has_chatbot_id && $chatbot_id > 0 ) {
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
        $indexed_docs = $wpdb->get_results( $wpdb->prepare( $indexed_select . ' WHERE d.chatbot_id = %d' . $indexed_tail, $chatbot_id ), ARRAY_A );
      } else {
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
        $indexed_docs = $wpdb->get_results( $indexed_select . $indexed_tail, ARRAY_A );
      }

      if ( ! is_array( $indexed_docs ) ) {
        $indexed_docs = array();
      }

      $doc_previews = array();
      if ( $chunks_exists && ! empty( $indexed_docs ) ) {
        $doc_ids      = array_map( static function( $row ) { return (int) $row['id']; }, $indexed_docs );
        $placeholders = implode( ',', array_fill( 0, count( $doc_ids ), '%d' ) );
        $preview_rows = $wpdb->get_results(
          $wpdb->prepare( "SELECT doc_id, chunk_index, SUBSTRING(chunk_text, 1, 400) AS preview, chunk_length FROM $chunks_table WHERE doc_id IN ($placeholders) AND chunk_index < 3 ORDER BY doc_id ASC, chunk_index ASC", $doc_ids ),
          ARRAY_A
        );

        if ( is_array( $preview_rows ) ) {
          foreach ( $preview_rows as $preview_row ) {
            $doc_previews[ (int) $preview_row['doc_id'] ][] = array(
              'text'   => (string) $preview_row['preview'],
              'length' => (int) $preview_row['chunk_length'],
            );
          }
        }
      }

      foreach ( $indexed_docs as &$indexed_doc ) {
        $indexed_doc['chunk_previews'] = isset( $doc_previews[ (int) $indexed_doc['id'] ] ) ? $doc_previews[ (int) $indexed_doc['id'] ] : array();
      }
      unset( $indexed_doc );
    }

    $url_map = function_exists( 'ninjaibot_get_kb_config_value' ) ? ninjaibot_get_kb_config_value( $chatbot_id, 'kb_url_map', 'ninjaibot_kb_url_map', array() ) : get_option( 'ninjaibot_kb_url_map', array() );
    if ( ! is_array( $url_map ) ) {
      $url_map = array();
    }

    $excluded_sources = function_exists( 'ninjaibot_get_kb_config_value' ) ? (array) ninjaibot_get_kb_config_value( $chatbot_id, 'kb_excluded_sources', 'ninjaibot_kb_excluded_sources', array() ) : (array) get_option( 'ninjaibot_kb_excluded_sources', array() );
    $excluded_sources = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $excluded_sources ) ) ) );

    $queue_state          = function_exists( 'ninjaibot_get_kb_reindex_queue_state' ) ? ninjaibot_get_kb_reindex_queue_state() : array();
    $queue_jobs           = isset( $queue_state['jobs'] ) && is_array( $queue_state['jobs'] ) ? $queue_state['jobs'] : array();
    $queue_current_job    = isset( $queue_state['current_job'] ) && is_array( $queue_state['current_job'] ) ? $queue_state['current_job'] : array();
    $queue_last_completed = isset( $queue_state['last_completed'] ) && is_array( $queue_state['last_completed'] ) ? $queue_state['last_completed'] : array();
    $queue_failed_job     = isset( $queue_state['failed_job'] ) && is_array( $queue_state['failed_job'] ) ? $queue_state['failed_job'] : array();
    $queue_updated_at     = isset( $queue_state['updated_at'] ) ? (string) $queue_state['updated_at'] : '';

    $queue_scope_for_chatbot = static function( $job ) use ( $chatbot_id ) {
      if ( ! is_array( $job ) ) {
        return false;
      }

      $job_chatbot_id = isset( $job['chatbot_id'] ) ? absint( $job['chatbot_id'] ) : 0;
      return $job_chatbot_id === $chatbot_id;
    };

    $queue_filtered_jobs          = array_values( array_filter( $queue_jobs, $queue_scope_for_chatbot ) );
    $queue_current_matches_chatbot = ! empty( $queue_current_job ) && $queue_scope_for_chatbot( $queue_current_job );
    $queue_last_matches_chatbot    = ! empty( $queue_last_completed ) && isset( $queue_last_completed['job'] ) && $queue_scope_for_chatbot( $queue_last_completed['job'] );
    $queue_pending_count           = count( $queue_filtered_jobs );
    $queue_current_scope           = $queue_current_matches_chatbot && isset( $queue_current_job['scope'] ) ? sanitize_key( (string) $queue_current_job['scope'] ) : '';
    $queue_current_scope_label     = ( $queue_current_scope && function_exists( 'ninjaibot_format_kb_reindex_scope_label' ) ) ? ninjaibot_format_kb_reindex_scope_label( $queue_current_scope ) : '';
    $queue_current_chunk_size      = $queue_current_matches_chatbot && isset( $queue_current_job['post_ids'] ) && is_array( $queue_current_job['post_ids'] ) ? count( $queue_current_job['post_ids'] ) : 0;
    $queue_next_scope              = ! empty( $queue_filtered_jobs ) && isset( $queue_filtered_jobs[0]['scope'] ) ? sanitize_key( (string) $queue_filtered_jobs[0]['scope'] ) : '';
    $queue_next_scope_label        = ( $queue_next_scope && function_exists( 'ninjaibot_format_kb_reindex_scope_label' ) ) ? ninjaibot_format_kb_reindex_scope_label( $queue_next_scope ) : '';
    $queue_last_result             = $queue_last_matches_chatbot && isset( $queue_last_completed['result'] ) && is_array( $queue_last_completed['result'] ) ? $queue_last_completed['result'] : array();
    $queue_last_scope              = $queue_last_matches_chatbot && isset( $queue_last_completed['job']['scope'] ) ? sanitize_key( (string) $queue_last_completed['job']['scope'] ) : '';
    $queue_last_scope_label        = ( $queue_last_scope && function_exists( 'ninjaibot_format_kb_reindex_scope_label' ) ) ? ninjaibot_format_kb_reindex_scope_label( $queue_last_scope ) : '';
    $queue_last_message            = isset( $queue_last_result['message'] ) ? sanitize_text_field( (string) $queue_last_result['message'] ) : '';
    $queue_failed_matches_chatbot  = ! empty( $queue_failed_job ) && isset( $queue_failed_job['job'] ) && $queue_scope_for_chatbot( $queue_failed_job['job'] );
    $queue_failed_result           = $queue_failed_matches_chatbot && isset( $queue_failed_job['result'] ) && is_array( $queue_failed_job['result'] ) ? $queue_failed_job['result'] : array();
    $queue_failed_scope            = $queue_failed_matches_chatbot && isset( $queue_failed_job['job']['scope'] ) ? sanitize_key( (string) $queue_failed_job['job']['scope'] ) : '';
    $queue_failed_scope_label      = ( $queue_failed_scope && function_exists( 'ninjaibot_format_kb_reindex_scope_label' ) ) ? ninjaibot_format_kb_reindex_scope_label( $queue_failed_scope ) : '';
    $queue_failed_message          = isset( $queue_failed_result['message'] ) ? sanitize_text_field( (string) $queue_failed_result['message'] ) : '';
    $queue_failed_at               = $queue_failed_matches_chatbot && isset( $queue_failed_job['failed_at'] ) ? sanitize_text_field( (string) $queue_failed_job['failed_at'] ) : '';
    $queue_failed_retry_count      = $queue_failed_matches_chatbot && isset( $queue_failed_job['retry_count'] ) ? absint( $queue_failed_job['retry_count'] ) : 0;
    $queue_last_finished_at        = $queue_last_matches_chatbot && isset( $queue_last_completed['finished_at'] ) ? sanitize_text_field( (string) $queue_last_completed['finished_at'] ) : '';
    $queue_status                  = 'idle';

    if ( $queue_failed_matches_chatbot ) {
      $queue_status = 'failed';
    } elseif ( $queue_current_matches_chatbot ) {
      $queue_status = 'running';
    } elseif ( $queue_pending_count > 0 ) {
      $queue_status = 'queued';
    }

    $queue_progress_source     = $queue_current_matches_chatbot ? $queue_current_job : ( $queue_last_matches_chatbot ? $queue_last_completed['job'] : array() );
    $queue_progress            = function_exists( 'ninjaibot_get_kb_reindex_job_progress' ) ? ninjaibot_get_kb_reindex_job_progress( $queue_progress_source ) : array();
    $queue_progress_total      = isset( $queue_progress['total'] ) ? absint( $queue_progress['total'] ) : 0;
    $queue_progress_position   = isset( $queue_progress['position'] ) ? absint( $queue_progress['position'] ) : 0;
    $queue_progress_percentage = isset( $queue_progress['percentage'] ) ? absint( $queue_progress['percentage'] ) : 0;
    $queue_progress_label      = isset( $queue_progress['label'] ) ? sanitize_text_field( (string) $queue_progress['label'] ) : '';
    $queue_completed_chunks    = 0;

    if ( $queue_current_matches_chatbot ) {
      $queue_completed_chunks = max( 0, $queue_progress_position - 1 );
    } elseif ( 'idle' === $queue_status ) {
      $queue_completed_chunks = $queue_progress_total > 0 ? $queue_progress_total : 0;
    }

    $queue_remaining_chunks   = $queue_progress_total > 0 ? max( 0, $queue_progress_total - $queue_completed_chunks - ( 'running' === $queue_status ? 1 : 0 ) ) : $queue_pending_count;
    $queue_progress_text      = '-';

    if ( $queue_progress_total > 0 ) {
      if ( 'running' === $queue_status ) {
        $queue_progress_text = sprintf( '%1$s (%2$d%%)', $queue_progress_label ? $queue_progress_label : sprintf( /* translators: 1: current chunk number, 2: total number of chunks. */ __( 'Chunk %1$d of %2$d', 'botshido' ), $queue_progress_position, $queue_progress_total ), $queue_progress_percentage );
      } elseif ( 'queued' === $queue_status ) {
        $queue_progress_text = sprintf( /* translators: 1: number of chunks. */ __( 'Queued %1$d chunk(s)', 'botshido' ), $queue_progress_total );
      } elseif ( 'failed' === $queue_status ) {
        $queue_progress_text = sprintf( /* translators: 1: label of the failed chunk. */ __( 'Paused after %1$s', 'botshido' ), $queue_progress_label ? $queue_progress_label : __( 'a failed chunk', 'botshido' ) );
      } else {
        $queue_progress_text = sprintf( /* translators: 1: number of chunks. */ __( 'Completed %1$d chunk(s)', 'botshido' ), $queue_progress_total );
      }
    }

    $queue_refresh_url          = remove_query_arg( array( '_wp_http_referer', 'updated' ) );
    $queue_auto_refresh_seconds = in_array( $queue_status, array( 'running', 'queued' ), true ) ? 15 : 0;
    $msg                        = NinjaiBot_Admin_Chatbot_Context::get_request_notice( 'msg', true );
    $msg_text                   = NinjaiBot_Admin_Chatbot_Context::get_request_notice( 'message', true );

    return compact(
      'chatbot_id',
      'docs_count',
      'chunks_count',
      'training_docs_count',
      'wp_docs_count',
      'url_docs_count',
      'excluded_sources',
      'training_chars',
      'training_hash',
      'public_post_types',
      'selected_post_types',
      'selected_posts',
      'available_posts',
      'kb_languages',
      'kb_language',
      'url_docs',
      'url_map',
      'indexed_docs',
      'queue_updated_at',
      'queue_pending_count',
      'queue_current_scope_label',
      'queue_current_chunk_size',
      'queue_next_scope_label',
      'queue_last_scope_label',
      'queue_last_message',
      'queue_failed_scope_label',
      'queue_failed_message',
      'queue_failed_at',
      'queue_failed_retry_count',
      'queue_last_finished_at',
      'queue_status',
      'queue_progress_total',
      'queue_progress_percentage',
      'queue_progress_text',
      'queue_remaining_chunks',
      'queue_refresh_url',
      'queue_auto_refresh_seconds',
      'msg',
      'msg_text',
      'post_type_counts',
      'training_char_limit'
    );
  }

  /**
   * Return safe default data for the Knowledge Base tab.
   *
   * @return array<string, mixed>
   */
  protected function get_default_knowledge_base_view_data() {
    return array(
      'chatbot_id'                => $this->get_current_chatbot_id(),
      'docs_count'                => 0,
      'chunks_count'              => 0,
      'training_docs_count'       => 0,
      'wp_docs_count'             => 0,
      'url_docs_count'            => 0,
      'excluded_sources'          => array(),
      'training_chars'            => 0,
      'training_hash'             => '',
      'public_post_types'         => array(),
      'selected_post_types'       => array( 'page', 'post' ),
      'selected_posts'            => array(),
      'available_posts'           => array(),
      'kb_languages'              => array(),
      'kb_language'               => '',
      'url_docs'                  => array(),
      'url_map'                   => array(),
      'indexed_docs'              => array(),
      'queue_updated_at'          => '',
      'queue_pending_count'       => 0,
      'queue_current_scope_label' => '',
      'queue_current_chunk_size'  => 0,
      'queue_next_scope_label'    => '',
      'queue_last_scope_label'    => '',
      'queue_last_message'        => '',
      'queue_failed_scope_label'  => '',
      'queue_failed_message'      => '',
      'queue_failed_at'           => '',
      'queue_failed_retry_count'  => 0,
      'queue_last_finished_at'    => '',
      'queue_status'              => 'idle',
      'queue_progress_total'      => 0,
      'queue_progress_percentage' => 0,
      'queue_progress_text'       => '-',
      'queue_remaining_chunks'    => 0,
      'queue_refresh_url'         => remove_query_arg( array( '_wp_http_referer', 'updated' ) ),
      'queue_auto_refresh_seconds'=> 0,
      'msg'                       => '',
      'msg_text'                  => '',
      'post_type_counts'          => array(),
      'training_char_limit'       => 100000,
    );
  }

  /**
   * Render the currently selected chatbot inside the admin preview page.
   *
   * @return string
   */
  public function render_current_chatbot_preview() {
    $plugin = class_exists( 'NinjaiBot_Plugin' ) ? NinjaiBot_Plugin::get_instance() : null;
    if ( ! $plugin instanceof NinjaiBot_Plugin ) {
      return '';
    }

    $public_module = $plugin->get_public_module();
    if ( ! $public_module instanceof NinjaiBot_Public ) {
      return '';
    }

    $chatbot = $this->get_current_chatbot();
    if ( ! $chatbot instanceof NinjaiBot_Chatbot_Model || ! $chatbot->is_active() ) {
      return '';
    }

    $public_module->enqueue_assets();

    return $public_module->get_renderer()->render( $chatbot );
  }

  public function render_chatbot_test_page() {
    include NINJAIBOT_PLUGIN_DIR . 'templates/admin/chatbot-test-page.php';
  }

  /* ==========================================================================
     Enqueue di script e stili per l'admin
     ========================================================================== */

  public function enqueue_admin_scripts( $hook ) {
    if ( strpos( $hook, 'botshido' ) === false ) {
      return;
    }

    $admin_vars = array(
      'ajax_url' => admin_url( 'admin-ajax.php' ),
      'nonce'    => wp_create_nonce( 'ninjaibot_admin_nonce' ),
    );

    wp_enqueue_media();
    wp_enqueue_script( 'jquery-ui-tabs' );
    wp_enqueue_script( 'wp-color-picker' );
    wp_enqueue_style( 'wp-color-picker' );
    wp_enqueue_script( 'ninjaibot-admin-script', NINJAIBOT_PLUGIN_URL . 'assets/js/ninjaibot-admin.js', array( 'jquery', 'wp-color-picker' ), ninjaibot_asset_version( 'assets/js/ninjaibot-admin.js' ), true );
    wp_enqueue_style( 'ninjaibot-admin-styles', NINJAIBOT_PLUGIN_URL . 'assets/css/ninjaibot-admin.css', array(), ninjaibot_asset_version( 'assets/css/ninjaibot-admin.css' ) );

    // Media-uploader strings are referenced unconditionally by ninjaibot-admin.js
    // (e.g. the operator-avatar uploader on the Settings → Human Handoff tab), so
    // they must be localized on every ninjaibot admin page, not only Appearance.
    wp_localize_script( 'ninjaibot-admin-script', 'ninjaibot_admin_strings', array(
      'use_this_image' => __( 'Use this image', 'botshido' ),
      'use_this_audio_file' => __( 'Use this audio file', 'botshido' ),
      'choose_or_upload_fab_icon' => __( 'Choose or upload the floating icon', 'botshido' ),
      'choose_or_upload_bot_avatar' => __( 'Choose or upload the chatbot\'s avatar', 'botshido' ),
      'choose_or_upload_user_avatar' => __( 'Choose or upload the visitor\'s avatar', 'botshido' ),
      'choose_or_upload_side_avatar' => __( 'Choose or upload the side avatar', 'botshido' ),
      'choose_or_upload_topbar_icon' => __( 'Choose or upload the topbar icon', 'botshido' ),
      'choose_or_upload_notification_sound' => __( 'Choose or upload the notification sound file', 'botshido' ),
      'choose_or_upload_operator_avatar' => __( 'Choose or upload the operator avatar', 'botshido' ),
    ) );
    $admin_vars['default_operator_avatar'] = NINJAIBOT_PLUGIN_URL . 'assets/public/images/operator-avatar.webp';

    // Se siamo nella pagina Appearance...
    if ( isset( $_GET['page'] ) && 'botshido-appearance' === sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
      // The static preview reuses the frontend element IDs, so it needs the
      // frontend stylesheet plus the option-driven inline colors below.
      wp_enqueue_style( 'ninjaibot-styles', NINJAIBOT_PLUGIN_URL . 'assets/public/css/ninjaibot.css', array(), NINJAIBOT_VERSION );
      $this->enqueue_chatbot_inline_styles();
      $admin_vars['default_fab_icon']       = NINJAIBOT_PLUGIN_URL . 'assets/public/images/bot-bubble.webp';
      $admin_vars['default_bot_avatar']    = NINJAIBOT_PLUGIN_URL . 'assets/public/images/bot-avatar.webp';
      $admin_vars['default_user_avatar']   = NINJAIBOT_PLUGIN_URL . 'assets/public/images/user-avatar.webp';
      $admin_vars['default_side_avatar']   = NINJAIBOT_PLUGIN_URL . 'assets/public/images/side-avatar.webp';
      $admin_vars['default_topbar_icon']   = NINJAIBOT_PLUGIN_URL . 'assets/public/images/chat-icon.webp';
      $admin_vars['default_notification_sound'] = NINJAIBOT_PLUGIN_URL . 'assets/public/sounds/notification.mp3';
    }

    // Pagina di test del chatbot
    // Pagina di test del chatbot: il rendering usa il nuovo frontend modulare,
    // quindi qui evitiamo di caricare anche il vecchio stack JS/CSS legacy.
    if ( 'botshido_page_botshido-chatbot-test' === $hook ) {
      return;
    }

    // Localizzazione ajax_url per ninjaibot-admin-script
    wp_localize_script( 'ninjaibot-admin-script', 'ninjaibot_admin_vars', $admin_vars );
  }

  /**
   * Inline color styles for the Appearance-page preview, read from the global options.
   */
  private function enqueue_chatbot_inline_styles() {
    $chat_font_family = (string) get_option( 'custom_ai_chatbot_font_family', '' );
    $chat_font_family = trim( preg_replace( "/[^A-Za-z0-9,\s\"'-]/", '', $chat_font_family ) );
    if ( '' === $chat_font_family ) {
      $chat_font_family = 'inherit';
    }
    $chat_font_size = (string) get_option( 'custom_ai_chatbot_font_size', '14px' );
    if ( ! preg_match( "/^\d+(?:\.\d+)?(?:px|em|rem|%)$/", $chat_font_size ) ) {
      $chat_font_size = '14px';
    }
    $topbar_bg_color = sanitize_hex_color( get_option( 'custom_ai_chatbot_topbar_bg_color', '#0073aa' ) );
    if ( ! $topbar_bg_color ) {
      $topbar_bg_color = '#0073aa';
    }
    $bot_message_bg_color = sanitize_hex_color( get_option( 'custom_ai_chatbot_bot_message_bg_color', '#f1f1f1' ) );
    if ( ! $bot_message_bg_color ) {
      $bot_message_bg_color = '#f1f1f1';
    }
    $user_message_bg_color = sanitize_hex_color( get_option( 'custom_ai_chatbot_user_message_bg_color', '#0073aa' ) );
    if ( ! $user_message_bg_color ) {
      $user_message_bg_color = '#0073aa';
    }
    $topbar_text_color = sanitize_hex_color( get_option( 'custom_ai_chatbot_topbar_text_color', '#ffffff' ) );
    if ( ! $topbar_text_color ) {
      $topbar_text_color = '#ffffff';
    }
    $bot_name_color = sanitize_hex_color( get_option( 'custom_ai_chatbot_bot_name_color', '#000000' ) );
    if ( ! $bot_name_color ) {
      $bot_name_color = '#000000';
    }
    $bot_text_color = sanitize_hex_color( get_option( 'custom_ai_chatbot_bot_text_color', '#000000' ) );
    if ( ! $bot_text_color ) {
      $bot_text_color = '#000000';
    }
    $user_name_color = sanitize_hex_color( get_option( 'custom_ai_chatbot_user_name_color', '#000000' ) );
    if ( ! $user_name_color ) {
      $user_name_color = '#000000';
    }
    $user_text_color = sanitize_hex_color( get_option( 'custom_ai_chatbot_user_text_color', '#ffffff' ) );
    if ( ! $user_text_color ) {
      $user_text_color = '#ffffff';
    }
    $chat_window_bg_color = sanitize_hex_color( get_option( 'custom_ai_chatbot_chat_window_bg_color', '#ffffff' ) );
    if ( ! $chat_window_bg_color ) {
      $chat_window_bg_color = '#ffffff';
    }

    $custom_css = "
    #ninjaibot-modal, #ninjaibot-modal * {
        font-family: {$chat_font_family};
        font-size: {$chat_font_size};
    }
    #ninjaibot-header {
        background-color: {$topbar_bg_color};
    }
    #ninjaibot-header,
    #ninjaibot-header h2,
    #ninjaibot-header #ninjaibot-title,
    #ninjaibot-header #ninjaibot-close {
        color: {$topbar_text_color};
    }
    #ninjaibot-chat-window {
        background-color: {$chat_window_bg_color};
    }
    .ninjaibot-bot-message .ninjaibot-message-name {
        color: {$bot_name_color};
    }
    .ninjaibot-bot-message p {
        background-color: {$bot_message_bg_color};
        color: {$bot_text_color};
    }
    .ninjaibot-user-message .ninjaibot-message-name {
        color: {$user_name_color};
    }
    .ninjaibot-user-message p {
        background-color: {$user_message_bg_color};
        color: {$user_text_color};
    }
    .ninjaibot-content-block {
        background-color: {$bot_message_bg_color};
        color: {$bot_text_color};
    }
    ";

    wp_add_inline_style( 'ninjaibot-styles', $custom_css );
  }

  /* ==========================================================================
     Altri metodi (ad es. stili inline, rendering test del chatbot, ecc.)
     ========================================================================== */

  public function admin_styles() {
    $css = '
      .chat-conversation {
        background-color: #fff;
        padding: 15px;
        border-radius: 5px;
        max-width: 800px;
      }
      .chat-conversation p {
        margin-bottom: 10px;
      }
      .chat-conversation p strong {
        display: inline-block;
        width: 80px;
      }';
    wp_register_style( 'botshido-legacy-admin-inline', false, array(), NINJAIBOT_VERSION );
    wp_enqueue_style( 'botshido-legacy-admin-inline' );
    wp_add_inline_style( 'botshido-legacy-admin-inline', $css );
  }

}


























