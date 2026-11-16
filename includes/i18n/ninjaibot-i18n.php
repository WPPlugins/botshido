<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

/**
 * Returns dynamic option keys that can be translated per language.
 *
 * @return array<string,string>
 */
function ninjaibot_i18n_translatable_options() {
  return array(
    'custom_ai_chatbot_title' => __( 'Chatbot', 'botshido' ),
    'custom_ai_chatbot_bot_name' => __( 'Bot', 'botshido' ),
    'custom_ai_chatbot_user_name' => __( 'You', 'botshido' ),
    'custom_ai_chatbot_input_placeholder' => __( 'Type a message...', 'botshido' ),
    'custom_ai_chatbot_opening_message_1' => '',
    'custom_ai_chatbot_opening_message_2' => '',
    'custom_ai_chatbot_opening_message_3' => '',
    'custom_ai_chatbot_quick_questions_label' => __( 'Quick Questions', 'botshido' ),
    'custom_ai_chatbot_quick_question_1' => '',
    'custom_ai_chatbot_quick_question_2' => '',
    'custom_ai_chatbot_quick_question_3' => '',
    'custom_ai_chatbot_quick_question_4' => '',
    'custom_ai_chatbot_quick_question_5' => '',
    'custom_ai_chatbot_quick_question_6' => '',
    'custom_ai_chatbot_quick_question_7' => '',
    'custom_ai_chatbot_quick_question_8' => '',
    'custom_ai_chatbot_quick_question_9' => '',
    'custom_ai_chatbot_quick_question_10' => '',
    'custom_ai_chatbot_gdpr_message' => __( 'Privacy & AI Notice: This chatbot is powered by an AI system. By continuing, you consent to your messages being processed to generate responses. Your data is handled in accordance with our privacy policy. Do not share sensitive personal information (financial, health, or legal details) in the chat.', 'botshido' ),
    'custom_ai_chatbot_gdpr_privacy_url' => '',
    'custom_ai_chatbot_gdpr_consent_button_text' => __( 'Accept', 'botshido' ),
    'custom_ai_chatbot_gdpr_decline_button_text' => __( 'Decline', 'botshido' ),
    'custom_ai_chatbot_base_prompt' => '',
  );
}

/**
 * Translate an arbitrary dynamic string by context/name.
 *
 * @param string $value Raw string.
 * @param string $name  String name used in translation plugins.
 * @return string
 */
function ninjaibot_i18n_translate_string( $value, $name ) {
  $value = (string) $value;
  if ( '' === trim( $value ) ) {
    return $value;
  }

  $name = sanitize_key( $name );
  if ( '' === $name ) {
    return $value;
  }

  $translated = apply_filters( 'wpml_translate_single_string', $value, 'ninjaibot', $name );
  if ( is_string( $translated ) && '' !== $translated ) {
    return $translated;
  }

  if ( function_exists( 'pll__' ) ) {
    $pll = pll__( $value );
    if ( is_string( $pll ) && '' !== $pll ) {
      return $pll;
    }
  }

  return $value;
}

/**
 * Translate a dynamic option value through WPML/Polylang when available.
 *
 * @param string $option_name Option key.
 * @param mixed  $default     Optional default value.
 * @return mixed
 */
function ninjaibot_i18n_get_option( $option_name, $default = '' ) {
  $value = get_option( $option_name, $default );

  if ( ! is_scalar( $value ) ) {
    return $value;
  }

  return ninjaibot_i18n_translate_string( (string) $value, $option_name );
}

/**
 * Build stable translation name for a block field.
 *
 * @param array  $block Block data.
 * @param string $field Field name.
 * @return string
 */
function ninjaibot_i18n_get_block_string_name( $block, $field = 'content_value' ) {
  $block_id = isset( $block['block_id'] ) ? sanitize_key( (string) $block['block_id'] ) : '';
  if ( '' === $block_id ) {
    $hash = md5( wp_json_encode( $block ) );
    $block_id = 'hash_' . substr( $hash, 0, 12 );
  }

  return sanitize_key( 'content_block_' . $block_id . '_' . $field );
}

