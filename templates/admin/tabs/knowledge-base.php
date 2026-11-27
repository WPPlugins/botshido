<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

$knowledge_base_view_data = isset( $knowledge_base_view_data ) && is_array( $knowledge_base_view_data ) ? $knowledge_base_view_data : array();
$knowledge_base_defaults  = array(
  'chatbot_id'                => 0,
  'docs_count'                => 0,
  'chunks_count'              => 0,
  'training_docs_count'       => 0,
  'wp_docs_count'             => 0,
  'url_docs_count'            => 0,
  'excluded_sources'          => array(),
  'training_chars'            => 0,
  'training_hash'             => '',
  'training_char_limit'       => 100000,
  'public_post_types'         => array(),
  'post_type_counts'          => array(),
  'selected_post_types'       => array( 'page', 'post' ),
  'selected_posts'            => array(),
  'available_posts'           => array(),
  'kb_languages'              => array(),
  'kb_language'               => '',
  'url_docs'                  => array(),
  'url_map'                   => array(),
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
  'indexed_docs'              => array(),
);
$knowledge_base_view_data     = wp_parse_args( $knowledge_base_view_data, $knowledge_base_defaults );

$chatbot_id                   = $knowledge_base_view_data['chatbot_id'];
$docs_count                   = $knowledge_base_view_data['docs_count'];
$chunks_count                 = $knowledge_base_view_data['chunks_count'];
$training_docs_count          = $knowledge_base_view_data['training_docs_count'];
$wp_docs_count                = $knowledge_base_view_data['wp_docs_count'];
$url_docs_count               = $knowledge_base_view_data['url_docs_count'];
$excluded_sources             = $knowledge_base_view_data['excluded_sources'];
$training_chars               = $knowledge_base_view_data['training_chars'];
$training_hash                = $knowledge_base_view_data['training_hash'];
$training_char_limit          = max( 1, (int) $knowledge_base_view_data['training_char_limit'] );
$training_pct                 = min( 100, (int) round( $training_chars / $training_char_limit * 100 ) );
$public_post_types            = $knowledge_base_view_data['public_post_types'];
$post_type_counts             = $knowledge_base_view_data['post_type_counts'];
$selected_post_types          = $knowledge_base_view_data['selected_post_types'];
$selected_posts               = $knowledge_base_view_data['selected_posts'];
$available_posts              = $knowledge_base_view_data['available_posts'];
$kb_languages                 = is_array( $knowledge_base_view_data['kb_languages'] ) ? $knowledge_base_view_data['kb_languages'] : array();
$kb_language                  = (string) $knowledge_base_view_data['kb_language'];
$url_docs                     = $knowledge_base_view_data['url_docs'];
$url_map                      = $knowledge_base_view_data['url_map'];
$indexed_docs                 = is_array( $knowledge_base_view_data['indexed_docs'] ) ? $knowledge_base_view_data['indexed_docs'] : array();
$queue_updated_at             = $knowledge_base_view_data['queue_updated_at'];
$queue_pending_count          = $knowledge_base_view_data['queue_pending_count'];
$queue_current_scope_label    = $knowledge_base_view_data['queue_current_scope_label'];
$queue_current_chunk_size     = $knowledge_base_view_data['queue_current_chunk_size'];
$queue_next_scope_label       = $knowledge_base_view_data['queue_next_scope_label'];
$queue_last_scope_label       = $knowledge_base_view_data['queue_last_scope_label'];
$queue_last_message           = $knowledge_base_view_data['queue_last_message'];
$queue_failed_scope_label     = $knowledge_base_view_data['queue_failed_scope_label'];
$queue_failed_message         = $knowledge_base_view_data['queue_failed_message'];
$queue_failed_at              = $knowledge_base_view_data['queue_failed_at'];
$queue_failed_retry_count     = $knowledge_base_view_data['queue_failed_retry_count'];
$queue_last_finished_at       = $knowledge_base_view_data['queue_last_finished_at'];
$queue_status                 = $knowledge_base_view_data['queue_status'];
$queue_progress_total         = $knowledge_base_view_data['queue_progress_total'];
$queue_progress_percentage    = $knowledge_base_view_data['queue_progress_percentage'];
$queue_progress_text          = $knowledge_base_view_data['queue_progress_text'];
$queue_remaining_chunks       = $knowledge_base_view_data['queue_remaining_chunks'];
$queue_refresh_url            = $knowledge_base_view_data['queue_refresh_url'];
$queue_auto_refresh_seconds   = $knowledge_base_view_data['queue_auto_refresh_seconds'];
$msg                          = $knowledge_base_view_data['msg'];
$msg_text                     = $knowledge_base_view_data['msg_text'];

$faq_pairs = function_exists( 'ninjaibot_get_kb_config_value' )
  ? (array) ninjaibot_get_kb_config_value( $chatbot_id, 'faq_pairs', 'ninjaibot_faq_pairs', array() )
  : (array) get_option( 'ninjaibot_faq_pairs', array() );
$faq_filled_count = 0;
foreach ( $faq_pairs as $faq_pair_check ) {
  if ( ! empty( $faq_pair_check['question'] ) ) {
    $faq_filled_count++;
  }
}
if ( empty( $faq_pairs ) ) {
  $faq_pairs = array( array( 'question' => '', 'answer' => '' ) );
}

$queue_status_badge_label = __( 'Idle', 'botshido' );
if ( 'failed' === $queue_status ) {
  $queue_status_badge_label = __( 'Failed', 'botshido' );
} elseif ( 'running' === $queue_status ) {
  $queue_status_badge_label = __( 'Running', 'botshido' );
} elseif ( 'queued' === $queue_status ) {
  $queue_status_badge_label = __( 'Queued', 'botshido' );
}

$queue_status_short = '';
if ( 'running' === $queue_status ) {
  $queue_status_short = sprintf( /* translators: %s: name of the knowledge base job being processed. */ __( 'Processing: %s', 'botshido' ), $queue_current_scope_label ? $queue_current_scope_label : __( 'a job', 'botshido' ) );
} elseif ( 'queued' === $queue_status ) {
  $queue_status_short = sprintf( /* translators: %d: number of queued jobs. */ __( '%d job(s) waiting.', 'botshido' ), $queue_pending_count );
} elseif ( 'failed' === $queue_status ) {
  $queue_status_short = __( 'Processing halted.', 'botshido' );
} elseif ( $queue_last_scope_label ) {
  $queue_status_short = sprintf( /* translators: %s: name of the last knowledge base job. */ __( 'Last: %s', 'botshido' ), $queue_last_scope_label );
}
?>


<?php /* ── Notices ───────────────────────────────────────────────────────── */ ?>
<?php if ( in_array( $msg, array( 'kb_reindexed', 'kb_reindex_queued', 'kb_post_selection_saved', 'kb_url_settings_saved', 'kb_url_indexed', 'kb_urls_deleted', 'kb_training_file_imported', 'kb_queue_cleared', 'kb_faq_saved' ), true ) ) : ?>
  <div class="notice notice-success is-dismissible">
    <p>
      <?php
      if ( $msg_text ) {
        echo esc_html( $msg_text );
      } elseif ( 'kb_reindex_queued' === $msg ) {
        esc_html_e( 'Knowledge Base re-index queued. Processing will continue in the background.', 'botshido' );
      } elseif ( 'kb_post_selection_saved' === $msg ) {
        esc_html_e( 'Selected pages/posts saved and indexed.', 'botshido' );
      } elseif ( 'kb_url_settings_saved' === $msg ) {
        esc_html_e( 'URL include/exclude settings saved.', 'botshido' );
      } elseif ( 'kb_url_indexed' === $msg ) {
        esc_html_e( 'URL indexed successfully.', 'botshido' );
      } elseif ( 'kb_urls_deleted' === $msg ) {
        esc_html_e( 'Selected URL documents deleted.', 'botshido' );
      } elseif ( 'kb_training_file_imported' === $msg ) {
        esc_html_e( 'Training file imported successfully.', 'botshido' );
      } elseif ( 'kb_faq_saved' === $msg ) {
        esc_html_e( 'FAQ pairs saved and indexed successfully.', 'botshido' );
      } else {
        esc_html_e( 'Knowledge Base re-indexed successfully.', 'botshido' );
      }
      ?>
    </p>
  </div>
