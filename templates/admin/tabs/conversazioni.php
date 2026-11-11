<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

$view_data                = isset( $conversation_view_data ) && is_array( $conversation_view_data ) ? $conversation_view_data : array();
$notice                   = isset( $view_data['notice'] ) && is_array( $view_data['notice'] ) ? $view_data['notice'] : null;
$table_has_chatbot_id     = ! empty( $view_data['table_has_chatbot_id'] );
$conversation_form_action = isset( $view_data['conversation_form_action'] ) ? (string) $view_data['conversation_form_action'] : admin_url( 'admin.php' );
$chatbot_filter           = isset( $view_data['chatbot_filter'] ) ? (int) $view_data['chatbot_filter'] : 0;
$search                   = isset( $view_data['search'] ) ? (string) $view_data['search'] : '';
$conversation_page_url    = isset( $view_data['conversation_page_url'] ) ? (string) $view_data['conversation_page_url'] : add_query_arg( array( 'page' => 'botshido-conversation' ), $conversation_form_action );
$chatbots                 = isset( $view_data['chatbots'] ) && is_array( $view_data['chatbots'] ) ? $view_data['chatbots'] : array();
$list_base_args           = isset( $view_data['list_base_args'] ) && is_array( $view_data['list_base_args'] ) ? $view_data['list_base_args'] : array( 'page' => 'botshido-conversation' );
// Row links (view/delete) and closing the detail view keep the active text
// search; "Delete All" deliberately keeps using $list_base_args only.
$list_return_args         = '' !== $search ? array_merge( $list_base_args, array( 'conversation_search' => rawurlencode( $search ) ) ) : $list_base_args;
$conversations            = isset( $view_data['conversations'] ) && is_array( $view_data['conversations'] ) ? $view_data['conversations'] : array();
$current_page             = isset( $view_data['current_page'] ) ? (int) $view_data['current_page'] : 1;
$total_pages              = isset( $view_data['total_pages'] ) ? (int) $view_data['total_pages'] : 1;
$conversation_details     = isset( $view_data['conversation_details'] ) && is_array( $view_data['conversation_details'] ) ? $view_data['conversation_details'] : null;
$pending_handoffs         = isset( $view_data['pending_handoffs'] ) && is_array( $view_data['pending_handoffs'] ) ? $view_data['pending_handoffs'] : array();
?>
<h2><?php esc_html_e( 'Conversations', 'botshido' ); ?></h2>

<?php if ( $notice ) : ?>
  <div class="notice notice-<?php echo esc_attr( in_array( $notice['type'], array( 'success', 'info' ), true ) ? $notice['type'] : 'error' ); ?> is-dismissible">
    <p><?php echo esc_html( $notice['message'] ); ?></p>
  </div>
<?php endif; ?>

