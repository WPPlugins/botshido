<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

/**
 * Admin-post handlers for Knowledge Base management (re-index, queue retry/clear).
 *
 * Extracted from NinjaiBot_Legacy_Admin. Hooks are registered in
 * NinjaiBot_Plugin::define_admin_hooks() through the Loader.
 */
class NinjaiBot_KB_Admin_Ajax {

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

  /**
   * Handle admin_post_ninjaibot_clear_kb_reindex_failure.
   *
   * @return void
   */
  public function ninjaibot_clear_kb_reindex_failure() {
    if ( ! current_user_can( 'manage_options' ) ) {
      wp_die( esc_html__( 'Not allowed.', 'botshido' ) );
    }

    check_admin_referer( 'ninjaibot_clear_kb_reindex_failure', 'ninjaibot_clear_nonce' );

    $chatbot_id = isset( $_POST['chatbot_id'] ) ? absint( wp_unslash( $_POST['chatbot_id'] ) ) : 0;
    $redirect_args = array(
      'page'       => 'botshido-sources',
      'tab'        => 'knowledge_base',
      'chatbot_id' => $chatbot_id,
      'msg'        => 'kb_queue_clear_failed',
    );

    if ( function_exists( 'ninjaibot_clear_failed_kb_reindex_job' ) && ninjaibot_clear_failed_kb_reindex_job( $chatbot_id ) ) {
      $redirect_args['msg'] = 'kb_queue_cleared';
      $redirect_args['message'] = __( 'Failed Knowledge Base job cleared.', 'botshido' );
    } else {
      $redirect_args['msg'] = 'kb_queue_clear_error';
      $redirect_args['message'] = __( 'No failed Knowledge Base job was available to clear.', 'botshido' );
    }

    $this->redirect_to_admin_page( 'botshido-sources', $redirect_args );
  }

  /**
   * Handle admin_post_ninjaibot_retry_kb_reindex_job.
   *
   * @return void
   */
  public function ninjaibot_retry_kb_reindex_job() {
    if ( ! current_user_can( 'manage_options' ) ) {
      wp_die( esc_html__( 'Not allowed.', 'botshido' ) );
    }

    check_admin_referer( 'ninjaibot_retry_kb_reindex_job', 'ninjaibot_retry_nonce' );

    $chatbot_id = isset( $_POST['chatbot_id'] ) ? absint( wp_unslash( $_POST['chatbot_id'] ) ) : 0;
    $redirect_args = array(
      'page'       => 'botshido-sources',
      'tab'        => 'knowledge_base',
      'chatbot_id' => $chatbot_id,
      'msg'        => 'kb_queue_retry_failed',
    );

    if ( function_exists( 'ninjaibot_retry_failed_kb_reindex_job' ) && ninjaibot_retry_failed_kb_reindex_job( $chatbot_id ) ) {
      $redirect_args['msg'] = 'kb_reindex_queued';
      $redirect_args['message'] = __( 'Failed Knowledge Base job re-queued. Processing will continue in the background.', 'botshido' );
    } else {
      $redirect_args['msg'] = 'kb_queue_retry_error';
      $redirect_args['message'] = __( 'No failed Knowledge Base job was available to retry.', 'botshido' );
    }

    $this->redirect_to_admin_page( 'botshido-sources', $redirect_args );
  }