/**
 * Register content block strings for translation plugins.
 *
 * @param array $blocks Blocks array from option.
 * @return void
 */
function ninjaibot_i18n_register_content_blocks_strings( $blocks ) {
  if ( ! is_array( $blocks ) ) {
    return;
  }

  foreach ( $blocks as $block ) {
    if ( ! is_array( $block ) ) {
      continue;
    }

    // content_value (html / shortcode blocks).
    $content_value = isset( $block['content_value'] ) && is_scalar( $block['content_value'] ) ? trim( (string) $block['content_value'] ) : '';
    if ( '' !== $content_value ) {
      $string_name = ninjaibot_i18n_get_block_string_name( $block, 'content_value' );
      do_action( 'wpml_register_single_string', 'ninjaibot', $string_name, $content_value );
      if ( function_exists( 'pll_register_string' ) ) {
        pll_register_string( $string_name, $content_value, 'ninjaibot' );
      }
    }

    // flow_steps[N].question — each step question is registered individually.
    $intro_message = isset( $block['flow_intro_message'] ) && is_scalar( $block['flow_intro_message'] ) ? trim( (string) $block['flow_intro_message'] ) : '';
    if ( '' !== $intro_message ) {
      $string_name = ninjaibot_i18n_get_block_string_name( $block, 'flow_intro_message' );
      do_action( 'wpml_register_single_string', 'ninjaibot', $string_name, $intro_message );
      if ( function_exists( 'pll_register_string' ) ) {
        pll_register_string( $string_name, $intro_message, 'ninjaibot' );
      }
    }

    if ( isset( $block['flow_steps'] ) && is_array( $block['flow_steps'] ) ) {
      foreach ( array_values( $block['flow_steps'] ) as $step_index => $step ) {
        if ( ! is_array( $step ) ) {
          continue;
        }
        $question = isset( $step['question'] ) && is_scalar( $step['question'] ) ? trim( (string) $step['question'] ) : '';
        if ( '' === $question ) {
          continue;
        }
        $string_name = ninjaibot_i18n_get_block_string_name( $block, 'flow_step_' . $step_index . '_question' );
        do_action( 'wpml_register_single_string', 'ninjaibot', $string_name, $question );
        if ( function_exists( 'pll_register_string' ) ) {
          pll_register_string( $string_name, $question, 'ninjaibot' );
        }
        if ( ! empty( $step['id'] ) ) {
          $id_string_name = ninjaibot_i18n_get_block_string_name( $block, 'flow_step_' . sanitize_key( (string) $step['id'] ) . '_question' );
          do_action( 'wpml_register_single_string', 'ninjaibot', $id_string_name, $question );
          if ( function_exists( 'pll_register_string' ) ) {
            pll_register_string( $id_string_name, $question, 'ninjaibot' );
          }
        }

        if ( isset( $step['options'] ) && is_array( $step['options'] ) ) {
          foreach ( array_values( $step['options'] ) as $option_index => $option ) {
            $option = is_scalar( $option ) ? trim( (string) $option ) : '';
            if ( '' === $option ) {
              continue;
            }

            $option_names = array(
              ninjaibot_i18n_get_block_string_name( $block, 'flow_step_' . $step_index . '_option_' . $option_index ),
            );
            if ( ! empty( $step['id'] ) ) {
              $option_names[] = ninjaibot_i18n_get_block_string_name( $block, 'flow_step_' . sanitize_key( (string) $step['id'] ) . '_option_' . $option_index );
            }

            foreach ( array_unique( $option_names ) as $option_name ) {
              do_action( 'wpml_register_single_string', 'ninjaibot', $option_name, $option );
              if ( function_exists( 'pll_register_string' ) ) {
                pll_register_string( $option_name, $option, 'ninjaibot' );
              }
            }
          }
        }
      }
    }

    // flow_completion_message.
    $completion_message = isset( $block['flow_completion_message'] ) && is_scalar( $block['flow_completion_message'] ) ? trim( (string) $block['flow_completion_message'] ) : '';
    if ( '' !== $completion_message ) {
      $string_name = ninjaibot_i18n_get_block_string_name( $block, 'flow_completion_message' );
      do_action( 'wpml_register_single_string', 'ninjaibot', $string_name, $completion_message );
      if ( function_exists( 'pll_register_string' ) ) {
        pll_register_string( $string_name, $completion_message, 'ninjaibot' );
      }
    }
  }
}

