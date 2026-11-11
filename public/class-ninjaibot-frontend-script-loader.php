<?php

/**
 * Frontend script loader.
 *
 * @package Botshido
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Registers and enqueues public chat assets.
 */
class NinjaiBot_Frontend_Script_Loader {
    /**
     * Plugin version.
     *
     * @var string
     */
    protected $version;

    /**
     * Chatbot manager.
     *
     * @var NinjaiBot_Chatbot_Manager
     */
    protected $chatbot_manager;

    /**
     * Whether base globals have already been localized.
     *
     * @var bool
     */
    protected $localized = false;

    /**
     * Registered instance IDs.
     *
     * @var array<string, bool>
     */
    protected $registered_instances = array();

    /**
     * Constructor.
     *
     * @param string                    $version Plugin version.
     * @param NinjaiBot_Chatbot_Manager $chatbot_manager Chatbot manager.
     */
    public function __construct( $version, NinjaiBot_Chatbot_Manager $chatbot_manager ) {
        $this->version = $version;
        $this->chatbot_manager = $chatbot_manager;
    }

    /**
     * Register frontend assets.
     *
     * @return void
     */
    public function register_assets() {
        wp_register_style(
            'ninjaibot-chatbot-styles',
            NINJAIBOT_PLUGIN_URL . 'assets/public/css/ninjaibot.css',
            array(),
            $this->get_asset_version( NINJAIBOT_PLUGIN_DIR . 'assets/public/css/ninjaibot.css' )
        );
        wp_register_script(
            'ninjaibot-chatbot-marked',
            NINJAIBOT_PLUGIN_URL . 'assets/public/js/marked.umd.js',
            array(),
            '4.0.12',
            true
        );
        wp_register_script(
            'ninjaibot-chatbot-dompurify',
            NINJAIBOT_PLUGIN_URL . 'assets/public/js/purify.min.js',
            array(),
            '3.4.8',
            true
        );
        wp_register_script(
            'ninjaibot-chatbot-script',
            NINJAIBOT_PLUGIN_URL . 'assets/public/js/ninjaibot.js',
            array('jquery', 'ninjaibot-chatbot-marked', 'ninjaibot-chatbot-dompurify'),
            $this->get_asset_version( NINJAIBOT_PLUGIN_DIR . 'assets/public/js/ninjaibot.js' ),
            true
        );
    }

    /**
     * Enqueue assets for the given chatbot instance.
     *
     * @param NinjaiBot_Chatbot_Model $chatbot     Chatbot model.
     * @param string                  $instance_id Instance ID.
     * @return void
     */
    public function enqueue_for_chatbot( NinjaiBot_Chatbot_Model $chatbot, $instance_id = '', array $context = array() ) {
        $ui_settings = $chatbot->get_ui_settings();
        $instance_id = ( is_string( $instance_id ) && '' !== $instance_id ? $instance_id : 'ninjaibot-' . $chatbot->get_id() );
        $is_admin_test = is_admin() && isset( $_GET['page'] ) && 'botshido-chatbot-test' === sanitize_key( wp_unslash( $_GET['page'] ) );
        $context = wp_parse_args( $context, array(
            'include_switcher' => true,
        ) );
        $include_switcher = !empty( $context['include_switcher'] );
        wp_enqueue_style( 'ninjaibot-chatbot-styles' );
        wp_enqueue_script( 'jquery' );
        wp_enqueue_script( 'ninjaibot-chatbot-marked' );
        wp_enqueue_script( 'ninjaibot-chatbot-dompurify' );
        wp_enqueue_script( 'ninjaibot-chatbot-script' );
        $config = $this->build_runtime_payload(
            $chatbot,
            $instance_id,
            $is_admin_test,
            $include_switcher
        );
        // Explicit content-block links also work without the visible carousel.
        $config['block_switch_targets'] = $this->build_block_switch_targets( $is_admin_test );
        if ( !$this->localized ) {
            wp_localize_script( 'ninjaibot-chatbot-script', 'ninjaibot_vars', $config );
            wp_localize_script( 'ninjaibot-chatbot-script', 'ninjaibot_strings', array(
                'error_occurred'     => __( 'An error occurred.', 'botshido' ),
                'switch_unavailable' => __( 'This chatbot is currently unavailable.', 'botshido' ),
                'switch_current'     => __( 'You are already chatting with this assistant.', 'botshido' ),
                'request_timeout'    => __( 'The response is taking longer than expected. Reload the page to check the conversation before sending your message again.', 'botshido' ),
                'reset_confirm'      => __( 'Reset the current conversation?', 'botshido' ),
                'close_label'        => __( 'Close', 'botshido' ),
                'confirm_label'      => __( 'Confirm', 'botshido' ),
                'cancel_label'       => __( 'Cancel', 'botshido' ),
                'dialog_title'       => __( 'Confirm Action', 'botshido' ),
                'handoff_connecting' => __( "One moment, I'm checking whether an operator is available…", 'botshido' ),
                'handoff_resolved'   => __( 'The operator has closed the session. You can continue chatting with the assistant.', 'botshido' ),
                'disclaimer_title'   => __( 'Disclaimer', 'botshido' ),
                'disclaimer_text'    => sprintf( 
                    /* translators: %s: site name */
                    __( 'You are interacting with an AI-powered chatbot operated by %s. It may produce incorrect or incomplete information. Do not rely on its responses for medical, legal, financial, or other critical decisions — always verify with a qualified professional. (EU AI Act, Art. 50)', 'botshido' ),
                    get_bloginfo( 'name' )
                 ),
            ) );
            wp_localize_script( 'ninjaibot-chatbot-script', 'ninjaibot_auto_open_vars', array(
                'auto_open_enabled' => $config['auto_open_enabled'],
                'auto_open_delay'   => $config['auto_open_delay'],
            ) );
            $this->localized = true;
        }
        if ( !isset( $this->registered_instances[$instance_id] ) ) {
            wp_add_inline_script( 'ninjaibot-chatbot-script', 'window.ninjaibot_runtime = window.ninjaibot_runtime || { instances: {} }; window.ninjaibot_runtime.instances[' . wp_json_encode( $instance_id ) . '] = ' . wp_json_encode( $config ) . ';', 'before' );
            $this->registered_instances[$instance_id] = true;
        }
        wp_add_inline_style( 'ninjaibot-chatbot-styles', $this->build_inline_styles( $ui_settings, $instance_id ) );
    }