<?php endif; ?>

<?php if ( in_array( $msg, array( 'kb_url_error', 'kb_training_file_error', 'kb_queue_retry_error', 'kb_queue_retry_failed', 'kb_queue_clear_error', 'kb_queue_clear_failed' ), true ) ) : ?>
  <div class="notice notice-error is-dismissible">
    <p><?php echo esc_html( $msg_text ? $msg_text : __( 'Operation failed.', 'botshido' ) ); ?></p>
  </div>
<?php endif; ?>

<?php
if ( 1 === (int) get_option( 'ninjaibot_embedding_enabled', 0 ) && $chunks_count > 0 ) {
  global $wpdb;
  $chunks_tbl     = $wpdb->prefix . 'ninjaibot_kb_chunks';
  $chunks_has_emb = function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $chunks_tbl, 'embedding' );
  $missing_count  = 0;
  if ( $chunks_has_emb ) {
    $embedding_scope = ninjaibot_table_has_column( $chunks_tbl, 'chatbot_id' ) ? $wpdb->prepare( ' AND chatbot_id = %d', absint( $chatbot_id ) ) : '';
    $missing_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$chunks_tbl} WHERE embedding IS NULL" . $embedding_scope ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
  }
  if ( ! $chunks_has_emb || $missing_count > 0 ) {
    ?>
    <div class="notice notice-warning">
      <p>
        <strong><?php esc_html_e( 'Semantic Embeddings enabled — re-index required.', 'botshido' ); ?></strong>
        <?php if ( $missing_count > 0 ) : ?>
          <?php echo esc_html( sprintf( /* translators: %d: number of chunks. */ __( '%d chunk(s) are missing embeddings.', 'botshido' ), $missing_count ) ); ?>
        <?php endif; ?>
        <?php esc_html_e( 'Run a full Knowledge Base re-index so embeddings are generated for all existing chunks.', 'botshido' ); ?>
      </p>
    </div>
    <?php
  }
}
?>

<?php /* ── Auto-refresh guard ──────────────────────────────────────────────── */ ?>
<?php if ( $queue_auto_refresh_seconds > 0 ) : ?>
<?php botshido_inline_open(); ?>
(function () {
  var dirty        = false;
  var refreshSecs  = <?php echo (int) $queue_auto_refresh_seconds; ?>;
  var refreshUrl   = <?php echo wp_json_encode( $queue_refresh_url ); ?>;
  var remaining    = refreshSecs;
  var fillEl       = document.getElementById( 'ninjaibot-kb-refresh-fill' );
  var labelEl      = document.getElementById( 'ninjaibot-kb-refresh-label' );

  /* Mark dirty when the user touches any form field. The focusin listener is
     essential for file inputs: the OS file picker blocks 'change' until it is
     closed, and a refresh fired while the picker is open would discard the
     user's selection — focus lands on the input before the picker opens. */
  document.addEventListener( 'focusin', function ( e ) { if ( e.target.matches( 'input,textarea,select,button' ) ) { dirty = true; } } );
  document.addEventListener( 'input',  function ( e ) { if ( e.target.matches( 'input,textarea,select' ) ) { dirty = true; } } );
  document.addEventListener( 'change', function ( e ) { if ( e.target.matches( 'input,select' ) ) { dirty = true; } } );

  var interval = window.setInterval( function () {
    if ( dirty ) {
      window.clearInterval( interval );
      if ( fillEl ) { fillEl.style.background = '#f0b429'; fillEl.style.width = '100%'; }
      if ( labelEl ) { labelEl.textContent = <?php echo wp_json_encode( __( 'Auto-refresh paused — you have unsaved changes.', 'botshido' ) ); ?>; }
      return;
    }
    remaining--;
    var pct = ( ( refreshSecs - remaining ) / refreshSecs ) * 100;
    if ( fillEl )  { fillEl.style.width = pct + '%'; }
    if ( labelEl ) { labelEl.textContent = <?php echo wp_json_encode( __( 'Refreshing in', 'botshido' ) ); ?> + ' ' + remaining + 's'; }
    if ( remaining <= 0 ) {
      window.clearInterval( interval );
      window.location.replace( refreshUrl );
    }
  }, 1000 );
}());
<?php botshido_inline_js_close( 'botshido-kb-js-1' ); ?>
<?php endif; ?>

<?php /* ════════════════════════════════════════════════════════════════════
   FAILED-JOB ALERT — always at the top, never hidden behind a collapsible
   ═══════════════════════════════════════════════════════════════════════ */ ?>
<?php
$embedding_configuration_warning = class_exists( 'NinjaiBot_Embedding_Service' )
  ? NinjaiBot_Embedding_Service::get_configuration_warning( $chatbot_id ) : '';
if ( '' !== $embedding_configuration_warning ) : ?>
  <div class="notice notice-warning inline ninjaibot-embedding-warning" role="status">
    <p><?php echo esc_html( $embedding_configuration_warning ); ?></p>
  </div>
<?php endif; ?>
<?php if ( 'failed' === $queue_status ) : ?>
  <div class="ninjaibot-kb-section">
    <div style="padding:14px 16px; border-radius:6px; border:1px solid #d63638; background:#fcf0f1;">
      <p style="margin:0 0 6px 0; font-weight:600;"><?php esc_html_e( 'Queue paused — a job failed.', 'botshido' ); ?></p>
      <?php if ( $queue_failed_scope_label ) : ?>
        <p style="margin:0 0 4px 0;">
          <strong><?php esc_html_e( 'Scope:', 'botshido' ); ?></strong>
          <?php echo esc_html( $queue_failed_scope_label ); ?>
          <?php if ( $queue_failed_at ) : ?>
            <span style="color:#646970;">(<?php echo esc_html( $queue_failed_at ); ?>)</span>
          <?php endif; ?>
        </p>
      <?php endif; ?>
      <?php if ( $queue_failed_message ) : ?>
        <p style="margin:0 0 4px 0;"><strong><?php esc_html_e( 'Error:', 'botshido' ); ?></strong> <?php echo esc_html( $queue_failed_message ); ?></p>
      <?php endif; ?>
      <?php if ( $queue_failed_retry_count > 0 ) : ?>
        <p style="margin:0 0 10px 0; color:#646970;"><?php printf( /* translators: %d: number of retry attempts. */ esc_html__( 'Retry attempts: %d', 'botshido' ), esc_html( (string) $queue_failed_retry_count ) ); ?></p>
      <?php endif; ?>
      <div style="display:flex; gap:8px; flex-wrap:wrap;">
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
          <?php wp_nonce_field( 'ninjaibot_retry_kb_reindex_job', 'ninjaibot_retry_nonce' ); ?>
          <input type="hidden" name="action" value="ninjaibot_retry_kb_reindex_job">
          <input type="hidden" name="chatbot_id" value="<?php echo esc_attr( (string) $chatbot_id ); ?>">
          <button type="submit" class="button button-primary"><?php esc_html_e( 'Retry Failed Job', 'botshido' ); ?></button>
        </form>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
          <?php wp_nonce_field( 'ninjaibot_clear_kb_reindex_failure', 'ninjaibot_clear_nonce' ); ?>
          <input type="hidden" name="action" value="ninjaibot_clear_kb_reindex_failure">
          <input type="hidden" name="chatbot_id" value="<?php echo esc_attr( (string) $chatbot_id ); ?>">
          <button type="submit" class="button button-secondary"><?php esc_html_e( 'Dismiss Error', 'botshido' ); ?></button>
        </form>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php /* ════════════════════════════════════════════════════════════════════
   SECTION 1 — COMPACT STATUS BAR + QUICK ACTIONS
   ═══════════════════════════════════════════════════════════════════════ */ ?>