  /**
   * Handle admin_post_ninjaibot_reindex_kb (all scopes: training data, WP content,
   * post selection, URL states, URL delete, single URL, training file upload).
   *
   * @return void
   */
  public function ninjaibot_reindex_kb() {
    if ( ! current_user_can( 'manage_options' ) ) {
      wp_die( esc_html__( 'Not allowed.', 'botshido' ) );
    }

    check_admin_referer( 'ninjaibot_reindex_kb', 'ninjaibot_nonce' );

    $chatbot_id = isset( $_POST['chatbot_id'] ) ? absint( wp_unslash( $_POST['chatbot_id'] ) ) : 0;
    $scope = isset( $_POST['reindex_scope'] ) ? sanitize_key( wp_unslash( $_POST['reindex_scope'] ) ) : 'all';
    $selected_post_types = isset( $_POST['kb_post_types'] ) ? (array) wp_unslash( $_POST['kb_post_types'] ) : array();
    $selected_post_types = array_values( array_unique( array_filter( array_map( 'sanitize_key', $selected_post_types ) ) ) );

    $redirect_args = array(
      'page'       => 'botshido-sources',
      'tab'        => 'knowledge_base',
      'msg'        => 'kb_reindexed',
      'chatbot_id' => $chatbot_id,
    );

    if ( 'training' === $scope ) {
      if ( function_exists( 'ninjaibot_build_kb_reindex_jobs' ) && function_exists( 'ninjaibot_enqueue_kb_reindex_jobs' ) ) {
        $jobs = ninjaibot_build_kb_reindex_jobs( 'training', $chatbot_id );
        if ( ninjaibot_enqueue_kb_reindex_jobs( $jobs ) ) {
          $redirect_args['msg'] = 'kb_reindex_queued';
          $redirect_args['message'] = __( 'Training data re-index queued. Processing will continue in the background.', 'botshido' );
        }
      }
    } elseif ( 'wp_content' === $scope ) {
      // Persist the KB content language when the form includes the field
      // (only rendered when a multilingual plugin is active). An empty value
      // means "all languages" and must overwrite a previous choice.
      if ( isset( $_POST['kb_language'] ) ) {
        $kb_language      = sanitize_key( wp_unslash( $_POST['kb_language'] ) );
        $active_languages = function_exists( 'ninjaibot_get_active_content_languages' ) ? ninjaibot_get_active_content_languages() : array();
        if ( '' !== $kb_language && ! isset( $active_languages[ $kb_language ] ) ) {
          $kb_language = '';
        }
        if ( function_exists( 'ninjaibot_update_kb_config_value' ) ) {
          ninjaibot_update_kb_config_value( $chatbot_id, 'kb_language', 'ninjaibot_kb_language', $kb_language );
        } else {
          update_option( 'ninjaibot_kb_language', $kb_language );
        }
      }

      if ( empty( $selected_post_types ) ) {
        $selected_post_types = function_exists( 'ninjaibot_get_kb_config_value' )
          ? (array) ninjaibot_get_kb_config_value( $chatbot_id, 'kb_post_types', 'ninjaibot_kb_post_types', array( 'page', 'post' ) )
          : (array) get_option( 'ninjaibot_kb_post_types', array( 'page', 'post' ) );
      } else {
        if ( function_exists( 'ninjaibot_update_kb_config_value' ) ) {
          ninjaibot_update_kb_config_value( $chatbot_id, 'kb_post_types', 'ninjaibot_kb_post_types', $selected_post_types );
        } else {
          update_option( 'ninjaibot_kb_post_types', $selected_post_types );
        }
      }

      $selected_posts = function_exists( 'ninjaibot_get_kb_config_value' )
        ? (array) ninjaibot_get_kb_config_value( $chatbot_id, 'kb_selected_posts', 'ninjaibot_kb_selected_posts', array() )
        : (array) get_option( 'ninjaibot_kb_selected_posts', array() );
      $selected_posts = array_values( array_unique( array_filter( array_map( 'intval', $selected_posts ) ) ) );

      if ( function_exists( 'ninjaibot_build_kb_reindex_jobs' ) && function_exists( 'ninjaibot_enqueue_kb_reindex_jobs' ) ) {
        $jobs = ninjaibot_build_kb_reindex_jobs( 'wp_content', $chatbot_id, $selected_post_types, $selected_posts );
        if ( ninjaibot_enqueue_kb_reindex_jobs( $jobs ) ) {
          $redirect_args['msg'] = 'kb_reindex_queued';
          $redirect_args['message'] = __( 'WordPress content re-index queued. Processing will continue in the background.', 'botshido' );
        }
      }
    } elseif ( 'wp_posts_selection' === $scope ) {
      $selected_posts = isset( $_POST['kb_selected_posts'] ) ? (array) wp_unslash( $_POST['kb_selected_posts'] ) : array();
      $selected_posts = array_values( array_unique( array_filter( array_map( 'intval', $selected_posts ) ) ) );
      if ( function_exists( 'ninjaibot_update_kb_config_value' ) ) {
        ninjaibot_update_kb_config_value( $chatbot_id, 'kb_selected_posts', 'ninjaibot_kb_selected_posts', $selected_posts );
      } else {
        update_option( 'ninjaibot_kb_selected_posts', $selected_posts );
      }

      $post_types = function_exists( 'ninjaibot_get_kb_config_value' )
        ? (array) ninjaibot_get_kb_config_value( $chatbot_id, 'kb_post_types', 'ninjaibot_kb_post_types', array( 'page', 'post' ) )
        : (array) get_option( 'ninjaibot_kb_post_types', array( 'page', 'post' ) );
      $post_types = array_values( array_unique( array_filter( array_map( 'sanitize_key', $post_types ) ) ) );
      if ( empty( $post_types ) ) {
        $post_types = array( 'page', 'post' );
      }

      if ( function_exists( 'ninjaibot_build_kb_reindex_jobs' ) && function_exists( 'ninjaibot_enqueue_kb_reindex_jobs' ) ) {
        $jobs = ninjaibot_build_kb_reindex_jobs( 'wp_posts_selection', $chatbot_id, $post_types, $selected_posts );
        if ( ninjaibot_enqueue_kb_reindex_jobs( $jobs ) ) {
          $redirect_args['msg'] = 'kb_reindex_queued';
          $redirect_args['message'] = __( 'Selected pages/posts saved. Re-indexing will continue in the background.', 'botshido' );
        } else {
          $redirect_args['msg'] = 'kb_post_selection_saved';
        }
      }
    } elseif ( 'save_url_states' === $scope ) {
      $all_keys = isset( $_POST['kb_url_all_keys'] ) ? (array) wp_unslash( $_POST['kb_url_all_keys'] ) : array();
      $all_keys = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $all_keys ) ) ) );

      $active_keys = isset( $_POST['kb_url_active_keys'] ) ? (array) wp_unslash( $_POST['kb_url_active_keys'] ) : array();
      $active_keys = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $active_keys ) ) ) );

      $active_keys = array_values( array_intersect( $all_keys, $active_keys ) );
      $excluded = array_values( array_diff( $all_keys, $active_keys ) );
      if ( function_exists( 'ninjaibot_update_kb_config_value' ) ) {
        ninjaibot_update_kb_config_value( $chatbot_id, 'kb_excluded_sources', 'ninjaibot_kb_excluded_sources', $excluded );
      } else {
        update_option( 'ninjaibot_kb_excluded_sources', $excluded );
      }

      $redirect_args['msg'] = 'kb_url_settings_saved';
    } elseif ( 'delete_urls' === $scope ) {
      $delete_keys = isset( $_POST['kb_url_delete_keys'] ) ? (array) wp_unslash( $_POST['kb_url_delete_keys'] ) : array();
      $delete_keys = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $delete_keys ) ) ) );

      if ( function_exists( 'ninjaibot_delete_kb_url_sources' ) ) {
        $deleted_count = (int) ninjaibot_delete_kb_url_sources( $delete_keys, $chatbot_id );
        $redirect_args['msg'] = 'kb_urls_deleted';
        $redirect_args['message'] = sprintf( /* translators: %d: number of deleted documents. */ __( '%d URL documents deleted.', 'botshido' ), $deleted_count );
      }
    } elseif ( 'single_url' === $scope ) {
      $kb_source_url = isset( $_POST['kb_source_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['kb_source_url'] ) ) ) : '';

      if ( '' === $kb_source_url ) {
        $redirect_args['msg'] = 'kb_url_error';
        $redirect_args['message'] = __( 'Please provide a URL.', 'botshido' );
      } elseif ( function_exists( 'ninjaibot_index_single_url_to_kb' ) ) {
        $result = ninjaibot_index_single_url_to_kb( $kb_source_url, $chatbot_id );
        if ( is_array( $result ) && ! empty( $result['success'] ) ) {
          $redirect_args['msg'] = 'kb_url_indexed';
          if ( ! empty( $result['message'] ) ) {
            $redirect_args['message'] = sanitize_text_field( $result['message'] );
          }
        } else {
          $redirect_args['msg'] = 'kb_url_error';
          $error_message = is_array( $result ) && ! empty( $result['message'] )
            ? sanitize_text_field( $result['message'] )
            : __( 'URL indexing failed.', 'botshido' );
          $redirect_args['message'] = $error_message;
        }
      }
    } elseif ( 'upload_training_file' === $scope ) {
      if ( empty( $_FILES['kb_training_file'] ) || ! is_array( $_FILES['kb_training_file'] ) ) {
        $redirect_args['msg'] = 'kb_training_file_error';
        $redirect_args['message'] = __( 'No file uploaded.', 'botshido' );
      } else {
        $file = $_FILES['kb_training_file'];
        if ( ! isset( $file['error'] ) || UPLOAD_ERR_OK !== (int) $file['error'] ) {
          $redirect_args['msg'] = 'kb_training_file_error';
          $redirect_args['message'] = __( 'Upload failed.', 'botshido' );
        } else {
          $filename = isset( $file['name'] ) ? sanitize_file_name( wp_unslash( $file['name'] ) ) : 'file.txt';
          $extension = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
          if ( ! in_array( $extension, array( 'txt', 'md' ), true ) ) {
            $redirect_args['msg'] = 'kb_training_file_error';
            $redirect_args['message'] = __( 'Only .txt and .md files are allowed.', 'botshido' );
          } else {
            $max_size = 2 * 1024 * 1024;
            $size = isset( $file['size'] ) ? (int) $file['size'] : 0;
            if ( $size <= 0 || $size > $max_size ) {
              $redirect_args['msg'] = 'kb_training_file_error';
              $redirect_args['message'] = __( 'File too large. Max 2MB.', 'botshido' );
            } else {
              $tmp_name = isset( $file['tmp_name'] ) ? $file['tmp_name'] : '';
              $imported = '';
              if ( $tmp_name && is_uploaded_file( $tmp_name ) ) {
                $checked      = wp_check_filetype_and_ext( $tmp_name, $filename );
                $checked_ext  = isset( $checked['ext'] ) ? strtolower( (string) $checked['ext'] ) : '';
                // wp_check_filetype_and_ext() returns false for .md because WordPress does not
                // include 'text/markdown' in its default allowed MIME types list. Since we already
                // validated the extension above and this is a plain-text import (not a media upload),
                // fall back to the pre-validated extension when the WordPress check returns nothing.
                if ( '' === $checked_ext && in_array( $extension, array( 'txt', 'md' ), true ) ) {
                  $checked_ext = $extension;
                }
                if ( ! in_array( $checked_ext, array( 'txt', 'md' ), true ) ) {
                  $redirect_args['msg']     = 'kb_training_file_error';
                  $redirect_args['message'] = __( 'Invalid file type.', 'botshido' );
                } else {
                  $raw = file_get_contents( $tmp_name );
                  if ( false !== $raw ) {
                    $imported = (string) $raw;
                  }
                }
              }

              if ( '' === trim( $imported ) ) {
                $redirect_args['msg'] = 'kb_training_file_error';
                $redirect_args['message'] = __( 'File is empty or unreadable.', 'botshido' );
              } else {
                $mode = isset( $_POST['kb_training_file_mode'] ) ? sanitize_key( wp_unslash( $_POST['kb_training_file_mode'] ) ) : 'append';
                if ( ! in_array( $mode, array( 'append', 'replace' ), true ) ) {
                  $mode = 'append';
                }

                $current = function_exists( 'ninjaibot_get_kb_config_value' )
                  ? (string) ninjaibot_get_kb_config_value( $chatbot_id, 'training_data', 'custom_ai_chatbot_training_data', '' )
                  : (string) get_option( 'custom_ai_chatbot_training_data', '' );
                if ( 'replace' === $mode ) {
                  $new_training_data = $imported;
                } else {
                  $header = "\n\n--- Imported file: " . $filename . ' (' . current_time( 'mysql' ) . ") ---\n";
                  $new_training_data = trim( $current . $header . $imported );
                }

                $max_length = 100000;
                if ( NinjaiBot_Settings_Admin::count_characters( $new_training_data ) > $max_length ) {
                  $redirect_args['msg'] = 'kb_training_file_error';
                  $redirect_args['message'] = __( 'Training data limit exceeded (100000 chars).', 'botshido' );
                } else {
                  if ( function_exists( 'ninjaibot_update_kb_config_value' ) ) {
                    ninjaibot_update_kb_config_value( $chatbot_id, 'training_data', 'custom_ai_chatbot_training_data', $new_training_data );
                  } else {
                    update_option( 'custom_ai_chatbot_training_data', $new_training_data );
                  }
                  $redirect_args['msg'] = 'kb_training_file_imported';
                  $redirect_args['message'] = __( 'Training file imported successfully.', 'botshido' );
                }
              }
            }
          }
        }
      }
    } else {
      if ( function_exists( 'ninjaibot_build_kb_reindex_jobs' ) && function_exists( 'ninjaibot_enqueue_kb_reindex_jobs' ) ) {
        $jobs = ninjaibot_build_kb_reindex_jobs( 'all', $chatbot_id );
        if ( ninjaibot_enqueue_kb_reindex_jobs( $jobs ) ) {
          $redirect_args['msg'] = 'kb_reindex_queued';
          $redirect_args['message'] = __( 'Knowledge Base re-index queued. Processing will continue in the background.', 'botshido' );
        }
      }
    }

    $this->redirect_to_admin_page( 'botshido-sources', $redirect_args );
  }

  /**
   * Save FAQ pairs submitted from the Knowledge Base tab and sync them to the KB.
   *
   * @return void
   */
  public function ninjaibot_save_faq_pairs() {
    if ( ! current_user_can( 'manage_options' ) ) {
      wp_die( esc_html__( 'Not allowed.', 'botshido' ) );
    }

    check_admin_referer( 'ninjaibot_save_faq_pairs', 'ninjaibot_faq_nonce' );

    $chatbot_id = isset( $_POST['chatbot_id'] ) ? absint( wp_unslash( $_POST['chatbot_id'] ) ) : 0;

    $raw_questions = isset( $_POST['faq_question'] ) && is_array( $_POST['faq_question'] ) ? wp_unslash( $_POST['faq_question'] ) : array();
    $raw_answers   = isset( $_POST['faq_answer'] )   && is_array( $_POST['faq_answer'] )   ? wp_unslash( $_POST['faq_answer'] )   : array();

    $pairs = array();
    $count = max( count( $raw_questions ), count( $raw_answers ) );
    for ( $i = 0; $i < $count; $i++ ) {
      $q = isset( $raw_questions[ $i ] ) ? sanitize_textarea_field( (string) $raw_questions[ $i ] ) : '';
      $a = isset( $raw_answers[ $i ] )   ? sanitize_textarea_field( (string) $raw_answers[ $i ] )   : '';
      if ( '' !== $q && '' !== $a ) {
        $pairs[] = array( 'question' => $q, 'answer' => $a );
      }
    }

    if ( function_exists( 'ninjaibot_update_kb_config_value' ) ) {
      ninjaibot_update_kb_config_value( $chatbot_id, 'faq_pairs', 'ninjaibot_faq_pairs', $pairs );
    } else {
      update_option( 'ninjaibot_faq_pairs', $pairs );
    }

    if ( function_exists( 'ninjaibot_sync_faq_to_kb' ) ) {
      // Reset hash to force re-sync even if pairs are identical to a prior save.
      if ( function_exists( 'ninjaibot_update_kb_config_value' ) ) {
        ninjaibot_update_kb_config_value( $chatbot_id, 'kb_faq_hash', 'ninjaibot_kb_faq_hash', '' );
      } else {
        delete_option( 'ninjaibot_kb_faq_hash' );
      }
      ninjaibot_sync_faq_to_kb( $pairs, $chatbot_id );
    }

    $this->redirect_to_admin_page(
      'botshido-sources',
      array(
        'tab'        => 'knowledge_base',
        'msg'        => 'kb_faq_saved',
        'chatbot_id' => $chatbot_id,
      )
    );
  }

}