    /**
     * Get configured opening messages with legacy UI fallback.
     *
     * Delegates to ninjaibot_resolve_opening_messages() so that the runtime
     * payload and the chat endpoint (which validates the opener the browser
     * claims to have shown) always resolve the same list.
     *
     * @param array<string, mixed> $configuration Chatbot configuration.
     * @param array<string, mixed> $ui_settings   Chatbot UI settings.
     * @param int                  $chatbot_id    Chatbot ID (for string translation).
     * @return array<int, string>
     */
    protected function get_opening_messages( array $configuration, array $ui_settings, $chatbot_id = 0 ) {
        return ninjaibot_runtime_opening_variants( ninjaibot_resolve_opening_messages( $configuration, $ui_settings, $chatbot_id ) );
    }

    /**
     * Get opening message mode with legacy UI fallback.
     *
     * @param array<string, mixed> $configuration Chatbot configuration.
     * @param array<string, mixed> $ui_settings   Chatbot UI settings.
     * @return string
     */
    protected function get_opening_message_mode( array $configuration, array $ui_settings ) {
        $mode = ( isset( $configuration['opening_message_mode'] ) ? $configuration['opening_message_mode'] : '' );
        if ( '' === $mode && isset( $ui_settings['opening_message_mode'] ) ) {
            $mode = $ui_settings['opening_message_mode'];
        }
        if ( '' === $mode ) {
            $mode = get_option( 'custom_ai_chatbot_opening_message_mode', 'random' );
        }
        $mode = ( is_string( $mode ) ? sanitize_key( $mode ) : '' );
        return ( in_array( $mode, array('random', 'rotate'), true ) ? $mode : 'random' );
    }

    /**
     * Get teaser bubble enabled state with legacy fallback.
     *
     * @param array<string, mixed> $configuration Chatbot configuration.
     * @param array<string, mixed> $ui_settings   Chatbot UI settings.
     * @param bool                 $is_admin_test Whether admin preview is active.
     * @return int
     */
    protected function get_auto_open_enabled( array $configuration, array $ui_settings, $is_admin_test = false ) {
        $auto_open_value = ( array_key_exists( 'auto_open_enabled', $ui_settings ) ? (int) $ui_settings['auto_open_enabled'] : null );
        if ( null === $auto_open_value && array_key_exists( 'auto_open_enabled', $configuration ) ) {
            $auto_open_value = (int) $configuration['auto_open_enabled'];
        }
        if ( null === $auto_open_value ) {
            $auto_open_value = (int) get_option( 'custom_ai_chatbot_auto_open_enabled', 0 );
        }
        return ( $auto_open_value > 0 ? 1 : 0 );
    }