<div class="ninjaibot-kb-section">
  <div class="ninjaibot-kb-card">
    <div class="ninjaibot-kb-statusbar">
      <div class="ninjaibot-kb-statusbar-stats">
        <div class="ninjaibot-kb-stat-inline">
          <span class="ninjaibot-kb-stat-value"><?php echo esc_html( (string) $docs_count ); ?></span>
          <span class="ninjaibot-kb-stat-label"><?php esc_html_e( 'Documents', 'botshido' ); ?></span>
        </div>
        <div class="ninjaibot-kb-stat-inline">
          <span class="ninjaibot-kb-stat-value"><?php echo esc_html( (string) $chunks_count ); ?></span>
          <span class="ninjaibot-kb-stat-label"><?php esc_html_e( 'Chunks', 'botshido' ); ?></span>
        </div>
        <div class="ninjaibot-kb-stat-inline">
          <span class="ninjaibot-kb-stat-value"><?php echo esc_html( (string) $wp_docs_count ); ?></span>
          <span class="ninjaibot-kb-stat-label"><?php esc_html_e( 'WP Posts', 'botshido' ); ?></span>
        </div>
        <div class="ninjaibot-kb-stat-inline">
          <span class="ninjaibot-kb-stat-value"><?php echo esc_html( (string) $url_docs_count ); ?></span>
          <span class="ninjaibot-kb-stat-label"><?php esc_html_e( 'URL Docs', 'botshido' ); ?></span>
        </div>
        <span class="ninjaibot-kb-queue-badge is-<?php echo esc_attr( $queue_status ); ?>" title="<?php esc_attr_e( 'Reindex queue status', 'botshido' ); ?>">
          <?php echo esc_html( $queue_status_badge_label ); ?>
        </span>
        <?php if ( $queue_status_short ) : ?>
          <span style="font-size:12px; color:#646970;"><?php echo esc_html( $queue_status_short ); ?></span>
        <?php endif; ?>
      </div>

      <?php /* Quick reindex actions */ ?>
      <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ninjaibot-kb-statusbar-actions">
        <?php wp_nonce_field( 'ninjaibot_reindex_kb', 'ninjaibot_nonce' ); ?>
        <input type="hidden" name="action" value="ninjaibot_reindex_kb">
        <input type="hidden" name="chatbot_id" value="<?php echo esc_attr( (string) $chatbot_id ); ?>">
        <button type="submit" name="reindex_scope" value="all" class="button button-primary"><?php esc_html_e( 'Re-index All Sources', 'botshido' ); ?></button>
        <button type="submit" name="reindex_scope" value="training" class="button"><?php esc_html_e( 'Re-index Training Data', 'botshido' ); ?></button>
      </form>
    </div>

    <?php /* Batch progress bar — only when running or queued */ ?>
    <?php if ( $queue_progress_total > 0 && in_array( $queue_status, array( 'running', 'queued' ), true ) ) : ?>
      <div style="margin-top:12px;">
        <div style="display:flex; justify-content:space-between; gap:6px; margin-bottom:4px; font-size:12px; color:#646970;">
          <span><?php esc_html_e( 'Batch Progress', 'botshido' ); ?></span>
          <span><?php echo esc_html( $queue_progress_text ); ?></span>
        </div>
        <div class="ninjaibot-kb-progress-bar">
          <div class="ninjaibot-kb-progress-fill" style="width:<?php echo esc_attr( (string) min( 100, max( 0, $queue_progress_percentage ) ) ); ?>%; background:#2271b1;"></div>
        </div>
      </div>
    <?php endif; ?>

    <?php /* Auto-refresh countdown */ ?>
    <?php if ( $queue_auto_refresh_seconds > 0 ) : ?>
      <div class="ninjaibot-kb-refresh-row">
        <span id="ninjaibot-kb-refresh-label"><?php echo esc_html( sprintf( /* translators: %d: seconds until the next automatic refresh. */ __( 'Refreshing in %ds', 'botshido' ), $queue_auto_refresh_seconds ) ); ?></span>
        <div class="ninjaibot-kb-refresh-track">
          <div class="ninjaibot-kb-refresh-fill" id="ninjaibot-kb-refresh-fill"></div>
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php /* ════════════════════════════════════════════════════════════════════
   SECTION 2 — CONTENT SOURCES (accordion: one open at a time)
   ═══════════════════════════════════════════════════════════════════════ */ ?>