<?php if ( ! empty( $pending_handoffs ) ) : ?>
  <div class="ninjaibot-handoff-alert" style="background:#fff8e1;border-left:4px solid #f59e0b;padding:12px 16px;margin-bottom:20px;border-radius:2px;">
    <strong style="display:block;margin-bottom:8px;">
      <?php
      echo esc_html(
        sprintf(
          /* translators: %d: number of pending handoff requests */
          _n( '%d pending handoff request', '%d pending handoff requests', count( $pending_handoffs ), 'botshido' ),
          count( $pending_handoffs )
        )
      );
      ?>
    </strong>
    <table class="wp-list-table widefat fixed" style="background:#fff;">
      <thead>
        <tr>
          <?php if ( $table_has_chatbot_id ) : ?><th style="width:80px;"><?php esc_html_e( 'Chatbot', 'botshido' ); ?></th><?php endif; ?>
          <th><?php esc_html_e( 'Session', 'botshido' ); ?></th>
          <th><?php esc_html_e( 'Requested At', 'botshido' ); ?></th>
          <th style="width:80px;"><?php esc_html_e( 'Status', 'botshido' ); ?></th>
          <th style="width:80px;"><?php esc_html_e( 'Action', 'botshido' ); ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ( $pending_handoffs as $hrow ) : ?>
          <?php
          $hrow_session = isset( $hrow['session_id'] ) ? $hrow['session_id'] : '';
          $hrow_chatbot = isset( $hrow['chatbot_id'] ) ? (int) $hrow['chatbot_id'] : 0;
          $hrow_status  = isset( $hrow['handoff_status'] ) ? (string) $hrow['handoff_status'] : 'pending';
          $hrow_time    = isset( $hrow['handoff_requested_at'] ) ? (string) $hrow['handoff_requested_at'] : '';
          $view_args    = array_merge( $list_base_args, array( 'view_conversation' => $hrow_session ) );
          if ( $table_has_chatbot_id && $hrow_chatbot > 0 ) {
            $view_args['chatbot_id'] = $hrow_chatbot;
          }
          ?>
          <tr>
            <?php if ( $table_has_chatbot_id ) : ?>
              <td><?php echo esc_html( $hrow_chatbot > 0 ? '#' . $hrow_chatbot : '-' ); ?></td>
            <?php endif; ?>
            <td><code><?php echo esc_html( substr( $hrow_session, 0, 16 ) . '…' ); ?></code></td>
            <td><?php echo esc_html( $hrow_time ); ?></td>
            <td>
              <?php if ( 'active' === $hrow_status ) : ?>
                <span style="background:#dcfce7;color:#166534;padding:2px 8px;border-radius:10px;font-size:12px;"><?php esc_html_e( 'Active', 'botshido' ); ?></span>
              <?php else : ?>
                <span style="background:#fef9c3;color:#854d0e;padding:2px 8px;border-radius:10px;font-size:12px;"><?php esc_html_e( 'Pending', 'botshido' ); ?></span>
              <?php endif; ?>
            </td>
            <td>
              <a href="<?php echo esc_url( add_query_arg( $view_args, $conversation_form_action ) ); ?>" class="button button-primary button-small"><?php esc_html_e( 'Reply', 'botshido' ); ?></a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<form method="get" action="<?php echo esc_url( $conversation_form_action ); ?>" style="margin: 16px 0; display:flex; gap:10px; align-items:flex-end; flex-wrap:wrap;">
  <input type="hidden" name="page" value="ninjaibot-conversation" />

  <?php if ( $table_has_chatbot_id && ! empty( $chatbots ) ) : ?>
    <label>
      <span style="display:block; margin-bottom:4px;"><?php esc_html_e( 'Chatbot', 'botshido' ); ?></span>
      <select name="chatbot_id">
        <option value="0"><?php esc_html_e( 'All chatbots', 'botshido' ); ?></option>
        <?php foreach ( $chatbots as $chatbot_row ) : ?>
          <option value="<?php echo esc_attr( (string) $chatbot_row['id'] ); ?>" <?php selected( $chatbot_filter, (int) $chatbot_row['id'] ); ?>>
            <?php echo esc_html( sprintf( '#%d - %s', (int) $chatbot_row['id'], (string) $chatbot_row['name'] ) ); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>
  <?php endif; ?>

  <label>
    <span style="display:block; margin-bottom:4px;"><?php esc_html_e( 'Search text or email', 'botshido' ); ?></span>
    <input type="search" name="conversation_search" value="<?php echo esc_attr( $search ); ?>" />
  </label>

  <button type="submit" class="button button-primary"><?php esc_html_e( 'Apply filter', 'botshido' ); ?></button>
  <a class="button" href="<?php echo esc_url( $conversation_page_url ); ?>"><?php esc_html_e( 'Reset', 'botshido' ); ?></a>
</form>

