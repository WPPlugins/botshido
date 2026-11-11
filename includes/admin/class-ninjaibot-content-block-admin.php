<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

/**
 * Admin-post handlers for Content Blocks management (save, delete).
 *
 * Extracted from NinjaiBot_Legacy_Admin. Hooks are registered in
 * NinjaiBot_Plugin::define_admin_hooks() through the Loader.
 */
class NinjaiBot_Content_Block_Admin {

  /**
   * Shared admin chatbot context helper.
   *
   * @var NinjaiBot_Admin_Chatbot_Context
   */
  protected $chatbot_context;

  /**
   * Constructor.
   */
  public function __construct() {
    $this->chatbot_context = new NinjaiBot_Admin_Chatbot_Context();
  }

  /**
   * Redirect to an admin page preserving shared chatbot context.
   *
   * @param string $page_slug Admin page slug.
   * @param array  $args      Extra query args.
   * @return void
   */
  protected function redirect_to_admin_page( $page_slug, $args = array() ) {
    wp_safe_redirect( $this->chatbot_context->get_admin_page_url( $page_slug, $args ) );
    exit;
  }

  public function ninjaibot_save_block() {
    if ( ! current_user_can( 'manage_options' ) ) {
      wp_die( esc_html__( 'Not allowed.', 'botshido' ) );
    }
    check_admin_referer( 'ninjaibot_save_block', 'ninjaibot_nonce' );

    $chatbot_id = isset( $_POST['chatbot_id'] ) ? absint( wp_unslash( $_POST['chatbot_id'] ) ) : 0;
    $old_block_id = isset( $_POST['old_block_id'] ) ? sanitize_text_field( wp_unslash( $_POST['old_block_id'] ) ) : '';
    $block_id = isset( $_POST['block_id'] ) ? sanitize_key( wp_unslash( $_POST['block_id'] ) ) : '';
    $content_type = isset( $_POST['content_type'] ) ? sanitize_text_field( wp_unslash( $_POST['content_type'] ) ) : 'html';
    $content_value = isset( $_POST['content_value'] ) ? wp_unslash( $_POST['content_value'] ) : '';
    $content_value = ninjaibot_sanitize_content_with_iframe( $content_value );

    /**
     * Filter the allowed content block types.
     *
     * The free Freemius build restricts this list (e.g. removing 'flow');
     * premium code extends it back.
     *
     * @param string[] $allowed_content_types Allowed block type slugs.
     */
    $allowed_content_types = (array) apply_filters( 'ninjaibot_allowed_block_types', array( 'html', 'shortcode', 'flow' ) );
    if ( ! in_array( $content_type, $allowed_content_types, true ) ) {
      $content_type = 'html';
    }

    $allowed_trigger_types = array( '', 'message_count', 'intent', 'keyword', 'regex' );
    $trigger_type = isset( $_POST['trigger_type'] ) ? sanitize_text_field( wp_unslash( $_POST['trigger_type'] ) ) : '';
    if ( ! in_array( $trigger_type, $allowed_trigger_types, true ) ) {
      $trigger_type = '';
    }

    // Free build: refuse (do not coerce) Pro block settings, so nothing saved
    // under Pro is silently rewritten.
    if ( ! ninjaibot_has_pro() && ( in_array( $content_type, array( 'flow', 'shortcode' ), true ) || in_array( $trigger_type, array( 'intent', 'regex' ), true ) ) ) {
      $this->redirect_to_admin_page( 'botshido-content-blocks', array(
        'tab'        => 'blocks_manager',
        'chatbot_id' => $chatbot_id,
        'msg'        => 'pro_required',
      ) );
    }

    $trigger_value = isset( $_POST['trigger_value'] ) ? sanitize_textarea_field( wp_unslash( $_POST['trigger_value'] ) ) : '';

    if ( 'regex' === $trigger_type && '' !== $trigger_value && function_exists( 'ninjaibot_is_safe_regex_pattern' ) && ! ninjaibot_is_safe_regex_pattern( $trigger_value ) ) {
      $this->redirect_to_admin_page( 'botshido-content-blocks', array(
        'tab'        => 'blocks_manager',
        'chatbot_id' => $chatbot_id,
        'msg'        => 'invalid_regex',
      ) );
    }

    if ( 'intent' === $trigger_type && isset( $_POST['trigger_value_intent'] ) ) {
      $intent_value = sanitize_text_field( wp_unslash( $_POST['trigger_value_intent'] ) );
      if ( '' !== $intent_value ) {
        $trigger_value = $intent_value;
      }
    }

    $priority = isset( $_POST['priority'] ) ? intval( wp_unslash( $_POST['priority'] ) ) : 100;
    if ( $priority < 1 ) {
      $priority = 1;
    }
    if ( $priority > 9999 ) {
      $priority = 9999;
    }

    $enabled      = isset( $_POST['enabled'] ) ? 1 : 0;
    $display_once = isset( $_POST['display_once'] ) ? 1 : 0;
    $delay_raw    = isset( $_POST['display_delay_ms'] ) ? intval( wp_unslash( $_POST['display_delay_ms'] ) ) : 0;
    $display_delay_ms = max( 0, min( 30000, $delay_raw ) );

    if ( '' === $block_id ) {
      $this->redirect_to_admin_page( 'botshido-content-blocks', array(
        'tab'        => 'blocks_manager',
        'chatbot_id' => $chatbot_id,
        'msg'        => 'invalid_block_id',
      ) );
    }

    // Parse guided flow fields when content_type is 'flow'.
    $flow_intro_message      = '';
    $flow_steps              = array();
    $flow_completion_message = '';
    $flow_completion_email   = '';
    if ( 'flow' === $content_type ) {
      $flow_intro_message = isset( $_POST['flow_intro_message'] )
        ? sanitize_textarea_field( wp_unslash( $_POST['flow_intro_message'] ) )
        : '';

      $raw_fields    = isset( $_POST['flow_steps_field'] )      ? (array) wp_unslash( $_POST['flow_steps_field'] )      : array();
      $raw_questions = isset( $_POST['flow_steps_question'] )   ? (array) wp_unslash( $_POST['flow_steps_question'] )   : array();
      $raw_types     = isset( $_POST['flow_steps_input_type'] ) ? (array) wp_unslash( $_POST['flow_steps_input_type'] ) : array();
      $raw_options   = isset( $_POST['flow_steps_options'] )    ? (array) wp_unslash( $_POST['flow_steps_options'] )    : array();
      $raw_ids       = isset( $_POST['flow_steps_id'] )         ? (array) wp_unslash( $_POST['flow_steps_id'] )         : array();
      $raw_next      = isset( $_POST['flow_steps_next'] )       ? (array) wp_unslash( $_POST['flow_steps_next'] )       : array();
      $raw_branches  = isset( $_POST['flow_steps_branches'] )   ? (array) wp_unslash( $_POST['flow_steps_branches'] )   : array();

      foreach ( $raw_fields as $i => $raw_field ) {
        $field      = sanitize_key( $raw_field );
        $question   = isset( $raw_questions[ $i ] ) ? sanitize_textarea_field( $raw_questions[ $i ] ) : '';
        if ( '' === $field || '' === $question ) {
          continue;
        }
        $input_type = ( isset( $raw_types[ $i ] ) && 'buttons' === $raw_types[ $i ] ) ? 'buttons' : 'text';
        $options    = array();
        if ( 'buttons' === $input_type && isset( $raw_options[ $i ] ) ) {
          foreach ( preg_split( '/\r?\n/', $raw_options[ $i ] ) as $opt ) {
            $opt = sanitize_text_field( $opt );
            if ( '' !== $opt ) {
              $options[] = $opt;
            }
          }
        }

        // Step ID: use submitted value or auto-generate.
        $step_id = isset( $raw_ids[ $i ] ) ? sanitize_key( trim( $raw_ids[ $i ] ) ) : '';
        if ( '' === $step_id ) {
          $step_id = 'step_' . $i;
        }

        // Default next step override.
        $next_step = isset( $raw_next[ $i ] ) ? sanitize_key( trim( $raw_next[ $i ] ) ) : '';

        // Branch routing: "Button label: step_id" one per line.
        $branches = array();
        if ( isset( $raw_branches[ $i ] ) && '' !== trim( $raw_branches[ $i ] ) ) {
          foreach ( preg_split( '/\r?\n/', $raw_branches[ $i ] ) as $line ) {
            $line = trim( $line );
            if ( '' === $line || strpos( $line, ':' ) === false ) {
              continue;
            }
            list( $btn_label, $target_id ) = explode( ':', $line, 2 );
            $btn_label = trim( $btn_label );
            $target_id = sanitize_key( trim( $target_id ) );
            if ( '' !== $btn_label && '' !== $target_id ) {
              $branches[ $btn_label ] = $target_id;
            }
          }
        }

        $step_data = array(
          'id'         => $step_id,
          'field'      => $field,
          'question'   => $question,
          'input_type' => $input_type,
          'options'    => $options,
        );
        if ( '' !== $next_step ) {
          $step_data['next'] = $next_step;
        }
        if ( ! empty( $branches ) ) {
          $step_data['branches'] = $branches;
        }

        $flow_steps[] = $step_data;
      }
      $flow_completion_message = isset( $_POST['flow_completion_message'] )
        ? sanitize_textarea_field( wp_unslash( $_POST['flow_completion_message'] ) )
        : '';
      $flow_completion_email = isset( $_POST['flow_completion_email'] )
        ? sanitize_email( wp_unslash( $_POST['flow_completion_email'] ) )
        : '';
    }

    $storage = function_exists( 'ninjaibot_get_content_block_storage' ) ? ninjaibot_get_content_block_storage() : null;
    $saved = false;
    if ( $storage instanceof NinjaiBot_Content_Block_Storage ) {
      $saved = $storage->save_block(
        $chatbot_id,
        array(
          'block_id'                => $block_id,
          'enabled'                 => $enabled,
          'priority'                => $priority,
          'content_type'            => $content_type,
          'content_value'           => $content_value,
          'trigger_type'            => $trigger_type,
          'trigger_value'           => $trigger_value,
          'display_once'            => $display_once,
          'display_delay_ms'        => $display_delay_ms,
          'flow_intro_message'      => $flow_intro_message,
          'flow_steps'              => $flow_steps,
          'flow_completion_message' => $flow_completion_message,
          'flow_completion_email'   => $flow_completion_email,
        ),
        $old_block_id
      );

      if ( $saved && function_exists( 'ninjaibot_i18n_register_content_blocks_strings' ) ) {
        ninjaibot_i18n_register_content_blocks_strings( $storage->get_blocks( $chatbot_id ) );
      }
    }

    if ( ! $saved ) {
      if ( $chatbot_id > 0 ) {
        $this->redirect_to_admin_page( 'botshido-content-blocks', array(
          'tab'        => 'blocks_manager',
          'chatbot_id' => $chatbot_id,
          'msg'        => 'save_failed',
        ) );
      }

      $blocks = get_option( 'ninjaibot_content_blocks', array() );
      if ( ! is_array( $blocks ) ) {
        $blocks = array();
      }

      if ( $old_block_id ) {
        $blocks = array_filter( $blocks, function ( $b ) use ( $old_block_id ) {
          return isset( $b['block_id'] ) && $b['block_id'] !== $old_block_id;
        } );
      }

      $blocks[] = array(
        'block_id'                => $block_id,
        'enabled'                 => $enabled,
        'priority'                => $priority,
        'content_type'            => $content_type,
        'content_value'           => $content_value,
        'trigger_type'            => $trigger_type,
        'trigger_value'           => $trigger_value,
        'display_once'            => $display_once,
        'display_delay_ms'        => $display_delay_ms,
        'flow_intro_message'      => $flow_intro_message,
        'flow_steps'              => $flow_steps,
        'flow_completion_message' => $flow_completion_message,
        'flow_completion_email'   => $flow_completion_email,
      );

      $blocks = array_values( $blocks );
      update_option( 'ninjaibot_content_blocks', $blocks );
      if ( function_exists( 'ninjaibot_i18n_register_content_blocks_strings' ) ) {
        ninjaibot_i18n_register_content_blocks_strings( $blocks );
      }
    }
    $redirect_tab = isset( $_POST['redirect_tab'] ) ? sanitize_text_field( wp_unslash( $_POST['redirect_tab'] ) ) : 'quick_questions';
    $allowed_tabs = array( 'quick_questions', 'blocks_manager' );
    if ( ! in_array( $redirect_tab, $allowed_tabs, true ) ) {
      $redirect_tab = 'quick_questions';
    }

    $this->redirect_to_admin_page( 'botshido-content-blocks', array(
      'tab'        => $redirect_tab,
      'chatbot_id' => $chatbot_id,
      'msg'        => 'saved',
    ) );
  }