<div class="ninjaibot-kb-section" style="margin-bottom:24px;">
  <div class="ninjaibot-kb-section-header">
    <h3><?php esc_html_e( 'Content Sources', 'botshido' ); ?></h3>
    <details class="ninjaibot-help"><summary><?php esc_html_e( 'How does the chatbot use these sources?', 'botshido' ); ?></summary>
      <p><?php esc_html_e( 'Add facts here, such as services, policies and FAQs. The Base Prompt defines how the assistant behaves; these sources provide what it knows about your business.', 'botshido' ); ?></p>
      <p><?php esc_html_e( 'Indexing splits content into searchable passages. At each question, relevant passages are sent to the AI; this does not retrain the model. Wait for indexing to finish before testing new content.', 'botshido' ); ?></p>
      <p><?php esc_html_e( 'Embeddings help find related meanings and require a compatible provider key. After enabling embeddings or changing their model, run Re-index All Sources. This can incur additional API charges.', 'botshido' ); ?></p>
      <p><?php esc_html_e( 'WooCommerce and other integrations retrieve current data during the chat. Their results do not appear in this source list; check them in Integrations.', 'botshido' ); ?></p>
    </details>
  </div>

  <?php /* ── Training Data ─────────────────────────────────────────────── */ ?>
  <details class="ninjaibot-kb-accordion" id="ninjaibot-kb-acc-training" open>
    <summary>
      <?php esc_html_e( 'Training Data', 'botshido' ); ?>
      <span class="ninjaibot-kb-accordion-meta <?php echo $training_pct >= 90 ? 'ninjaibot-kb-char-critical' : ( $training_pct >= 70 ? 'ninjaibot-kb-char-warn' : '' ); ?>">
        <?php echo esc_html( number_format( $training_chars ) . ' / ' . number_format( $training_char_limit ) . ' ' . __( 'chars', 'botshido' ) . ' (' . $training_pct . '%)' ); ?>
      </span>
    </summary>
    <div class="ninjaibot-kb-accordion-body">
      <div style="margin-bottom:14px;" title="<?php esc_attr_e( 'Inline Training Data field usage. This content is chunked into the KB via RAG — it is not sent verbatim on every request.', 'botshido' ); ?>">
        <div class="ninjaibot-kb-progress-bar">
          <div class="ninjaibot-kb-progress-fill" style="width:<?php echo esc_attr( (string) $training_pct ); ?>%; background:<?php echo $training_pct >= 90 ? '#d63638' : ( $training_pct >= 70 ? '#dba617' : '#2e7d32' ); ?>;"></div>
        </div>
      </div>

      <p style="margin-top:0; color:#646970; font-size:13px;">
        <?php esc_html_e( 'Factual knowledge about your business, products, or services. This content is chunked into the Knowledge Base and retrieved automatically via RAG — it is not sent on every request.', 'botshido' ); ?>
      </p>
      <form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
        <?php
        settings_fields( 'custom_ai_chatbot_settings_group_training' );
        echo '<input type="hidden" name="chatbot_id" value="' . esc_attr( (string) $chatbot_id ) . '" />';
        $training_data_value = function_exists( 'ninjaibot_get_kb_config_value' )
          ? (string) ninjaibot_get_kb_config_value( $chatbot_id, 'training_data', 'custom_ai_chatbot_training_data', '' )
          : (string) get_option( 'custom_ai_chatbot_training_data', '' );
        ?>
        <textarea id="custom_ai_chatbot_training_data" data-limit-message="<?php /* translators: %d: character limit */ echo esc_attr( sprintf( __( 'Training Data exceeds the %d-character limit for the inline field. For larger datasets, use file import or URL indexing in the Knowledge Base tab.', 'botshido' ), 100000 ) ); ?>" name="custom_ai_chatbot_training_data"
                  rows="10" style="width:100%; max-width:860px; font-family:monospace; font-size:13px;"><?php echo esc_textarea( $training_data_value ); ?></textarea>
        <p style="margin:4px 0 12px; font-size:12px; color:#646970;">
          <?php esc_html_e( 'Characters:', 'botshido' ); ?> <span id="training_data_char_count">0</span>
          / <?php echo esc_html( number_format( $training_char_limit ) ); ?>
        </p>
        <?php submit_button( __( 'Save and Reindex', 'botshido' ), 'primary', 'submit', false ); ?>
      </form>

      <?php /* File import */ ?>
      <div class="ninjaibot-kb-subcard" style="margin-top:16px;">
        <p class="ninjaibot-kb-card-title"><?php esc_html_e( 'Import from File', 'botshido' ); ?></p>
        <p style="margin-top:0; color:#646970; font-size:13px;">
          <?php esc_html_e( 'Upload a .txt or .md file to append or replace the inline training data above (max 2 MB).', 'botshido' ); ?>
        </p>
        <form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="ninjaibot-kb-file-import-form">
          <?php wp_nonce_field( 'ninjaibot_reindex_kb', 'ninjaibot_nonce' ); ?>
          <input type="hidden" name="action" value="ninjaibot_reindex_kb">
          <input type="hidden" name="chatbot_id" value="<?php echo esc_attr( (string) $chatbot_id ); ?>">
          <input type="hidden" name="reindex_scope" value="upload_training_file">
          <div style="margin-bottom:10px;">
            <input type="file" name="kb_training_file" accept=".txt,.md,text/plain,text/markdown" required>
          </div>
          <div style="display:flex; gap:16px; flex-wrap:wrap; margin-bottom:12px;">
            <label style="font-size:13px;">
              <input type="radio" name="kb_training_file_mode" value="append" checked>
              <?php esc_html_e( 'Append to existing training data', 'botshido' ); ?>
            </label>
            <label style="font-size:13px;">
              <input type="radio" name="kb_training_file_mode" value="replace" id="ninjaibot-kb-mode-replace">
              <span style="color:#d63638; font-weight:600;"><?php esc_html_e( 'Replace training data', 'botshido' ); ?></span>
            </label>
          </div>
          <button type="submit" class="button"><?php esc_html_e( 'Import and Reindex', 'botshido' ); ?></button>
        </form>
      </div>
    </div>
  </details>

  <?php /* ── FAQ ───────────────────────────────────────────────────────── */ ?>
  <details class="ninjaibot-kb-accordion" id="ninjaibot-kb-acc-faq">
    <summary>
      <?php esc_html_e( 'FAQ', 'botshido' ); ?>
      <span class="ninjaibot-kb-accordion-meta"><?php printf( /* translators: %d: number of FAQ pairs. */ esc_html__( '%d pair(s)', 'botshido' ), (int) $faq_filled_count ); ?></span>
    </summary>
    <div class="ninjaibot-kb-accordion-body">
      <p style="margin-top:0; color:#646970; font-size:13px;">
        <?php esc_html_e( 'Each question/answer pair is stored as its own Knowledge Base chunk and retrieved via RAG when the user asks something similar.', 'botshido' ); ?>
      </p>
      <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <?php wp_nonce_field( 'ninjaibot_save_faq_pairs', 'ninjaibot_faq_nonce' ); ?>
        <input type="hidden" name="action" value="ninjaibot_save_faq_pairs">
        <input type="hidden" name="chatbot_id" value="<?php echo esc_attr( (string) $chatbot_id ); ?>">

        <table id="ninjaibot-faq-table" class="widefat" style="max-width:860px; margin-bottom:10px;">
          <thead>
            <tr>
              <th style="width:40%;"><?php esc_html_e( 'Question', 'botshido' ); ?></th>
              <th><?php esc_html_e( 'Answer', 'botshido' ); ?></th>
              <th style="width:80px;"></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ( $faq_pairs as $pair ) :
              $faq_q = isset( $pair['question'] ) ? $pair['question'] : '';
              $faq_a = isset( $pair['answer'] )   ? $pair['answer']   : '';
            ?>
            <tr class="ninjaibot-faq-row">
              <td><textarea name="faq_question[]" rows="2" class="large-text" style="font-size:13px;" placeholder="<?php esc_attr_e( 'e.g. What are your opening hours?', 'botshido' ); ?>"><?php echo esc_textarea( $faq_q ); ?></textarea></td>
              <td><textarea name="faq_answer[]" rows="2" class="large-text" style="font-size:13px;" placeholder="<?php esc_attr_e( 'e.g. We are open Monday to Friday, 9am – 6pm.', 'botshido' ); ?>"><?php echo esc_textarea( $faq_a ); ?></textarea></td>
              <td><button type="button" class="button ninjaibot-faq-remove"><?php esc_html_e( 'Remove', 'botshido' ); ?></button></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>

        <p style="margin:0 0 12px;">
          <button type="button" class="button" id="ninjaibot-faq-add"><?php esc_html_e( '+ Add question', 'botshido' ); ?></button>
        </p>
        <?php submit_button( __( 'Save and Reindex', 'botshido' ), 'primary', 'submit', false ); ?>
      </form>
    </div>
  </details>

  <?php /* ── WordPress Content ─────────────────────────────────────────── */ ?>
  <details class="ninjaibot-kb-accordion" id="ninjaibot-kb-acc-wp">
    <summary>
      <?php esc_html_e( 'WordPress Content', 'botshido' ); ?>
      <span class="ninjaibot-kb-accordion-meta"><?php printf( /* translators: %d: number of indexed documents. */ esc_html__( '%d indexed', 'botshido' ), (int) $wp_docs_count ); ?></span>
    </summary>
    <div class="ninjaibot-kb-accordion-body">

      <?php /* Index by post type */ ?>
      <div class="ninjaibot-kb-subcard">
        <p class="ninjaibot-kb-card-title"><?php esc_html_e( 'Index by Content Type', 'botshido' ); ?></p>
        <p style="margin-top:0; color:#646970; font-size:13px;"><?php esc_html_e( 'All published content of the checked types will be indexed. If you select specific pages or posts below, only those are indexed among pages and posts, whether or not Page and Post are checked here.', 'botshido' ); ?></p>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
          <?php wp_nonce_field( 'ninjaibot_reindex_kb', 'ninjaibot_nonce' ); ?>
          <input type="hidden" name="action" value="ninjaibot_reindex_kb">
          <input type="hidden" name="chatbot_id" value="<?php echo esc_attr( (string) $chatbot_id ); ?>">
          <input type="hidden" name="reindex_scope" value="wp_content">
          <fieldset style="margin:0 0 12px 0; border:none; padding:0;">
            <?php foreach ( $public_post_types as $post_type_slug => $post_type_obj ) :
              $pt_label = $post_type_obj->labels->singular_name ? $post_type_obj->labels->singular_name : $post_type_slug;
              $pt_count = isset( $post_type_counts[ $post_type_slug ] ) ? (int) $post_type_counts[ $post_type_slug ] : 0;
            ?>
              <label style="display:inline-flex; align-items:center; gap:5px; margin:0 16px 8px 0; font-size:13px;">
                <input type="checkbox" name="kb_post_types[]" value="<?php echo esc_attr( $post_type_slug ); ?>" <?php checked( in_array( $post_type_slug, $selected_post_types, true ) ); ?>>
                <?php echo esc_html( $pt_label ); ?>
                <span style="color:#646970;">(<?php echo esc_html( (string) $pt_count ); ?>)</span>
              </label>
            <?php endforeach; ?>
          </fieldset>
          <?php if ( ! empty( $kb_languages ) ) : ?>
            <div style="margin:0 0 12px 0;">
              <label for="ninjaibot-kb-language" style="display:block; margin-bottom:4px; font-size:13px; font-weight:600;"><?php esc_html_e( 'Content Language', 'botshido' ); ?></label>
              <select id="ninjaibot-kb-language" name="kb_language">
                <option value="" <?php selected( '' === $kb_language ); ?>><?php esc_html_e( 'All languages', 'botshido' ); ?></option>
                <?php foreach ( $kb_languages as $kb_lang_code => $kb_lang_name ) : ?>
                  <option value="<?php echo esc_attr( $kb_lang_code ); ?>" <?php selected( $kb_language, $kb_lang_code ); ?>><?php echo esc_html( $kb_lang_name ); ?></option>
                <?php endforeach; ?>
              </select>
              <p style="margin:4px 0 0; font-size:12px; color:#646970;"><?php esc_html_e( 'Only content in this language will be indexed and listed below. Useful when running one chatbot per language.', 'botshido' ); ?></p>
            </div>
          <?php endif; ?>
          <button type="submit" class="button"><?php esc_html_e( 'Save and Re-index', 'botshido' ); ?></button>
        </form>
      </div>

      <?php /* Select specific posts */ ?>
      <div class="ninjaibot-kb-subcard">
        <p class="ninjaibot-kb-card-title"><?php esc_html_e( 'Select Specific Pages / Posts', 'botshido' ); ?></p>
        <p style="margin-top:0; color:#646970; font-size:13px;"><?php esc_html_e( 'Among pages and posts, only the items checked here will be indexed; the other content types checked above are always indexed in full. Leave all unchecked to index every page and post of the types checked above.', 'botshido' ); ?></p>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
          <?php wp_nonce_field( 'ninjaibot_reindex_kb', 'ninjaibot_nonce' ); ?>
          <input type="hidden" name="action" value="ninjaibot_reindex_kb">
          <input type="hidden" name="chatbot_id" value="<?php echo esc_attr( (string) $chatbot_id ); ?>">
          <input type="hidden" name="reindex_scope" value="wp_posts_selection">
          <?php if ( empty( $available_posts ) ) : ?>
            <p><?php esc_html_e( 'No published pages or posts found.', 'botshido' ); ?></p>
          <?php else : ?>
            <input type="text" class="ninjaibot-kb-post-filter" id="ninjaibot-kb-post-filter" placeholder="<?php esc_attr_e( 'Filter by title…', 'botshido' ); ?>">
            <div class="ninjaibot-kb-post-list" id="ninjaibot-kb-post-list">
              <?php foreach ( $available_posts as $post_id ) :
                $post_type = get_post_type( $post_id );
              ?>
                <label>
                  <input type="checkbox" name="kb_selected_posts[]" value="<?php echo esc_attr( (string) $post_id ); ?>" <?php checked( in_array( (int) $post_id, $selected_posts, true ) ); ?>>
                  <span style="color:#646970; font-size:11px; text-transform:uppercase;">[<?php echo esc_html( (string) $post_type ); ?>]</span>
                  <?php echo esc_html( get_the_title( $post_id ) ); ?>
                </label>
              <?php endforeach; ?>
            </div>
            <p style="margin:0 0 10px; font-size:12px; color:#646970;">
              <?php echo esc_html( sprintf( /* translators: %d: number of available items. */ __( '%d item(s) available', 'botshido' ), count( $available_posts ) ) ); ?>
              <?php if ( ! empty( $selected_posts ) ) : ?>
                — <?php echo esc_html( sprintf( /* translators: %d: number of selected items. */ __( '%d selected', 'botshido' ), count( $selected_posts ) ) ); ?>
              <?php endif; ?>
            </p>
          <?php endif; ?>
          <button type="submit" class="button button-secondary"><?php esc_html_e( 'Save Selection and Reindex', 'botshido' ); ?></button>
        </form>
      </div>
    </div>
  </details>

  <?php /* ── External URLs ─────────────────────────────────────────────── */ ?>
  <details class="ninjaibot-kb-accordion" id="ninjaibot-kb-acc-urls" <?php if ( in_array( $msg, array( 'kb_url_error', 'kb_url_indexed', 'kb_url_settings_saved', 'kb_urls_deleted' ), true ) ) : ?>open<?php endif; ?>>
    <summary>
      <?php esc_html_e( 'External URLs', 'botshido' ); ?>
      <span class="ninjaibot-kb-accordion-meta"><?php printf( /* translators: %d: number of indexed documents. */ esc_html__( '%d indexed', 'botshido' ), (int) $url_docs_count ); ?></span>
    </summary>
    <div class="ninjaibot-kb-accordion-body">

      <?php if ( file_exists( __DIR__ . '/partials/kb-url-import__premium_only.php' ) ) : ?>
        <?php include __DIR__ . '/partials/kb-url-import__premium_only.php'; ?>
      <?php else : ?>
        <?php ninjaibot_render_pro_upsell( __( 'Import external pages', 'botshido' ), __( 'Add public pages from other websites to the knowledge base, such as a supplier catalogue or a help centre, and re-index them when they change.', 'botshido' ) ); ?>
      <?php endif; ?>

      <?php /* Manage indexed URLs */ ?>
      <?php if ( ! empty( $url_docs ) ) : ?>
        <div class="ninjaibot-kb-subcard">
          <p class="ninjaibot-kb-card-title"><?php printf( /* translators: %d: number of indexed URLs. */ esc_html__( 'Indexed URLs (%d)', 'botshido' ), count( $url_docs ) ); ?></p>
          <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <?php wp_nonce_field( 'ninjaibot_reindex_kb', 'ninjaibot_nonce' ); ?>
            <input type="hidden" name="action" value="ninjaibot_reindex_kb">
            <input type="hidden" name="chatbot_id" value="<?php echo esc_attr( (string) $chatbot_id ); ?>">
            <table class="widefat striped ninjaibot-kb-url-table">
              <thead>
                <tr>
                  <th><?php esc_html_e( 'Title', 'botshido' ); ?></th>
                  <th><?php esc_html_e( 'URL', 'botshido' ); ?></th>
                  <th><?php esc_html_e( 'Last Indexed', 'botshido' ); ?></th>
                  <th class="ninjaibot-kb-url-check" title="<?php esc_attr_e( 'Uncheck to exclude this URL from search results without deleting it.', 'botshido' ); ?>"><?php esc_html_e( 'Active', 'botshido' ); ?> &#9432;</th>
                  <th class="ninjaibot-kb-url-check"><?php esc_html_e( 'Re-index', 'botshido' ); ?></th>
                  <th class="ninjaibot-kb-url-check" title="<?php esc_attr_e( 'Check then click "Delete Checked URLs" to permanently remove.', 'botshido' ); ?>"><?php esc_html_e( 'Delete', 'botshido' ); ?> &#9432;</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ( $url_docs as $doc_index => $doc ) :
                  $source_key   = isset( $doc['source_key'] ) ? (string) $doc['source_key'] : '';
                  $is_active    = ! in_array( $source_key, $excluded_sources, true );
                  $resolved_url = isset( $url_map[ $source_key ] ) ? (string) $url_map[ $source_key ] : '';
                  $updated_at   = isset( $doc['updated_at'] ) ? (string) $doc['updated_at'] : '';
                ?>
                  <tr>
                    <td><?php echo esc_html( isset( $doc['title'] ) ? (string) $doc['title'] : '' ); ?></td>
                    <td>
                      <input type="hidden" name="kb_url_all_keys[]" value="<?php echo esc_attr( $source_key ); ?>">
                      <?php if ( $resolved_url ) : ?>
                        <a href="<?php echo esc_url( $resolved_url ); ?>" target="_blank" rel="noopener noreferrer" style="word-break:break-all;"><?php echo esc_html( $resolved_url ); ?></a>
                      <?php else : ?>
                        <code><?php echo esc_html( $source_key ); ?></code>
                      <?php endif; ?>
                    </td>
                    <td style="white-space:nowrap; font-size:12px; color:#646970;"><?php echo esc_html( $updated_at ?: '-' ); ?></td>
                    <td class="ninjaibot-kb-url-check">
                      <input type="checkbox" name="kb_url_active_keys[]" value="<?php echo esc_attr( $source_key ); ?>" <?php checked( $is_active ); ?>>
                    </td>
                    <td class="ninjaibot-kb-url-check">
                      <?php if ( $resolved_url && function_exists( 'ninjaibot_index_single_url_to_kb' ) ) : ?>
                        <?php /* The button targets a per-row form rendered AFTER the
                               outer form: forms cannot be nested, the browser would
                               drop the inner tags and every Re-index click would
                               submit the last row's URL. */ ?>
                        <button type="submit" form="ninjaibot-kb-reindex-row-<?php echo (int) $doc_index; ?>" class="button button-small" style="font-size:11px;"><?php esc_html_e( 'Re-index', 'botshido' ); ?></button>
                      <?php endif; ?>
                    </td>
                    <td class="ninjaibot-kb-url-check">
                      <input type="checkbox" name="kb_url_delete_keys[]" value="<?php echo esc_attr( $source_key ); ?>">
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
            <div style="display:flex; gap:8px; flex-wrap:wrap; margin-top:10px;">
              <button type="submit" name="reindex_scope" value="save_url_states" class="button"><?php esc_html_e( 'Save Active / Inactive', 'botshido' ); ?></button>
              <button type="submit" name="reindex_scope" value="delete_urls" class="button button-secondary" id="ninjaibot-kb-delete-urls-btn"><?php esc_html_e( 'Delete Checked URLs', 'botshido' ); ?></button>
            </div>
          </form>
          <?php /* Per-row Re-index forms (targets of the form="" buttons above). */ ?>
          <?php foreach ( $url_docs as $doc_index => $doc ) :
            $source_key   = isset( $doc['source_key'] ) ? (string) $doc['source_key'] : '';
            $resolved_url = isset( $url_map[ $source_key ] ) ? (string) $url_map[ $source_key ] : '';
            if ( ! $resolved_url || ! function_exists( 'ninjaibot_index_single_url_to_kb' ) ) {
              continue;
            }
          ?>
            <form id="ninjaibot-kb-reindex-row-<?php echo (int) $doc_index; ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:none;">
              <?php wp_nonce_field( 'ninjaibot_reindex_kb', 'ninjaibot_nonce' ); ?>
              <input type="hidden" name="action" value="ninjaibot_reindex_kb">
              <input type="hidden" name="chatbot_id" value="<?php echo esc_attr( (string) $chatbot_id ); ?>">
              <input type="hidden" name="reindex_scope" value="single_url">
              <input type="hidden" name="kb_source_url" value="<?php echo esc_attr( $resolved_url ); ?>">
            </form>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </details>