<table class="wp-list-table widefat fixed striped">
  <thead>
    <tr>
      <?php if ( $table_has_chatbot_id ) : ?><th><?php esc_html_e( 'Chatbot', 'botshido' ); ?></th><?php endif; ?>
      <th><?php esc_html_e( 'Session ID', 'botshido' ); ?></th>
      <th><?php esc_html_e( 'First Question', 'botshido' ); ?></th>
      <th><?php esc_html_e( 'Last Interaction Date', 'botshido' ); ?></th>
      <th><?php esc_html_e( 'Actions', 'botshido' ); ?></th>
    </tr>
  </thead>
  <tbody>
    <?php foreach ( $conversations as $conversation ) : ?>
      <?php
      $conversation_data = function_exists( 'ninjaibot_decode_conversation_string' )
        ? ninjaibot_decode_conversation_string( $conversation->conversation )
        : array();

      $first_question = '';
      foreach ( $conversation_data as $message ) {
        if ( ! is_array( $message ) ) {
          continue;
        }
        if ( isset( $message['role'] ) && 'user' === $message['role'] ) {
          $first_question = isset( $message['content'] ) ? (string) $message['content'] : '';
          break;
        }
      }

      $row_args = array_merge(
        $list_return_args,
        array(
          'view_conversation' => $conversation->session_id,
        )
      );
      $delete_args = array_merge(
        $list_return_args,
        array(
          'delete_conversation' => $conversation->session_id,
        )
      );

      if ( $table_has_chatbot_id && isset( $conversation->chatbot_id ) ) {
        $row_args['chatbot_id']    = (int) $conversation->chatbot_id;
        $delete_args['chatbot_id'] = (int) $conversation->chatbot_id;
      }

      $row_handoff = isset( $conversation->handoff_status ) ? (string) $conversation->handoff_status : '';
      ?>
      <tr>
        <?php if ( $table_has_chatbot_id ) : ?>
          <td><?php echo esc_html( isset( $conversation->chatbot_id ) ? '#' . (int) $conversation->chatbot_id : '-' ); ?></td>
        <?php endif; ?>
        <td>
          <?php echo esc_html( $conversation->session_id ); ?>
          <?php if ( 'pending' === $row_handoff ) : ?>
            <span style="background:#fef9c3;color:#854d0e;padding:1px 6px;border-radius:8px;font-size:11px;margin-left:4px;"><?php esc_html_e( 'Handoff', 'botshido' ); ?></span>
          <?php elseif ( 'active' === $row_handoff ) : ?>
            <span style="background:#dcfce7;color:#166534;padding:1px 6px;border-radius:8px;font-size:11px;margin-left:4px;"><?php esc_html_e( 'Live', 'botshido' ); ?></span>
          <?php endif; ?>
        </td>
        <td>
          <?php
          if ( $first_question ) {
            echo esc_html( wp_trim_words( wp_strip_all_tags( $first_question ), 10, '...' ) );
          } else {
            esc_html_e( 'No question found', 'botshido' );
          }
          ?>
        </td>
        <td><?php echo esc_html( $conversation->last_interaction ); ?></td>
        <td>
          <a href="<?php echo esc_url( add_query_arg( $row_args, $conversation_form_action ) ); ?>" class="button"><?php esc_html_e( 'View', 'botshido' ); ?></a>
          <a href="<?php echo esc_url( wp_nonce_url( add_query_arg( $delete_args, $conversation_form_action ), 'delete_conversation_' . $conversation->session_id ) ); ?>" class="button" data-botshido-confirm="<?php echo esc_attr__( 'Delete this conversation? This cannot be undone.', 'botshido' ); ?>"><?php esc_html_e( 'Delete', 'botshido' ); ?></a>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if ( empty( $conversations ) ) : ?>
      <tr>
        <td colspan="<?php echo esc_attr( $table_has_chatbot_id ? '5' : '4' ); ?>"><?php esc_html_e( 'No conversations found.', 'botshido' ); ?></td>
      </tr>
    <?php endif; ?>
  </tbody>
</table>

<?php
if ( $total_pages > 1 ) {
  $pagination = paginate_links(
    array(
      'base'      => add_query_arg( array_merge( $list_base_args, '' !== $search ? array( 'conversation_search' => rawurlencode( $search ) ) : array(), array( 'paged' => '%#%' ) ) ),
      'format'    => '',
      'current'   => $current_page,
      'total'     => $total_pages,
      'prev_text' => __( 'Previous', 'botshido' ),
      'next_text' => __( 'Next', 'botshido' ),
      'type'      => 'array',
    )
  );

  if ( ! empty( $pagination ) ) {
    echo '<div class="tablenav"><div class="tablenav-pages" style="margin: 12px 0;">';
    foreach ( $pagination as $page_link ) {
      echo wp_kses_post( $page_link ) . ' ';
    }
    echo '</div></div>';
  }
}
?>