/**
 * Return a translated content block field.
 *
 * @param array  $block Block data.
 * @param string $field Field name.
 * @return string
 */
function ninjaibot_i18n_get_block_field( $block, $field = 'content_value' ) {
  if ( ! is_array( $block ) ) {
    return '';
  }

  $raw = isset( $block[ $field ] ) && is_scalar( $block[ $field ] ) ? (string) $block[ $field ] : '';
  if ( '' === trim( $raw ) ) {
    return $raw;
  }

  $string_name = ninjaibot_i18n_get_block_string_name( $block, $field );
  return ninjaibot_i18n_translate_string( $raw, $string_name );
}

/**
 * Translate a guided flow step question.
 *
 * @param array $block      Flow block or flow state containing block_id.
 * @param array $step       Flow step data.
 * @param int   $step_index Step index.
 * @return string
 */
function ninjaibot_i18n_translate_flow_step_question( $block, $step, $step_index = 0 ) {
  if ( ! is_array( $step ) || empty( $step['question'] ) ) {
    return '';
  }

  $question = (string) $step['question'];
  $names    = array();

  if ( ! empty( $step['id'] ) ) {
    $names[] = ninjaibot_i18n_get_block_string_name( $block, 'flow_step_' . sanitize_key( (string) $step['id'] ) . '_question' );
  }
  $names[] = ninjaibot_i18n_get_block_string_name( $block, 'flow_step_' . (int) $step_index . '_question' );

  foreach ( array_unique( $names ) as $name ) {
    $translated = ninjaibot_i18n_translate_string( $question, $name );
    if ( $translated !== $question ) {
      return $translated;
    }
  }

  return $question;
}

/**
 * Translate guided flow button options.
 *
 * @param array $block      Flow block or flow state containing block_id.
 * @param array $step       Flow step data.
 * @param int   $step_index Step index.
 * @return array<int, string>
 */
function ninjaibot_i18n_translate_flow_step_options( $block, $step, $step_index = 0 ) {
  if ( ! is_array( $step ) || empty( $step['options'] ) || ! is_array( $step['options'] ) ) {
    return array();
  }

  $translated_options = array();
  foreach ( array_values( $step['options'] ) as $option_index => $option ) {
    $option = is_scalar( $option ) ? (string) $option : '';
    if ( '' === $option ) {
      continue;
    }

    $names = array();
    if ( ! empty( $step['id'] ) ) {
      $names[] = ninjaibot_i18n_get_block_string_name( $block, 'flow_step_' . sanitize_key( (string) $step['id'] ) . '_option_' . $option_index );
    }
    $names[] = ninjaibot_i18n_get_block_string_name( $block, 'flow_step_' . (int) $step_index . '_option_' . $option_index );

    $translated = $option;
    foreach ( array_unique( $names ) as $name ) {
      $candidate = ninjaibot_i18n_translate_string( $option, $name );
      if ( $candidate !== $option ) {
        $translated = $candidate;
        break;
      }
    }

    $translated_options[] = $translated;
  }

  return $translated_options;
}

/**
 * Build a stable translation name for chatbot-specific strings.
 *
 * @param int    $chatbot_id Chatbot ID.
 * @param string $field      Field name.
 * @return string
 */