</div>

<?php /* ════════════════════════════════════════════════════════════════════
   SECTION 3 — REINDEX QUEUE (collapsed by default)
   ═══════════════════════════════════════════════════════════════════════ */ ?>
<div class="ninjaibot-kb-section">
  <details class="ninjaibot-kb-accordion" id="ninjaibot-kb-acc-queue">
    <summary>
      <?php esc_html_e( 'Reindex Queue', 'botshido' ); ?>
      <span class="ninjaibot-kb-queue-badge is-<?php echo esc_attr( $queue_status ); ?>"><?php echo esc_html( $queue_status_badge_label ); ?></span>
      <?php if ( $queue_status_short ) : ?>
        <span class="ninjaibot-kb-accordion-meta"><?php echo esc_html( $queue_status_short ); ?></span>
      <?php endif; ?>
    </summary>
    <div class="ninjaibot-kb-accordion-body">
      <div style="display:flex; justify-content:space-between; gap:10px; align-items:center; flex-wrap:wrap;">
        <div>
          <p style="margin:0 0 4px 0; color:#646970; font-size:13px;">
            <?php
            if ( 'running' === $queue_status ) {
              printf( /* translators: %s: name of the knowledge base job being processed. */ esc_html__( 'Processing: %s', 'botshido' ), esc_html( $queue_current_scope_label ? $queue_current_scope_label : __( 'a job', 'botshido' ) ) );
            } elseif ( 'queued' === $queue_status ) {
              printf( /* translators: %d: number of queued jobs. */ esc_html__( '%d job(s) waiting.', 'botshido' ), esc_html( (string) $queue_pending_count ) );
              if ( $queue_next_scope_label ) {
                echo ' ' . esc_html( sprintf( /* translators: %s: name of the next knowledge base job. */ __( 'Next: %s', 'botshido' ), $queue_next_scope_label ) );
              }
            } elseif ( 'failed' === $queue_status ) {
              esc_html_e( 'Processing halted. Resolve the failed job above to continue.', 'botshido' );
            } else {
              esc_html_e( 'No pending jobs.', 'botshido' );
              if ( $queue_last_scope_label ) {
                echo ' ' . esc_html( sprintf( /* translators: %s: name of the last knowledge base job. */ __( 'Last: %s', 'botshido' ), $queue_last_scope_label ) );
                if ( $queue_last_finished_at ) {
                  echo ' <span style="color:#646970;">(' . esc_html( $queue_last_finished_at ) . ')</span>';
                }
              }
            }
            ?>
          </p>
          <?php if ( $queue_last_message && 'idle' === $queue_status ) : ?>
            <p style="margin:0; font-size:12px; color:#646970;"><?php echo esc_html( $queue_last_message ); ?></p>
          <?php endif; ?>
        </div>
        <a class="button button-secondary" href="<?php echo esc_url( $queue_refresh_url ); ?>"><?php esc_html_e( 'Refresh', 'botshido' ); ?></a>
      </div>

      <table class="widefat striped" style="margin-top:12px; font-size:12px;">
        <tbody>
          <tr><th style="width:200px;"><?php esc_html_e( 'Pending Jobs', 'botshido' ); ?></th><td><?php echo esc_html( (string) $queue_pending_count ); ?></td></tr>
          <tr><th><?php esc_html_e( 'Current Scope', 'botshido' ); ?></th><td><?php echo esc_html( $queue_current_scope_label ?: '-' ); ?></td></tr>
          <?php if ( $queue_current_chunk_size > 0 ) : ?>
            <tr><th><?php esc_html_e( 'Chunk Size', 'botshido' ); ?></th><td><?php echo esc_html( (string) $queue_current_chunk_size ); ?></td></tr>
          <?php endif; ?>
          <tr><th><?php esc_html_e( 'Next Scope', 'botshido' ); ?></th><td><?php echo esc_html( $queue_next_scope_label ?: '-' ); ?></td></tr>
          <tr><th><?php esc_html_e( 'Batch Progress', 'botshido' ); ?></th><td><?php echo esc_html( $queue_progress_text ); ?></td></tr>
          <?php if ( $queue_remaining_chunks > 0 ) : ?>
            <tr><th><?php esc_html_e( 'Remaining Chunks', 'botshido' ); ?></th><td><?php echo esc_html( (string) $queue_remaining_chunks ); ?></td></tr>
          <?php endif; ?>
          <tr><th><?php esc_html_e( 'Last Completed', 'botshido' ); ?></th>
            <td><?php echo esc_html( $queue_last_scope_label ? $queue_last_scope_label . ( $queue_last_finished_at ? ' (' . $queue_last_finished_at . ')' : '' ) : '-' ); ?></td></tr>
          <?php if ( $queue_last_message ) : ?>
            <tr><th><?php esc_html_e( 'Last Result', 'botshido' ); ?></th><td><?php echo esc_html( $queue_last_message ); ?></td></tr>
          <?php endif; ?>
          <tr><th><?php esc_html_e( 'Queue Updated', 'botshido' ); ?></th><td><?php echo esc_html( $queue_updated_at ?: '-' ); ?></td></tr>
        </tbody>
      </table>
    </div>
  </details>