    /**
     * Get teaser bubble delay with legacy fallback.
     *
     * @param array<string, mixed> $configuration Chatbot configuration.
     * @param array<string, mixed> $ui_settings   Chatbot UI settings.
     * @return int
     */
    protected function get_auto_open_delay( array $configuration, array $ui_settings, $is_admin_test = false ) {
        $delay = ( array_key_exists( 'auto_open_delay', $ui_settings ) ? (int) $ui_settings['auto_open_delay'] : null );
        if ( null === $delay && array_key_exists( 'auto_open_delay', $configuration ) ) {
            $delay = (int) $configuration['auto_open_delay'];
        }
        if ( null === $delay ) {
            $delay = (int) get_option( 'custom_ai_chatbot_auto_open_delay', 10 );
        }
        if ( $delay < 1 ) {
            $delay = 1;
        }
        if ( $delay > 120 ) {
            $delay = 120;
        }
        // On the admin test page, cap the delay to 3 seconds so the teaser appears promptly.
        if ( $is_admin_test && $delay > 3 ) {
            $delay = 3;
        }
        return $delay;
    }

    /**
     * Get configured quick questions with legacy UI fallback.
     * Returns [{text, block_id}] objects; handles old string-only format transparently.
     *
     * @param array<string, mixed> $configuration Chatbot configuration.
     * @param array<string, mixed> $ui_settings   Chatbot UI settings.
     * @return array<int, array{text: string, block_id: string}>
     */
    protected function get_quick_questions( array $configuration, array $ui_settings ) {
        $raw = ( isset( $configuration['quick_questions'] ) && is_array( $configuration['quick_questions'] ) ? array_values( array_filter( $configuration['quick_questions'] ) ) : array() );
        if ( !empty( $raw ) ) {
            $result = array();
            foreach ( $raw as $item ) {
                if ( is_string( $item ) && '' !== $item ) {
                    $result[] = array(
                        'text'     => $item,
                        'block_id' => '',
                    );
                } elseif ( is_array( $item ) && !empty( $item['text'] ) ) {
                    $result[] = array(
                        'text'     => (string) $item['text'],
                        'block_id' => ( isset( $item['block_id'] ) ? (string) $item['block_id'] : '' ),
                    );
                }
            }
            return $result;
        }
        // Per-chatbot ui_settings fallback: quick_question_1..10 + optional quick_question_block_1..10.
        // If a block_id is absent from ui_settings (legacy data saved before the mapping was added),
        // fall back to the matching global WP option so existing sites work without re-saving.
        $result = array();
        for ($i = 1; $i <= 10; $i++) {
            $key = 'quick_question_' . $i;
            if ( empty( $ui_settings[$key] ) ) {
                continue;
            }
            $block_key = 'quick_question_block_' . $i;
            $block_id = ( !empty( $ui_settings[$block_key] ) ? (string) $ui_settings[$block_key] : (string) get_option( 'custom_ai_chatbot_quick_question_block_' . $i, '' ) );
            $result[] = array(
                'text'     => (string) $ui_settings[$key],
                'block_id' => $block_id,
            );
        }
        if ( !empty( $result ) ) {
            return $result;
        }
        // Global WordPress options fallback (legacy single-chatbot path).
        for ($i = 1; $i <= 10; $i++) {
            $text = get_option( 'custom_ai_chatbot_quick_question_' . $i, '' );
            if ( '' === $text ) {
                continue;
            }
            $block_id = get_option( 'custom_ai_chatbot_quick_question_block_' . $i, '' );
            $result[] = array(
                'text'     => (string) $text,
                'block_id' => (string) $block_id,
            );
        }
        return $result;
    }

    /**
     * Translate a chatbot UI string when WPML/Polylang integration is available.
     *
     * @param NinjaiBot_Chatbot_Model $chatbot  Chatbot model.
     * @param string                  $field    Field name.
     * @param string                  $value    Raw value.
     * @return string
     */
    protected function translate_chatbot_ui_string( NinjaiBot_Chatbot_Model $chatbot, $field, $value ) {
        if ( function_exists( 'ninjaibot_i18n_translate_chatbot_string' ) ) {
            return ninjaibot_i18n_translate_chatbot_string( $chatbot->get_id(), 'ui_' . sanitize_key( $field ), $value );
        }
        return (string) $value;
    }