function ninjaibot_i18n_get_chatbot_string_name( $chatbot_id, $field ) {
  $chatbot_id = absint( $chatbot_id );
  $field      = sanitize_key( $field );

  if ( $chatbot_id <= 0 || '' === $field ) {
    return '';
  }

  return sanitize_key( 'chatbot_' . $chatbot_id . '_' . $field );
}

/**
 * Register a chatbot-specific dynamic string for translation plugins.
 *
 * @param int    $chatbot_id Chatbot ID.
 * @param string $field      Field name.
 * @param string $value      Raw value.
 * @return void
 */
function ninjaibot_i18n_register_chatbot_string( $chatbot_id, $field, $value ) {
  $value       = is_scalar( $value ) ? trim( (string) $value ) : '';
  $string_name = ninjaibot_i18n_get_chatbot_string_name( $chatbot_id, $field );

  if ( '' === $value || '' === $string_name ) {
    return;
  }

  do_action( 'wpml_register_single_string', 'ninjaibot', $string_name, $value );

  if ( function_exists( 'pll_register_string' ) ) {
    pll_register_string( $string_name, $value, 'ninjaibot' );
  }
}

/**
 * Translate a chatbot-specific dynamic string.
 *
 * @param int    $chatbot_id Chatbot ID.
 * @param string $field      Field name.
 * @param string $value      Raw value.
 * @return string
 */
function ninjaibot_i18n_translate_chatbot_string( $chatbot_id, $field, $value ) {
  $value       = is_scalar( $value ) ? (string) $value : '';
  $string_name = ninjaibot_i18n_get_chatbot_string_name( $chatbot_id, $field );

  if ( '' === $value || '' === $string_name ) {
    return $value;
  }

  return ninjaibot_i18n_translate_string( $value, $string_name );
}

/**
 * Build a stable translation name for a FAQ pair field.
 *
 * @param int    $chatbot_id Chatbot ID (0 = global).
 * @param int    $index      Pair index (0-based).
 * @param string $field      'question' or 'answer'.
 * @return string
 */
function ninjaibot_i18n_get_faq_string_name( $chatbot_id, $index, $field ) {
  $chatbot_id = absint( $chatbot_id );
  $scope      = $chatbot_id > 0 ? (string) $chatbot_id : 'global';
  return sanitize_key( 'faq_' . $scope . '_pair_' . (int) $index . '_' . $field );
}

/**
 * Register FAQ pair strings for translation plugins.
 *
 * @param array $faq_pairs  Array of ['question' => string, 'answer' => string].
 * @param int   $chatbot_id Chatbot ID (0 = global).
 * @return void
 */
function ninjaibot_i18n_register_faq_strings( $faq_pairs, $chatbot_id = 0 ) {
  if ( ! is_array( $faq_pairs ) ) {
    return;
  }

  foreach ( array_values( $faq_pairs ) as $index => $pair ) {
    if ( ! is_array( $pair ) ) {
      continue;
    }

    foreach ( array( 'question', 'answer' ) as $field ) {
      $value = isset( $pair[ $field ] ) && is_scalar( $pair[ $field ] ) ? trim( (string) $pair[ $field ] ) : '';
      if ( '' === $value ) {
        continue;
      }

      $string_name = ninjaibot_i18n_get_faq_string_name( $chatbot_id, $index, $field );

      do_action( 'wpml_register_single_string', 'ninjaibot', $string_name, $value );

      if ( function_exists( 'pll_register_string' ) ) {
        pll_register_string( $string_name, $value, 'ninjaibot' );
      }
    }
  }
}

/**
 * Translate a FAQ pair field at runtime.
 *
 * @param int    $chatbot_id Chatbot ID (0 = global).
 * @param int    $index      Pair index (0-based).
 * @param string $field      'question' or 'answer'.
 * @param string $value      Raw value.
 * @return string
 */