</div>

<?php /* ════════════════════════════════════════════════════════════════════
   SECTION 4 — INDEXED CONTENT (read-only, collapsed by default)
   ═══════════════════════════════════════════════════════════════════════ */ ?>
<div class="ninjaibot-kb-section" style="margin-bottom:24px;">
  <details class="ninjaibot-kb-accordion" id="ninjaibot-kb-acc-indexed">
    <summary>
      <?php esc_html_e( 'Indexed Content', 'botshido' ); ?>
      <span class="ninjaibot-kb-accordion-meta"><?php printf( /* translators: %d: number of documents. */ esc_html__( '%d document(s)', 'botshido' ), count( $indexed_docs ) ); ?></span>
    </summary>
    <div class="ninjaibot-kb-accordion-body">
      <?php if ( empty( $indexed_docs ) ) : ?>
        <p style="margin:0; color:#646970;"><?php esc_html_e( 'No content has been indexed yet. Use the Content Sources above to add Training Data, FAQ, WordPress content or external URLs, then run a re-index.', 'botshido' ); ?></p>
      <?php else : ?>
        <p style="margin:0 0 10px 0; color:#646970; font-size:12px;"><?php esc_html_e( 'Read-only view of everything currently in the knowledge base. Click "Preview" to inspect the first chunks of each document.', 'botshido' ); ?></p>
        <table class="widefat striped" style="border:1px solid #dcdcde;">
          <thead>
            <tr>
              <th style="width:110px;"><?php esc_html_e( 'Source', 'botshido' ); ?></th>
              <th><?php esc_html_e( 'Title', 'botshido' ); ?></th>
              <th style="width:70px; text-align:center;"><?php esc_html_e( 'Chunks', 'botshido' ); ?></th>
              <th style="width:140px;"><?php esc_html_e( 'Last indexed', 'botshido' ); ?></th>
              <th style="width:90px;"></th>
            </tr>
          </thead>
          <tbody>
            <?php
            $ninjaibot_source_type_labels = array(
              'option' => __( 'Training Data', 'botshido' ),
              'faq'    => __( 'FAQ', 'botshido' ),
              'post'   => __( 'WP Content', 'botshido' ),
              'url'    => __( 'URL', 'botshido' ),
            );
            foreach ( $indexed_docs as $indexed_doc ) :
              $doc_type        = isset( $indexed_doc['source_type'] ) ? (string) $indexed_doc['source_type'] : '';
              $doc_type_label  = isset( $ninjaibot_source_type_labels[ $doc_type ] ) ? $ninjaibot_source_type_labels[ $doc_type ] : $doc_type;
              $doc_title       = isset( $indexed_doc['title'] ) && '' !== trim( (string) $indexed_doc['title'] ) ? (string) $indexed_doc['title'] : (string) $indexed_doc['source_key'];
              $doc_chunk_count = isset( $indexed_doc['chunk_count'] ) ? (int) $indexed_doc['chunk_count'] : 0;
              $doc_updated_at  = isset( $indexed_doc['updated_at'] ) ? (string) $indexed_doc['updated_at'] : '';
              $doc_previews    = isset( $indexed_doc['chunk_previews'] ) && is_array( $indexed_doc['chunk_previews'] ) ? $indexed_doc['chunk_previews'] : array();
              $doc_row_id      = 'ninjaibot-kb-doc-preview-' . (int) $indexed_doc['id'];
            ?>
              <tr>
                <td><span style="display:inline-block; padding:2px 8px; border-radius:10px; background:#f0f0f1; font-size:11px; font-weight:600;"><?php echo esc_html( $doc_type_label ); ?></span></td>
                <td><?php echo esc_html( $doc_title ); ?></td>
                <td style="text-align:center;"><?php echo esc_html( (string) $doc_chunk_count ); ?></td>
                <td><?php echo esc_html( $doc_updated_at ); ?></td>
                <td>
                  <?php if ( ! empty( $doc_previews ) ) : ?>
                    <button type="button" class="button button-small ninjaibot-kb-preview-toggle" data-target="<?php echo esc_attr( $doc_row_id ); ?>" aria-expanded="false"><?php esc_html_e( 'Preview', 'botshido' ); ?></button>
                  <?php endif; ?>
                </td>
              </tr>
              <?php if ( ! empty( $doc_previews ) ) : ?>
                <tr id="<?php echo esc_attr( $doc_row_id ); ?>" style="display:none;">
                  <td colspan="5" style="background:#f6f7f7;">
                    <?php foreach ( $doc_previews as $preview_index => $doc_preview ) :
                      $preview_text   = isset( $doc_preview['text'] ) ? (string) $doc_preview['text'] : '';
                      $preview_length = isset( $doc_preview['length'] ) ? (int) $doc_preview['length'] : 0;
                      $is_truncated   = $preview_length > strlen( $preview_text );
                    ?>
                      <div style="margin:6px 0; padding:8px 10px; border:1px solid #dcdcde; border-radius:4px; background:#fff;">
                        <div style="font-size:11px; color:#646970; margin-bottom:4px;">
                          <?php printf( /* translators: 1: chunk number, 2: chunk length in characters. */ esc_html__( 'Chunk %1$d — %2$s chars', 'botshido' ), (int) $preview_index + 1, esc_html( number_format( $preview_length ) ) ); ?>
                        </div>
                        <div style="font-size:12px; white-space:pre-wrap; word-break:break-word;"><?php echo esc_html( $preview_text ); ?><?php if ( $is_truncated ) : ?><span style="color:#646970;">&hellip;</span><?php endif; ?></div>
                      </div>
                    <?php endforeach; ?>
                    <?php if ( $doc_chunk_count > count( $doc_previews ) ) : ?>
                      <p style="margin:6px 0 2px 0; font-size:11px; color:#646970;"><?php printf( /* translators: 1: number of chunks shown, 2: total number of chunks. */ esc_html__( 'Showing the first %1$d of %2$d chunks.', 'botshido' ), count( $doc_previews ), (int) $doc_chunk_count ); ?></p>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endif; ?>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  </details>