    /**
     * Translate a chatbot configuration string when WPML/Polylang integration is available.
     *
     * @param NinjaiBot_Chatbot_Model $chatbot Chatbot model.
     * @param string                  $field   Field name.
     * @param string                  $value   Raw value.
     * @return string
     */
    protected function translate_chatbot_configuration_string( NinjaiBot_Chatbot_Model $chatbot, $field, $value ) {
        if ( function_exists( 'ninjaibot_i18n_translate_chatbot_string' ) ) {
            return ninjaibot_i18n_translate_chatbot_string( $chatbot->get_id(), 'configuration_' . sanitize_key( $field ), $value );
        }
        return (string) $value;
    }

    /**
     * Return a GDPR message fallback for chatbot runtime payloads.
     *
     * @return string
     */
    protected function get_default_gdpr_message() {
        if ( function_exists( 'ninjaibot_i18n_get_option' ) ) {
            return (string) ninjaibot_i18n_get_option( 'custom_ai_chatbot_gdpr_message', __( 'Privacy & AI Notice: This chatbot is powered by an AI system. By continuing, you consent to your messages being processed to generate responses. Your data is handled in accordance with our privacy policy. Do not share sensitive personal information (financial, health, or legal details) in the chat.', 'botshido' ) );
        }
        return __( 'Privacy & AI Notice: This chatbot is powered by an AI system. By continuing, you consent to your messages being processed to generate responses. Your data is handled in accordance with our privacy policy. Do not share sensitive personal information (financial, health, or legal details) in the chat.', 'botshido' );
    }