function ninjaibot_i18n_translate_faq_string( $chatbot_id, $index, $field, $value ) {
  $value = is_scalar( $value ) ? (string) $value : '';
  if ( '' === trim( $value ) ) {
    return $value;
  }

  $string_name = ninjaibot_i18n_get_faq_string_name( $chatbot_id, $index, $field );
  return ninjaibot_i18n_translate_string( $value, $string_name );
}

/**
 * Register modern chatbot strings for translation plugins.
 *
 * @param NinjaiBot_Chatbot_Model $chatbot Chatbot model.
 * @return void
 */
function ninjaibot_i18n_register_chatbot_strings( $chatbot ) {
  if ( ! $chatbot instanceof NinjaiBot_Chatbot_Model ) {
    return;
  }

  $chatbot_id    = $chatbot->get_id();
  $configuration = $chatbot->get_configuration();
  $ui_settings   = $chatbot->get_ui_settings();

  $ui_fields = array(
    'title',
    'bot_name',
    'user_name',
    'input_placeholder',
    'opening_message_1',
    'opening_message_2',
    'opening_message_3',
    'quick_questions_label',
  );

  foreach ( $ui_fields as $field ) {
    if ( isset( $ui_settings[ $field ] ) ) {
      ninjaibot_i18n_register_chatbot_string( $chatbot_id, 'ui_' . $field, $ui_settings[ $field ] );
    }
  }

  for ( $i = 1; $i <= 10; $i++ ) {
    $field = 'quick_question_' . $i;
    if ( isset( $ui_settings[ $field ] ) ) {
      ninjaibot_i18n_register_chatbot_string( $chatbot_id, 'ui_' . $field, $ui_settings[ $field ] );
    }
  }

  $configuration_fields = array(
    'gdpr_message',
    'gdpr_privacy_url',
    'gdpr_consent_button_text',
    'gdpr_decline_button_text',
    'quick_questions_label',
    'base_prompt',
    'switcher_role',
  );

  foreach ( $configuration_fields as $field ) {
    if ( isset( $configuration[ $field ] ) ) {
      ninjaibot_i18n_register_chatbot_string( $chatbot_id, 'configuration_' . $field, $configuration[ $field ] );
    }
  }

  // The AI Disclaimer texts are not stored per chatbot: register the defaults so
  // WPML/Polylang can translate them for each chatbot.
  $disclaimer = ninjaibot_default_disclaimer();
  ninjaibot_i18n_register_chatbot_string( $chatbot_id, 'configuration_disclaimer_label', $disclaimer['label'] );
  ninjaibot_i18n_register_chatbot_string( $chatbot_id, 'configuration_disclaimer_text', $disclaimer['text'] );

  if ( isset( $configuration['opening_messages'] ) && is_array( $configuration['opening_messages'] ) ) {
    foreach ( array_values( $configuration['opening_messages'] ) as $index => $message ) {
      ninjaibot_i18n_register_chatbot_string( $chatbot_id, 'configuration_opening_message_' . ( $index + 1 ), $message );
    }
  }

  if ( isset( $configuration['quick_questions'] ) && is_array( $configuration['quick_questions'] ) ) {
    foreach ( array_values( $configuration['quick_questions'] ) as $index => $question ) {
      ninjaibot_i18n_register_chatbot_string( $chatbot_id, 'configuration_quick_question_' . ( $index + 1 ), $question );
    }
  }
}

/**
 * Register dynamic option strings for translation plugins.
 *
 * @return void
 */