<?php if ( ! empty( $conversations ) && '' === $search ) : // "Delete All" ignores the text search, so hide it while searching. ?>
  <div class="ninjaibot-danger-zone">
    <a href="<?php echo esc_url( wp_nonce_url( add_query_arg( array_merge( $list_base_args, array( 'delete_all_conversations' => 1 ) ), $conversation_form_action ), 'delete_all_conversations' ) ); ?>" class="button ninjaibot-button-danger" id="delete-all-conversations-button">
      <?php esc_html_e( 'Delete All Conversations', 'botshido' ); ?>
    </a>
    <p class="description"><?php esc_html_e( 'Permanently deletes every conversation matching the current filter. This action cannot be undone.', 'botshido' ); ?></p>
  </div>
<?php endif; ?>

<?php if ( $conversation_details ) : ?>
  <?php if ( ! empty( $conversation_details['error'] ) ) : ?>
    <div class="notice notice-error is-dismissible"><p><?php echo esc_html( $conversation_details['error'] ); ?></p></div>
  <?php else : ?>
    <?php
    $detail_handoff_status = isset( $conversation_details['handoff_status'] ) ? $conversation_details['handoff_status'] : '';
    $detail_session_id     = $conversation_details['session_id'];
    $detail_chatbot_id     = isset( $conversation_details['chatbot_id'] ) ? (int) $conversation_details['chatbot_id'] : 0;
    $handoff_is_open       = in_array( $detail_handoff_status, array( 'pending', 'active' ), true );
    $close_url             = esc_url( add_query_arg( $list_return_args, $conversation_form_action ) );
    ?>

    <!-- Modal overlay -->
    <div id="ninjaibot-conv-modal-overlay">
      <div id="ninjaibot-conv-modal">

        <!-- Modal header -->
        <div id="ninjaibot-conv-modal-header">
          <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;min-width:0;">
            <strong style="font-size:15px;white-space:nowrap;"><?php esc_html_e( 'Conversation Details', 'botshido' ); ?></strong>
            <?php if ( $handoff_is_open ) : ?>
              <?php if ( 'active' === $detail_handoff_status ) : ?>
                <span id="ninjaibot-handoff-status-badge" style="background:#dcfce7;color:#166534;padding:2px 10px;border-radius:10px;font-size:12px;font-weight:600;white-space:nowrap;"><?php esc_html_e( 'Handoff Active', 'botshido' ); ?></span>
              <?php else : ?>
                <span id="ninjaibot-handoff-status-badge" style="background:#fef9c3;color:#854d0e;padding:2px 10px;border-radius:10px;font-size:12px;font-weight:600;white-space:nowrap;"><?php esc_html_e( 'Handoff Pending', 'botshido' ); ?></span>
              <?php endif; ?>
              <?php if ( ! empty( $conversation_details['handoff_requested_at'] ) ) : ?>
                <span style="color:#999;font-size:12px;white-space:nowrap;">
                  <?php echo esc_html( sprintf( /* translators: %s: date/time */ __( 'Requested: %s', 'botshido' ), $conversation_details['handoff_requested_at'] ) ); ?>
                </span>
              <?php endif; ?>
              <span id="ninjaibot-last-refresh" style="color:#bbb;font-size:11px;white-space:nowrap;"></span>
              <span style="color:#bbb;font-size:11px;white-space:nowrap;"><?php esc_html_e( '(auto-refresh every 5s)', 'botshido' ); ?></span>
            <?php endif; ?>
          </div>
          <a href="<?php echo esc_url( $close_url ); ?>" id="ninjaibot-conv-modal-close" title="<?php esc_attr_e( 'Close', 'botshido' ); ?>">&#x2715;</a>
        </div>

        <!-- Meta row -->
        <div style="padding:8px 16px;background:#f9f9f9;border-bottom:1px solid #e5e5e5;font-size:12px;color:#555;display:flex;gap:16px;flex-wrap:wrap;">
          <?php if ( $table_has_chatbot_id && ! empty( $conversation_details['chatbot_id'] ) ) : ?>
            <span><strong><?php esc_html_e( 'Chatbot:', 'botshido' ); ?></strong> <?php echo esc_html( '#' . (int) $conversation_details['chatbot_id'] ); ?></span>
          <?php endif; ?>
          <span><strong><?php esc_html_e( 'Session:', 'botshido' ); ?></strong> <code style="font-size:11px;"><?php echo esc_html( $conversation_details['session_id'] ); ?></code></span>
          <span><strong><?php esc_html_e( 'Last activity:', 'botshido' ); ?></strong> <?php echo esc_html( $conversation_details['last_interaction'] ); ?></span>
        </div>

        <!-- Chat messages -->
        <div class="chat-conversation" id="ninjaibot-conversation-detail">
          <?php foreach ( $conversation_details['messages'] as $message ) : ?>
            <div class="chat-message <?php echo esc_attr( $message['role'] ); ?>-message">
              <div class="message-header">
                <strong><?php echo esc_html( $message['label'] ); ?></strong>
              </div>
              <div class="message-content"><?php echo nl2br( esc_html( $message['content'] ) ); ?></div>
            </div>
          <?php endforeach; ?>
        </div>

        <!-- Reply box / status footer -->
        <?php if ( $handoff_is_open ) : ?>
          <div id="ninjaibot-operator-reply-box">
            <textarea id="ninjaibot-operator-reply-text" rows="3" placeholder="<?php esc_attr_e( 'Type your reply… (Ctrl+Enter to send)', 'botshido' ); ?>"></textarea>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
              <button type="button" id="ninjaibot-send-reply-btn" class="button button-primary"><?php esc_html_e( 'Send Reply', 'botshido' ); ?></button>
              <button type="button" id="ninjaibot-close-handoff-btn" class="button" style="background:#b91c1c;color:#fff;border-color:#991b1b;"><?php esc_html_e( 'Close Handoff', 'botshido' ); ?></button>
              <p id="ninjaibot-reply-feedback" style="margin:0;font-size:13px;display:none;"></p>
            </div>
          </div>
        <?php elseif ( 'resolved' === $detail_handoff_status ) : ?>
          <div style="padding:10px 16px;background:#f0fdf4;border-top:1px solid #bbf7d0;">
            <span style="color:#166534;font-size:13px;"><?php esc_html_e( 'This handoff has been resolved.', 'botshido' ); ?></span>
          </div>
        <?php endif; ?>

      </div><!-- /#ninjaibot-conv-modal -->
    </div><!-- /#ninjaibot-conv-modal-overlay -->

  <?php endif; ?>