    /**
     * Build runtime payload for a chatbot instance.
     *
     * @param NinjaiBot_Chatbot_Model $chatbot       Chatbot model.
     * @param string                  $instance_id   Instance ID.
     * @param bool                    $is_admin_test Whether the admin preview is active.
     * @param bool                    $include_switcher Whether to include switcher config.
     * @return array<string, mixed>
     */
    protected function build_runtime_payload(
        NinjaiBot_Chatbot_Model $chatbot,
        $instance_id = '',
        $is_admin_test = false,
        $include_switcher = true
    ) {
        $ui_settings = $chatbot->get_ui_settings();
        $configuration = $chatbot->get_configuration();
        $opening_messages = $this->get_opening_messages( $configuration, $ui_settings, $chatbot->get_id() );
        $quick_messages = $this->get_quick_questions( $configuration, $ui_settings );
        $opening_mode = $this->get_opening_message_mode( $configuration, $ui_settings );
        $instance_id = ( is_string( $instance_id ) ? $instance_id : '' );
        $auto_open_value = $this->get_auto_open_enabled( $configuration, $ui_settings, $is_admin_test );
        $auto_open_delay = $this->get_auto_open_delay( $configuration, $ui_settings, $is_admin_test );
        // Translate only the text portion of each quick question; preserve block_id.
        $translated_quick = array();
        foreach ( array_values( $quick_messages ) as $index => $qitem ) {
            $translated_text = $this->translate_chatbot_configuration_string( $chatbot, 'quick_question_' . ($index + 1), $qitem['text'] );
            $translated_quick[] = array(
                'text'     => $translated_text,
                'block_id' => $qitem['block_id'],
            );
        }
        $quick_messages = $translated_quick;
        $payload = array(
            'id'                              => $chatbot->get_id(),
            'name'                            => $chatbot->get_name(),
            'ajax_url'                        => admin_url( 'admin-ajax.php' ),
            'nonce'                           => wp_create_nonce( 'ninjaibot_nonce' ),
            'chatbot_id'                      => $chatbot->get_id(),
            'instance_id'                     => $instance_id,
            'title'                           => $this->translate_chatbot_ui_string( $chatbot, 'title', $this->get_ui_value( $ui_settings, 'title', $chatbot->get_name() ) ),
            'topbar_bg_color'                 => $this->get_ui_value( $ui_settings, 'topbar_bg_color', '#0073aa' ),
            'topbar_icon'                     => $this->get_ui_value( $ui_settings, 'topbar_icon', NINJAIBOT_PLUGIN_URL . 'assets/public/images/chat-icon.webp' ),
            'fab_icon'                        => $this->get_ui_value( $ui_settings, 'fab_icon', NINJAIBOT_PLUGIN_URL . 'assets/public/images/bot-bubble.webp' ),
            'default_fab_icon'                => NINJAIBOT_PLUGIN_URL . 'assets/public/images/bot-bubble.webp',
            'bot_avatar'                      => $this->get_ui_value( $ui_settings, 'bot_avatar', NINJAIBOT_PLUGIN_URL . 'assets/public/images/bot-avatar.webp' ),
            'default_bot_avatar'              => NINJAIBOT_PLUGIN_URL . 'assets/public/images/bot-avatar.webp',
            'user_avatar'                     => $this->get_ui_value( $ui_settings, 'user_avatar', NINJAIBOT_PLUGIN_URL . 'assets/public/images/user-avatar.webp' ),
            'side_avatar'                     => $this->get_ui_value( $ui_settings, 'side_avatar', NINJAIBOT_PLUGIN_URL . 'assets/public/images/side-avatar.webp' ),
            'bot_name'                        => $this->translate_chatbot_ui_string( $chatbot, 'bot_name', $this->get_ui_value( $ui_settings, 'bot_name', __( 'Bot', 'botshido' ) ) ),
            'user_name'                       => $this->translate_chatbot_ui_string( $chatbot, 'user_name', $this->get_ui_value( $ui_settings, 'user_name', __( 'You', 'botshido' ) ) ),
            'input_placeholder'               => $this->translate_chatbot_ui_string( $chatbot, 'input_placeholder', $this->get_ui_value( $ui_settings, 'input_placeholder', __( 'Type a message...', 'botshido' ) ) ),
            'opening_messages'                => $opening_messages,
            'opening_message_mode'            => $opening_mode,
            'gdpr_enabled'                    => ( !empty( $configuration['gdpr_enabled'] ) ? 1 : 0 ),
            'gdpr_message'                    => ( !empty( $configuration['gdpr_message'] ) ? $this->translate_chatbot_configuration_string( $chatbot, 'gdpr_message', (string) $configuration['gdpr_message'] ) : $this->get_default_gdpr_message() ),
            'gdpr_privacy_url'                => ( isset( $configuration['gdpr_privacy_url'] ) ? $this->translate_chatbot_configuration_string( $chatbot, 'gdpr_privacy_url', (string) $configuration['gdpr_privacy_url'] ) : '' ),
            'gdpr_decline_button_text'        => ( !empty( $configuration['gdpr_decline_button_text'] ) ? $this->translate_chatbot_configuration_string( $chatbot, 'gdpr_decline_button_text', (string) $configuration['gdpr_decline_button_text'] ) : __( 'Decline', 'botshido' ) ),
            'gdpr_consent_button_text'        => ( !empty( $configuration['gdpr_consent_button_text'] ) ? $this->translate_chatbot_configuration_string( $chatbot, 'gdpr_consent_button_text', (string) $configuration['gdpr_consent_button_text'] ) : __( 'Accept', 'botshido' ) ),
            'notification_sound'              => $this->get_ui_value( $ui_settings, 'notification_sound', NINJAIBOT_PLUGIN_URL . 'assets/public/sounds/notification.mp3' ),
            'typing_indicator_enabled'        => ( isset( $ui_settings['typing_indicator_enabled'] ) ? (int) $ui_settings['typing_indicator_enabled'] : 1 ),
            'sound_notifications_enabled'     => ( isset( $ui_settings['sound_notifications_enabled'] ) ? (int) $ui_settings['sound_notifications_enabled'] : 1 ),
            'fab_animation_enabled'           => ( isset( $ui_settings['fab_animation_enabled'] ) ? (int) $ui_settings['fab_animation_enabled'] : 0 ),
            'fab_animation_type'              => ( isset( $ui_settings['fab_animation_type'] ) ? (string) $ui_settings['fab_animation_type'] : 'intermittent' ),
            'max_message_length'              => ( isset( $configuration['max_message_length'] ) ? (int) $configuration['max_message_length'] : 500 ),
            'is_admin_test'                   => ( $is_admin_test ? 1 : 0 ),
            'quick_questions'                 => $quick_messages,
            'quick_questions_label'           => ( !empty( $configuration['quick_questions_label'] ) ? $this->translate_chatbot_configuration_string( $chatbot, 'quick_questions_label', (string) $configuration['quick_questions_label'] ) : $this->translate_chatbot_ui_string( $chatbot, 'quick_questions_label', $this->get_ui_value( $ui_settings, 'quick_questions_label', __( 'Quick Questions', 'botshido' ) ) ) ),
            'quick_questions_bar_bg_color'    => $this->get_ui_value( $ui_settings, 'quick_questions_bar_bg_color', '#f1f1f1' ),
            'quick_questions_bar_text_color'  => $this->get_ui_value( $ui_settings, 'quick_questions_bar_text_color', '#000000' ),
            'quick_questions_item_bg_color'   => $this->get_ui_value( $ui_settings, 'quick_questions_item_bg_color', '#ffffff' ),
            'quick_questions_item_text_color' => $this->get_ui_value( $ui_settings, 'quick_questions_item_text_color', '#000000' ),
            'auto_open_enabled'               => $auto_open_value,
            'auto_open_delay'                 => $auto_open_delay,
            'switcher_role'                   => ninjaibot_i18n_translate_chatbot_string( $chatbot->get_id(), 'configuration_switcher_role', $chatbot->get_switcher_role() ),
            'require_login'                   => ( !empty( $configuration['require_login'] ) ? 1 : 0 ),
            'user_logged_in'                  => ( is_user_logged_in() ? 1 : 0 ),
            'login_url'                       => wp_login_url( ( get_permalink() ?: home_url( '/' ) ) ),
            'login_message'                   => ( !empty( $configuration['login_message'] ) ? (string) $configuration['login_message'] : __( 'Please log in to use this chatbot.', 'botshido' ) ),
            'login_button_text'               => ( !empty( $configuration['login_button_text'] ) ? (string) $configuration['login_button_text'] : __( 'Log in', 'botshido' ) ),
        );
        // Handoff config for the frontend.
        if ( $chatbot->is_handoff_enabled() && class_exists( 'NinjaiBot_Availability_Service' ) ) {
            $availability = new NinjaiBot_Availability_Service();
            $handoff_cfg = $chatbot->get_handoff_config();
            $btn_label = ( !empty( $handoff_cfg['handoff_button_label'] ) ? $handoff_cfg['handoff_button_label'] : __( 'Talk to a human', 'botshido' ) );
            $connecting_msg = ( !empty( $handoff_cfg['handoff_connecting_message'] ) ? $handoff_cfg['handoff_connecting_message'] : '' );
            $operator_name = ( !empty( $handoff_cfg['handoff_operator_name'] ) ? $handoff_cfg['handoff_operator_name'] : '' );
            $operator_avatar = ( !empty( $handoff_cfg['handoff_operator_avatar_url'] ) ? $handoff_cfg['handoff_operator_avatar_url'] : NINJAIBOT_PLUGIN_URL . 'assets/public/images/operator-avatar.webp' );
            $timeout_minutes = ( isset( $handoff_cfg['handoff_timeout_minutes'] ) ? (int) $handoff_cfg['handoff_timeout_minutes'] : 0 );
            $payload['handoff'] = array(
                'enabled'            => 1,
                'is_available'       => ( $availability->is_available( $chatbot ) ? 1 : 0 ),
                'button_label'       => $btn_label,
                'connecting_message' => $connecting_msg,
                'operator_name'      => $operator_name,
                'operator_avatar'    => $operator_avatar,
                'timeout_ms'         => ( $timeout_minutes > 0 ? $timeout_minutes * 60 * 1000 : 0 ),
                'timeout_block_id'   => ( isset( $handoff_cfg['handoff_timeout_block_id'] ) ? (string) $handoff_cfg['handoff_timeout_block_id'] : '' ),
            );
        } else {
            $payload['handoff'] = array(
                'enabled' => 0,
            );
        }
        if ( $include_switcher ) {
            $payload['switcher'] = $this->build_switcher_config( $chatbot, $is_admin_test );
        }
        return $payload;
    }