function ninjaibot_i18n_register_dynamic_strings() {
  static $done = false;
  if ( $done ) {
    return;
  }

  $done = true;
  $options = ninjaibot_i18n_translatable_options();

  foreach ( $options as $option_name => $fallback ) {
    $raw = get_option( $option_name, $fallback );
    if ( ! is_scalar( $raw ) ) {
      continue;
    }

    $raw_string = trim( (string) $raw );
    if ( '' === $raw_string ) {
      continue;
    }

    do_action( 'wpml_register_single_string', 'ninjaibot', $option_name, $raw_string );

    if ( function_exists( 'pll_register_string' ) ) {
      pll_register_string( $option_name, $raw_string, 'ninjaibot' );
    }
  }

  $blocks = get_option( 'ninjaibot_content_blocks', array() );
  ninjaibot_i18n_register_content_blocks_strings( $blocks );

  // Global FAQ pairs (legacy / single-chatbot installs).
  $global_faq = get_option( 'ninjaibot_faq_pairs', array() );
  if ( is_array( $global_faq ) && ! empty( $global_faq ) ) {
    ninjaibot_i18n_register_faq_strings( $global_faq, 0 );
  }

  if ( class_exists( 'NinjaiBot_Plugin' ) && method_exists( 'NinjaiBot_Plugin', 'get_instance' ) ) {
    $plugin = NinjaiBot_Plugin::get_instance();
    if ( $plugin && method_exists( $plugin, 'get_chatbot_manager' ) ) {
      $manager = $plugin->get_chatbot_manager();
      if ( $manager instanceof NinjaiBot_Chatbot_Manager ) {
        foreach ( $manager->get_chatbots() as $chatbot ) {
          if ( ! $chatbot instanceof NinjaiBot_Chatbot_Model ) {
            continue;
          }
          ninjaibot_i18n_register_chatbot_strings( $chatbot );
          $configuration = $chatbot->get_configuration();

          $chatbot_blocks = isset( $configuration['content_blocks'] ) && is_array( $configuration['content_blocks'] ) ? $configuration['content_blocks'] : array();
          ninjaibot_i18n_register_content_blocks_strings( $chatbot_blocks );

          // Per-chatbot FAQ pairs.
          $chatbot_faq = isset( $configuration['faq_pairs'] ) && is_array( $configuration['faq_pairs'] ) ? $configuration['faq_pairs'] : array();
          if ( ! empty( $chatbot_faq ) ) {
            ninjaibot_i18n_register_faq_strings( $chatbot_faq, $chatbot->get_id() );
          }
        }
      }
    }
  }
}
add_action( 'init', 'ninjaibot_i18n_register_dynamic_strings', 20 );

/**
 * Default label and text of the AI Disclaimer shown in the widget footer.
 *
 * Shared by the widget template, the script strings and the translation-plugin
 * registration, so the three always agree.
 *
 * @return array{label:string,text:string}
 */
function ninjaibot_default_disclaimer() {
  return array(
    'label' => __( 'AI Disclaimer', 'botshido' ),
    'text'  => sprintf(
      /* translators: %s: site name */
      __( 'You are interacting with an AI system, not a human. This chatbot is operated by %s. It may produce incorrect or incomplete information. Do not rely on its responses for medical, legal, financial, or other critical decisions — always verify with a qualified professional. (EU AI Act, Art. 50)', 'botshido' ),
      get_bloginfo( 'name' )
    ),
  );
}


/** Seed text in the site's language, independent of the administrator's locale. */
function ninjaibot_default_opening_message() {
  $locale = (string) get_option( 'WPLANG', 'en_US' );
  $locale = '' !== $locale ? $locale : 'en_US';
  $switched = function_exists( 'switch_to_locale' ) && switch_to_locale( $locale );
  try {
    $source = 'Hi! I am the AI assistant of this website. How can I help you?';
    $message = __( 'Hi! I am the AI assistant of this website. How can I help you?', 'botshido' );
    // Ship an Italian seed even when an older translation catalog is installed.
    if ( $message === $source && 'it' === strtolower( substr( $locale, 0, 2 ) ) ) {
      $message = 'Ciao! Sono l’assistente AI di questo sito. Come posso aiutarti?';
    }
    return $message;
  } finally {
    if ( $switched ) { restore_previous_locale(); }
  }
}