<?php endif; ?>



<?php botshido_inline_open(); ?>
(function ($) {
  'use strict';

  $(document).ready(function () {

    // Drop one-shot delete actions from the address bar: a later reload must
    // not repeat them (the nonce stays valid for hours and "delete all" would
    // also remove conversations that arrived in the meantime).
    if (window.history && window.history.replaceState && window.URL) {
      var cleanUrl = new URL(window.location.href);
      if (cleanUrl.searchParams.has('delete_conversation') || cleanUrl.searchParams.has('delete_all_conversations')) {
        ['delete_conversation', 'delete_all_conversations', '_wpnonce'].forEach(function (key) { cleanUrl.searchParams.delete(key); });
        window.history.replaceState(null, '', cleanUrl.toString());
      }
    }

    // Confirm delete all: irreversible bulk action, so require typing DELETE
    // instead of a one-click confirm.
    $('#delete-all-conversations-button').on('click', function (e) {
      e.preventDefault();
      var answer = window.prompt('<?php echo esc_js( __( 'This permanently deletes every conversation matching the current filter and cannot be undone. Type DELETE to confirm.', 'botshido' ) ); ?>');
      if (answer !== null && answer.trim().toUpperCase() === 'DELETE') {
        window.location.href = $(this).attr('href');
      }
    });

    // Close modal on overlay click or Escape key.
    $('#ninjaibot-conv-modal-overlay').on('click', function (e) {
      if (e.target === this) {
        window.location.href = <?php echo wp_json_encode( add_query_arg( $list_return_args, $conversation_form_action ) ); ?>;
      }
    });
    $(document).on('keydown', function (e) {
      if (e.key === 'Escape' && $('#ninjaibot-conv-modal-overlay').length) {
        window.location.href = <?php echo wp_json_encode( add_query_arg( $list_return_args, $conversation_form_action ) ); ?>;
      }
    });

    // Scroll chat to bottom on load.
    (function () {
      var $c = $('#ninjaibot-conversation-detail');
      if ($c.length) { $c.scrollTop($c[0].scrollHeight); }
    }());

    <?php if ( $conversation_details && empty( $conversation_details['error'] ) && in_array( isset( $conversation_details['handoff_status'] ) ? $conversation_details['handoff_status'] : '', array( 'pending', 'active' ), true ) ) : ?>

    var ninjaHandoff = {
      sessionId   : <?php echo wp_json_encode( $conversation_details['session_id'] ); ?>,
      chatbotId   : <?php echo (int) ( isset( $conversation_details['chatbot_id'] ) ? $conversation_details['chatbot_id'] : 0 ); ?>,
      nonce       : <?php echo wp_json_encode( wp_create_nonce( 'ninjaibot_admin_handoff' ) ); ?>,
      knownCount  : <?php echo count( isset( $conversation_details['messages'] ) ? $conversation_details['messages'] : array() ); ?>,
      pollTimer   : null,
      polling     : false,
      closed      : false
    };

    /* ── Helpers ── */
    function njEscHtml(str) {
      return $('<div>').text(String(str)).html();
    }

    function njScrollBottom() {
      var $c = $('#ninjaibot-conversation-detail');
      $c.scrollTop($c[0].scrollHeight);
    }

    function njShowFeedback(msg, isError) {
      var $fb = $('#ninjaibot-reply-feedback');
      $fb.text(msg).css('color', isError ? '#b91c1c' : '#166534').show();
      setTimeout(function () { $fb.fadeOut(); }, 4000);
    }

    function njAppendMessage(role, label, content) {
      var safeContent = njEscHtml(content).replace(/\n/g, '<br>');
      var html = '<div class="chat-message ' + njEscHtml(role) + '-message">'
        + '<div class="message-header"><strong>' + njEscHtml(label) + '</strong></div>'
        + '<div class="message-content">' + safeContent + '</div>'
        + '</div>';
      $('#ninjaibot-conversation-detail').append(html);
    }

    function njUpdateLastRefresh() {
      $('#ninjaibot-last-refresh').text('<?php echo esc_js( __( 'Last update:', 'botshido' ) ); ?> ' + (new Date()).toLocaleTimeString());
    }

    function njOnResolved() {
      ninjaHandoff.closed = true;
      njStopPolling();
      $('#ninjaibot-operator-reply-box').html(
        '<p style="color:#166534;font-weight:600;"><?php echo esc_js( __( 'Handoff closed. The user has been notified.', 'botshido' ) ); ?></p>'
      );
      $('#ninjaibot-handoff-status-badge')
        .text('<?php echo esc_js( __( 'Resolved', 'botshido' ) ); ?>')
        .css({ background: '#dcfce7', color: '#166534' });
    }

    /* ── Polling ── */
    function njPoll() {
      if (ninjaHandoff.closed || ninjaHandoff.polling) { return; }
      ninjaHandoff.polling = true;

      $.post(ajaxurl, {
        action:      'ninjaibot_admin_poll_conversation',
        session_id:  ninjaHandoff.sessionId,
        chatbot_id:  ninjaHandoff.chatbotId,
        known_count: ninjaHandoff.knownCount,
        nonce:       ninjaHandoff.nonce
      }, function (res) {
        if (!res || !res.success) { return; }
        var data = res.data;

        if (data.new_messages && data.new_messages.length) {
          var wasAtBottom = false;
          var $c = $('#ninjaibot-conversation-detail');
          if ($c[0]) {
            wasAtBottom = ($c[0].scrollHeight - $c.scrollTop() - $c.outerHeight()) < 60;
          }
          $.each(data.new_messages, function (_, msg) {
            njAppendMessage(msg.role, msg.label, msg.content);
          });
          ninjaHandoff.knownCount = parseInt(data.total_count, 10);
          if (wasAtBottom) { njScrollBottom(); }
        }

        njUpdateLastRefresh();

        if (data.handoff_status === 'resolved') {
          njOnResolved();
        }
      }).always(function () {
        ninjaHandoff.polling = false;
      });
    }

    function njStartPolling() {
      if (ninjaHandoff.pollTimer) { return; }
      ninjaHandoff.pollTimer = setInterval(njPoll, 5000);
    }

    function njStopPolling() {
      if (ninjaHandoff.pollTimer) {
        clearInterval(ninjaHandoff.pollTimer);
        ninjaHandoff.pollTimer = null;
      }
    }

    // Pause polling when tab is not visible, resume when visible.
    document.addEventListener('visibilitychange', function () {
      if (document.hidden) {
        njStopPolling();
      } else if (!ninjaHandoff.closed) {
        njPoll();
        njStartPolling();
      }
    });

    njStartPolling();

    /* ── Send reply ── */
    // Allow Ctrl+Enter to submit the reply.
    $('#ninjaibot-operator-reply-text').on('keydown', function (e) {
      if (e.ctrlKey && e.which === 13) {
        $('#ninjaibot-send-reply-btn').trigger('click');
      }
    });

    $('#ninjaibot-send-reply-btn').on('click', function () {
      var text = $('#ninjaibot-operator-reply-text').val().trim();
      if (!text) { return; }
      var $btn = $(this).prop('disabled', true);
      $.post(ajaxurl, {
        action:     'ninjaibot_admin_handoff_reply',
        session_id: ninjaHandoff.sessionId,
        chatbot_id: ninjaHandoff.chatbotId,
        message:    text,
        nonce:      ninjaHandoff.nonce
      }, function (res) {
        if (res && res.success) {
          njAppendMessage('operator', (res.data && res.data.operator_name) ? res.data.operator_name : '<?php echo esc_js( __( 'Operator', 'botshido' ) ); ?>', text);
          ninjaHandoff.knownCount += 1;
          njScrollBottom();
          $('#ninjaibot-operator-reply-text').val('');
          njShowFeedback('<?php echo esc_js( __( 'Reply sent.', 'botshido' ) ); ?>', false);
        } else {
          njShowFeedback((res && res.data && res.data.message) ? res.data.message : '<?php echo esc_js( __( 'Error sending reply.', 'botshido' ) ); ?>', true);
        }
      }).fail(function () {
        njShowFeedback('<?php echo esc_js( __( 'Request failed.', 'botshido' ) ); ?>', true);
      }).always(function () {
        $btn.prop('disabled', false);
      });
    });

    /* ── Close handoff ── */
    $('#ninjaibot-close-handoff-btn').on('click', function () {
      if (!confirm('<?php echo esc_js( __( 'Close this handoff? The user will be notified that the conversation has ended.', 'botshido' ) ); ?>')) {
        return;
      }
      var $btn = $(this).prop('disabled', true);
      $.post(ajaxurl, {
        action:     'ninjaibot_admin_close_handoff',
        session_id: ninjaHandoff.sessionId,
        chatbot_id: ninjaHandoff.chatbotId,
        nonce:      ninjaHandoff.nonce
      }, function (res) {
        if (res && res.success) {
          njOnResolved();
        } else {
          njShowFeedback((res && res.data && res.data.message) ? res.data.message : '<?php echo esc_js( __( 'Error closing handoff.', 'botshido' ) ); ?>', true);
          $btn.prop('disabled', false);
        }
      }).fail(function () {
        njShowFeedback('<?php echo esc_js( __( 'Request failed.', 'botshido' ) ); ?>', true);
        $btn.prop('disabled', false);
      });
    });

    <?php endif; ?>

  });
}(jQuery));
<?php botshido_inline_js_close( 'botshido-conversations-js-1' ); ?>