</div>

<?php /* ── Page JS ──────────────────────────────────────────────────────── */ ?>
<?php botshido_inline_open(); ?>
(function () {
  /* Accordion behavior: source sections are exclusive (one open at a time);
     open/closed state survives the queue auto-refresh via sessionStorage. */
  var sourceIds  = [ 'ninjaibot-kb-acc-training', 'ninjaibot-kb-acc-faq', 'ninjaibot-kb-acc-wp', 'ninjaibot-kb-acc-urls' ];
  var accordions = document.querySelectorAll( 'details.ninjaibot-kb-accordion' );
  var storeKey   = 'ninjaibotKbOpenSections';
  var restoring  = true;

  try {
    var saved = window.sessionStorage.getItem( storeKey );
    if ( saved ) {
      saved = JSON.parse( saved );
      accordions.forEach( function ( d ) {
        if ( d.id ) { d.open = saved.indexOf( d.id ) !== -1; }
      } );
    }
  } catch ( err ) {}
  restoring = false;

  function persistOpenState() {
    try {
      var open = [];
      document.querySelectorAll( 'details.ninjaibot-kb-accordion[open]' ).forEach( function ( d ) {
        if ( d.id ) { open.push( d.id ); }
      } );
      window.sessionStorage.setItem( storeKey, JSON.stringify( open ) );
    } catch ( err ) {}
  }

  accordions.forEach( function ( d ) {
    d.addEventListener( 'toggle', function () {
      if ( restoring ) { return; }
      if ( d.open && sourceIds.indexOf( d.id ) !== -1 ) {
        sourceIds.forEach( function ( id ) {
          if ( id !== d.id ) {
            var other = document.getElementById( id );
            if ( other ) { other.open = false; }
          }
        } );
      }
      persistOpenState();
    } );
  } );

  /* Post list filter */
  var filterInput = document.getElementById( 'ninjaibot-kb-post-filter' );
  var postList    = document.getElementById( 'ninjaibot-kb-post-list' );
  if ( filterInput && postList ) {
    filterInput.addEventListener( 'input', function () {
      var term = filterInput.value.toLowerCase().trim();
      postList.querySelectorAll( 'label' ).forEach( function ( el ) {
        el.style.display = ( ! term || el.textContent.toLowerCase().includes( term ) ) ? '' : 'none';
      } );
    } );
  }

  /* Delete URL confirmation */
  var deleteBtn = document.getElementById( 'ninjaibot-kb-delete-urls-btn' );
  if ( deleteBtn ) {
    deleteBtn.addEventListener( 'click', function ( e ) {
      var checked = document.querySelectorAll( 'input[name="kb_url_delete_keys[]"]:checked' );
      if ( checked.length === 0 ) {
        e.preventDefault();
        alert( <?php echo wp_json_encode( __( 'Check at least one URL to delete.', 'botshido' ) ); ?> );
        return;
      }
      if ( ! window.confirm( <?php echo wp_json_encode( __( 'Delete the selected URL documents? This cannot be undone.', 'botshido' ) ); ?> ) ) {
        e.preventDefault();
      }
    } );
  }

  /* FAQ table — add/remove rows */
  var faqTable  = document.getElementById( 'ninjaibot-faq-table' );
  var faqAddBtn = document.getElementById( 'ninjaibot-faq-add' );
  if ( faqTable && faqAddBtn ) {
    var faqRowTpl = '<tr class="ninjaibot-faq-row">'
      + '<td><textarea name="faq_question[]" rows="2" class="large-text" style="font-size:13px;" placeholder="<?php echo esc_js( __( 'e.g. What are your opening hours?', 'botshido' ) ); ?>"></textarea></td>'
      + '<td><textarea name="faq_answer[]" rows="2" class="large-text" style="font-size:13px;" placeholder="<?php echo esc_js( __( 'e.g. We are open Monday to Friday, 9am – 6pm.', 'botshido' ) ); ?>"></textarea></td>'
      + '<td><button type="button" class="button ninjaibot-faq-remove"><?php echo esc_js( __( 'Remove', 'botshido' ) ); ?></button></td>'
      + '</tr>';

    faqAddBtn.addEventListener( 'click', function () {
      faqTable.querySelector( 'tbody' ).insertAdjacentHTML( 'beforeend', faqRowTpl );
    } );

    faqTable.addEventListener( 'click', function ( e ) {
      if ( ! e.target.classList.contains( 'ninjaibot-faq-remove' ) ) { return; }
      var rows = faqTable.querySelectorAll( 'tbody tr' );
      if ( rows.length > 1 ) {
        e.target.closest( 'tr' ).remove();
      } else {
        e.target.closest( 'tr' ).querySelectorAll( 'textarea' ).forEach( function ( ta ) { ta.value = ''; } );
      }
    } );
  }

  /* Indexed Content — toggle chunk preview rows */
  document.querySelectorAll( '.ninjaibot-kb-preview-toggle' ).forEach( function ( btn ) {
    btn.addEventListener( 'click', function () {
      var row = document.getElementById( btn.getAttribute( 'data-target' ) );
      if ( ! row ) { return; }
      var isOpen = row.style.display !== 'none';
      row.style.display = isOpen ? 'none' : '';
      btn.setAttribute( 'aria-expanded', isOpen ? 'false' : 'true' );
      btn.textContent = isOpen ? <?php echo wp_json_encode( __( 'Preview', 'botshido' ) ); ?> : <?php echo wp_json_encode( __( 'Hide', 'botshido' ) ); ?>;
    } );
  } );

  /* Confirm before replacing all training data */
  var importForm   = document.getElementById( 'ninjaibot-kb-file-import-form' );
  var replaceRadio = document.getElementById( 'ninjaibot-kb-mode-replace' );
  if ( importForm && replaceRadio ) {
    importForm.addEventListener( 'submit', function ( e ) {
      if ( replaceRadio.checked ) {
        if ( ! window.confirm( <?php echo wp_json_encode( __( 'Replace mode will permanently overwrite all existing training data. Continue?', 'botshido' ) ); ?> ) ) {
          e.preventDefault();
        }
      }
    } );
  }
}());
<?php botshido_inline_js_close( 'botshido-kb-js-2' ); ?>