    /** Public destinations for explicit chatbot-switch content blocks. */
    protected function build_block_switch_targets( $is_admin_test = false ) {
        $targets = array();
        foreach ( $this->chatbot_manager->get_chatbots( true ) as $target ) {
            if ( !$target instanceof NinjaiBot_Chatbot_Model || !$target->is_active() || !(bool) $target->get_configuration_setting( 'enabled', true ) ) {
                continue;
            }
            $targets[] = $this->build_runtime_payload(
                $target,
                '',
                $is_admin_test,
                false
            );
        }
        return $targets;
    }

    /**
     * Build per-chatbot inline styles.
     *
     * @param array<string, mixed> $ui_settings UI settings.
     * @param string               $instance_id Instance ID.
     * @return string
     */
    protected function build_inline_styles( array $ui_settings, $instance_id = '' ) {
        $font_family = (string) $this->get_ui_value( $ui_settings, 'font_family', 'inherit' );
        $font_family = trim( preg_replace( "/[^A-Za-z0-9,\\s\"'-]/", '', $font_family ) );
        if ( '' === $font_family ) {
            $font_family = 'inherit';
        }
        $font_size = (string) $this->get_ui_value( $ui_settings, 'font_size', '14px' );
        if ( !preg_match( "/^\\d+(?:\\.\\d+)?(?:px|em|rem|%)\$/", $font_size ) ) {
            $font_size = '14px';
        }
        $topbar_bg_color = sanitize_hex_color( $this->get_ui_value( $ui_settings, 'topbar_bg_color', '#0073aa' ) );
        if ( !$topbar_bg_color ) {
            $topbar_bg_color = '#0073aa';
        }
        $topbar_text_color = sanitize_hex_color( $this->get_ui_value( $ui_settings, 'topbar_text_color', '#ffffff' ) );
        if ( !$topbar_text_color ) {
            $topbar_text_color = '#ffffff';
        }
        $chat_bg_color = sanitize_hex_color( $this->get_ui_value( $ui_settings, 'chat_window_bg_color', '#ffffff' ) );
        if ( !$chat_bg_color ) {
            $chat_bg_color = '#ffffff';
        }
        $bot_name_color = sanitize_hex_color( $this->get_ui_value( $ui_settings, 'bot_name_color', '#000000' ) );
        if ( !$bot_name_color ) {
            $bot_name_color = '#000000';
        }
        $bot_text_color = sanitize_hex_color( $this->get_ui_value( $ui_settings, 'bot_text_color', '#000000' ) );
        if ( !$bot_text_color ) {
            $bot_text_color = '#000000';
        }
        $bot_message_bg = sanitize_hex_color( $this->get_ui_value( $ui_settings, 'bot_message_bg_color', '#f1f1f1' ) );
        if ( !$bot_message_bg ) {
            $bot_message_bg = '#f1f1f1';
        }
        $user_name_color = sanitize_hex_color( $this->get_ui_value( $ui_settings, 'user_name_color', '#000000' ) );
        if ( !$user_name_color ) {
            $user_name_color = '#000000';
        }
        $user_text_color = sanitize_hex_color( $this->get_ui_value( $ui_settings, 'user_text_color', '#ffffff' ) );
        if ( !$user_text_color ) {
            $user_text_color = '#ffffff';
        }
        $user_message_bg = sanitize_hex_color( $this->get_ui_value( $ui_settings, 'user_message_bg_color', '#0073aa' ) );
        if ( !$user_message_bg ) {
            $user_message_bg = '#0073aa';
        }
        $scope = ( '' !== $instance_id ? '.ninjaibot-instance[data-instance-id="' . esc_attr( $instance_id ) . '"]' : '' );
        return "\n\t\t{$scope} #ninjaibot-modal, {$scope} #ninjaibot-modal * {\n\t\t\tfont-family: {$font_family};\n\t\t\tfont-size: {$font_size};\n\t\t}\n\t\t{$scope} #ninjaibot-header {\n\t\t\tbackground-color: {$topbar_bg_color};\n\t\t}\n\t\t{$scope} #ninjaibot-header,\n\t\t{$scope} #ninjaibot-header h2,\n\t\t{$scope} #ninjaibot-header #ninjaibot-title,\n\t\t{$scope} #ninjaibot-header #ninjaibot-close {\n\t\t\tcolor: {$topbar_text_color};\n\t\t}\n\t\t{$scope} #ninjaibot-chat-window {\n\t\t\tbackground-color: {$chat_bg_color};\n\t\t}\n\t\t{$scope} .ninjaibot-bot-message .ninjaibot-message-name {\n\t\t\tcolor: {$bot_name_color};\n\t\t}\n\t\t{$scope} .ninjaibot-bot-message .ninjaibot-message-content {\n\t\t\tbackground-color: {$bot_message_bg};\n\t\t\tcolor: {$bot_text_color};\n\t\t}\n\t\t{$scope} .ninjaibot-bot-message li {\n\t\t\tbackground-color: {$bot_message_bg};\n\t\t}\n\t\t{$scope} .ninjaibot-user-message .ninjaibot-message-name {\n\t\t\tcolor: {$user_name_color};\n\t\t}\n\t\t{$scope} .ninjaibot-user-message .ninjaibot-message-content {\n\t\t\tbackground-color: {$user_message_bg};\n\t\t\tcolor: {$user_text_color};\n\t\t}\n\t\t{$scope} .ninjaibot-content-block {\n\t\t\tbackground-color: {$bot_message_bg};\n\t\t\tcolor: {$bot_text_color};\n\t\t}\n\t\t{$scope} #ninjaibot-fab {\n\t\t\tbackground: transparent !important;\n\t\t\tbox-shadow: none !important;\n\t\t\t--ninjaibot-fab-accent: {$topbar_bg_color};\n\t\t}\n\t\t{$scope} #ninjaibot-fab .ninjaibot-fab-bubble {\n\t\t\tborder-radius: 999px;\n\t\t\tborder: 3px solid var(--ninjaibot-fab-accent, {$topbar_bg_color});\n\t\t\toverflow: visible;\n\t\t}\n\t\t{$scope} #ninjaibot-fab .ninjaibot-fab-bubble-current {\n\t\t\tbackground: var(--ninjaibot-fab-accent, {$topbar_bg_color});\n\t\t\tpadding: 6px;\n\t\t\tbox-sizing: border-box;\n\t\t\tbox-shadow: 0 14px 28px rgba(0, 0, 0, 0.22);\n\t\t}\n\t\t{$scope} #ninjaibot-fab.fab-mode-multi .ninjaibot-fab-bubble-prev,\n\t\t{$scope} #ninjaibot-fab.fab-mode-multi .ninjaibot-fab-bubble-next {\n\t\t\tborder-width: 2px;\n\t\t\tbackground: rgba(255, 255, 255, 0.98);\n\t\t\tbox-shadow: 0 8px 16px rgba(0, 0, 0, 0.12);\n\t\t}\n\t\t{$scope} #ninjaibot-fab-icon,\n\t\t{$scope} #ninjaibot-fab .ninjaibot-fab-bubble-image,\n\t\t{$scope} .ninjaibot-switcher-bubble img {\n\t\t\tborder-radius: 999px;\n\t\t\tobject-fit: cover;\n\t\t\tdisplay: block;\n\t\t\twidth: 100%;\n\t\t\theight: 100%;\n\t\t}\n\t\t{$scope} .ninjaibot-switcher-bubble {\n\t\t\tborder: 3px solid var(--ninjaibot-fab-accent, {$topbar_bg_color});\n\t\t\tbackground: #fff;\n\t\t\tborder-radius: 999px;\n\t\t}\n\t\t";
    }