  public function ninjaibot_delete_block() {
    if ( ! current_user_can( 'manage_options' ) ) {
      wp_die( esc_html__( 'Not allowed.', 'botshido' ) );
    }
    check_admin_referer( 'ninjaibot_delete_block', 'ninjaibot_nonce' );

    if ( ! isset( $_GET['block_id'] ) ) {
      wp_die( esc_html__( 'No block ID provided.', 'botshido' ) );
    }
    $block_id = sanitize_text_field( wp_unslash( $_GET['block_id'] ) );
    $chatbot_id = isset( $_GET['chatbot_id'] ) ? absint( wp_unslash( $_GET['chatbot_id'] ) ) : 0;

    $storage = function_exists( 'ninjaibot_get_content_block_storage' ) ? ninjaibot_get_content_block_storage() : null;
    $deleted = false;
    if ( $storage instanceof NinjaiBot_Content_Block_Storage ) {
      $deleted = $storage->delete_block( $chatbot_id, $block_id );
      if ( $deleted && function_exists( 'ninjaibot_i18n_register_content_blocks_strings' ) ) {
        ninjaibot_i18n_register_content_blocks_strings( $storage->get_blocks( $chatbot_id ) );
      }
    }

    if ( ! $deleted ) {
      if ( $chatbot_id > 0 ) {
        $this->redirect_to_admin_page( 'botshido-content-blocks', array(
          'tab'        => 'blocks_manager',
          'chatbot_id' => $chatbot_id,
          'msg'        => 'delete_failed',
        ) );
      }

      $blocks = get_option( 'ninjaibot_content_blocks', array() );
      if ( ! is_array( $blocks ) ) {
        $blocks = array();
      }

      $blocks = array_filter( $blocks, function ( $b ) use ( $block_id ) {
        return isset( $b['block_id'] ) && $b['block_id'] !== $block_id;
      } );

      update_option( 'ninjaibot_content_blocks', $blocks );
    }

    $this->redirect_to_admin_page( 'botshido-content-blocks', array( 'tab' => 'blocks_manager', 'chatbot_id' => $chatbot_id, 'msg' => 'saved' ) );
  }

}