    /**
     * Get UI value with fallback.
     *
     * @param array<string, mixed> $ui_settings UI settings.
     * @param string               $key         Key.
     * @param mixed                $default     Default.
     * @return mixed
     */
    protected function get_ui_value( array $ui_settings, $key, $default ) {
        $value = ( array_key_exists( $key, $ui_settings ) && '' !== (string) $ui_settings[$key] ? $ui_settings[$key] : $default );
        return $value;
    }

    /**
     * Build switcher config for the current chatbot.
     *
     * @param NinjaiBot_Chatbot_Model $current_chatbot Current chatbot.
     * @param bool                    $is_admin_test Whether the admin preview is active.
     * @return array<string, mixed>
     */
    protected function build_switcher_config( NinjaiBot_Chatbot_Model $current_chatbot, $is_admin_test = false ) {
        // The multi-chatbot switcher is Pro: Freemius strips methods ending in
        // __premium_only from the Free build, which then always shows one bot.
        if ( method_exists( $this, 'build_switcher_config__premium_only' ) ) {
            return $this->build_switcher_config__premium_only( $current_chatbot, $is_admin_test );
        }
        return array(
            'enabled'            => 0,
            'mode'               => 'single',
            'count'              => 0,
            'available_count'    => 0,
            'includes_current'   => 0,
            'current_chatbot_id' => $current_chatbot->get_id(),
            'chatbots'           => array(),
        );
    }

    /**
     * Return switcher config for frontend rendering.
     *
     * @param NinjaiBot_Chatbot_Model $chatbot Current chatbot.
     * @param bool                    $is_admin_test Whether the admin preview is active.
     * @return array<string, mixed>
     */
    public function get_switcher_config( NinjaiBot_Chatbot_Model $chatbot, $is_admin_test = false ) {
        return $this->build_switcher_config( $chatbot, $is_admin_test );
    }

    /**
     * Return a cache-busting version.
     *
     * @param string $file_path Asset file path.
     * @return string|int
     */
    protected function get_asset_version( $file_path ) {
        return ( file_exists( $file_path ) ? filemtime( $file_path ) : $this->version );
    }

}
