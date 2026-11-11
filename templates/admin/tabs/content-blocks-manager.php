<?php
if ( !defined( 'ABSPATH' ) ) {
  exit;
}

$chatbot_filter = isset( $_GET['chatbot_id'] ) ? absint( wp_unslash( $_GET['chatbot_id'] ) ) : 0;
$block_storage = function_exists( 'ninjaibot_get_content_block_storage' ) ? ninjaibot_get_content_block_storage() : null;
$ninjaibot_blocks = $block_storage instanceof NinjaiBot_Content_Block_Storage ? $block_storage->get_blocks( $chatbot_filter ) : ( $chatbot_filter > 0 ? array() : get_option( 'ninjaibot_content_blocks', array() ) );
if ( !is_array( $ninjaibot_blocks ) ) {
  $ninjaibot_blocks = array();
}
// Normalize defaults and sort by priority (ascending).
$ninjaibot_blocks = array_map( function( $b ) {
  $b['enabled'] = isset( $b['enabled'] ) ? intval( $b['enabled'] ) : 1;
  $b['priority'] = isset( $b['priority'] ) ? intval( $b['priority'] ) : 100;
  return $b;
}, $ninjaibot_blocks );
usort( $ninjaibot_blocks, function( $a, $b ) {
  $pa = isset( $a['priority'] ) ? intval( $a['priority'] ) : 100;
  $pb = isset( $b['priority'] ) ? intval( $b['priority'] ) : 100;
  if ( $pa === $pb ) {
    return 0;
  }
  return ( $pa < $pb ) ? -1 : 1;
} );


// Includi la libreria dei prebuilt structures
require_once dirname( __FILE__ ) . '/../prebuilt-structures.php';

// Se ?edit=xxxx, stiamo modificando
$edit_block_id = isset( $_GET[ 'edit_block' ] ) ? sanitize_text_field( wp_unslash( $_GET[ 'edit_block' ] ) ) : '';
$block_to_edit = null;
if ( $edit_block_id ) {
  foreach ( $ninjaibot_blocks as $b ) {
    if ( isset( $b[ 'block_id' ] ) && $b[ 'block_id' ] === $edit_block_id ) {
      $block_to_edit = $b;
      break;
    }
  }
}
$blocks_editor_open = $block_to_edit || isset( $_GET['new_block'] );
$blocks_list_url = add_query_arg( array( 'chatbot_id' => $chatbot_filter ), admin_url( 'admin.php?page=botshido-content-blocks&tab=blocks_manager' ) );
?>
<div class="wrap ninjaibot-content-blocks-manager">
  <h1>
    <?php esc_html_e('Manage Content Blocks', 'botshido'); ?>
  </h1>
  <?php $blocks_msg = class_exists( 'NinjaiBot_Admin_Chatbot_Context' ) ? NinjaiBot_Admin_Chatbot_Context::get_request_notice( 'msg' ) : ''; ?>
  <?php if ( 'saved' === $blocks_msg ) : ?>
  <div class="notice notice-success is-dismissible">
    <p><?php esc_html_e('Content Block saved successfully!', 'botshido'); ?></p>
  </div>
  <?php elseif ( 'save_failed' === $blocks_msg ) : ?>
  <div class="notice notice-error is-dismissible">
    <p><?php esc_html_e('Unable to save the content block for the selected chatbot.', 'botshido'); ?></p>
  </div>
  <?php elseif ( 'delete_failed' === $blocks_msg ) : ?>
  <div class="notice notice-error is-dismissible">
    <p><?php esc_html_e('Unable to delete the content block for the selected chatbot.', 'botshido'); ?></p>
  </div>
  <?php elseif ( 'invalid_regex' === $blocks_msg ) : ?>
  <div class="notice notice-error is-dismissible">
    <p><?php esc_html_e( 'The regular expression is not valid or could be too slow. The block was not saved.', 'botshido' ); ?></p>
  </div>
  <?php elseif ( 'pro_required' === $blocks_msg ) : ?>
  <div class="notice notice-warning is-dismissible">
    <p><?php esc_html_e( 'Guided flows, shortcode blocks and intent or regex triggers are available in Botshido Pro. The block was not saved.', 'botshido' ); ?></p>
  </div>
  <?php endif; ?>
  
  <div class="ninjaibot-blocks-toolbar">
    <?php if ( $blocks_editor_open ) : ?>
      <a class="button" href="<?php echo esc_url( $blocks_list_url ); ?>"><?php esc_html_e( 'Back to blocks', 'botshido' ); ?></a>
      <span><?php echo esc_html( $block_to_edit ? $block_to_edit['block_id'] : __( 'New content block', 'botshido' ) ); ?></span>
    <?php else : ?>
      <a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'new_block', '1', $blocks_list_url ) ); ?>"><?php esc_html_e( 'Add content block', 'botshido' ); ?></a>
      <label><?php esc_html_e( 'Search', 'botshido' ); ?> <input type="search" id="ninjaibot-block-search" placeholder="<?php esc_attr_e( 'Block ID or trigger', 'botshido' ); ?>"></label>
      <label><?php esc_html_e( 'Status', 'botshido' ); ?> <select id="ninjaibot-block-status"><option value=""><?php esc_html_e( 'All', 'botshido' ); ?></option><option value="1"><?php esc_html_e( 'Enabled', 'botshido' ); ?></option><option value="0"><?php esc_html_e( 'Disabled', 'botshido' ); ?></option></select></label>
      <label><?php esc_html_e( 'Type', 'botshido' ); ?> <select id="ninjaibot-block-type"><option value=""><?php esc_html_e( 'All', 'botshido' ); ?></option><option value="html"><?php esc_html_e( 'Custom Block', 'botshido' ); ?></option><option value="shortcode">Shortcode</option><option value="flow"><?php esc_html_e( 'Guided Flow', 'botshido' ); ?></option></select></label>
      <span id="ninjaibot-block-results" role="status" aria-live="polite"></span>
    <?php endif; ?>
  </div>
  <!-- Sezione: Blocchi Esistenti -->
  <div id="existing-blocks" class="postbox" <?php if ( $blocks_editor_open ) : ?>hidden<?php endif; ?>>
    <h2 class="hndle">
      <?php esc_html_e('Existing Content Blocks', 'botshido'); ?>
    </h2>
    <div class="inside">
      <table class="wp-list-table widefat fixed striped">
        <thead>
          <tr>
            <th><?php esc_html_e('Block', 'botshido'); ?></th>
            <th><?php esc_html_e('Status', 'botshido'); ?></th>
            <th><?php esc_html_e('Priority', 'botshido'); ?></th>
            <th><?php esc_html_e('Trigger', 'botshido'); ?></th>
            <th><?php esc_html_e('Preview', 'botshido'); ?></th>
            <th><?php esc_html_e('Actions', 'botshido'); ?></th>
          </tr>
        </thead>
        <tbody>
          <?php if ( empty($ninjaibot_blocks) ) : ?>
          <tr>
            <td colspan="6"><?php esc_html_e('No blocks found.', 'botshido'); ?></td>
          </tr>
          <?php else : ?>
          <?php foreach ( $ninjaibot_blocks as $b ) : ?>
          <?php
          $block_enabled = isset( $b['enabled'] ) ? intval( $b['enabled'] ) : 1;
          $block_priority = isset( $b['priority'] ) ? intval( $b['priority'] ) : 100;
          ?>
          <?php
          $type_labels = array(
            'html'      => __( 'Custom Block', 'botshido' ),
            'shortcode' => __( 'Shortcode', 'botshido' ),
            'flow'      => __( 'Guided Flow', 'botshido' ),
          );
          $type_label = isset( $type_labels[ $b['content_type'] ] ) ? $type_labels[ $b['content_type'] ] : esc_html( $b['content_type'] );
          ?>
          <tr class="ninjaibot-block-row" data-block-status="<?php echo esc_attr( (string) $block_enabled ); ?>" data-block-type="<?php echo esc_attr( $b['content_type'] ); ?>" data-block-search="<?php echo esc_attr( $b['block_id'] . ' ' . $b['trigger_type'] . ' ' . $b['trigger_value'] ); ?>">
            <td>
              <strong><?php echo esc_html($b['block_id']); ?></strong><br>
              <small><?php echo esc_html( $type_label ); ?></small>
              <?php if ( ! ninjaibot_has_pro() && ( in_array( $b['content_type'], array( 'flow', 'shortcode' ), true ) || in_array( $b['trigger_type'], array( 'intent', 'regex' ), true ) ) ) : ?>
                <br><?php echo ninjaibot_pro_badge(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper ?> <small><?php esc_html_e( 'Not active in the free version', 'botshido' ); ?></small>
              <?php endif; ?>
            </td>
            <td>
              <?php if ( $block_enabled ) : ?>
                <span style="display:inline-block;padding:2px 8px;border-radius:10px;background:#d4edda;color:#155724;font-size:12px;font-weight:600;"><?php esc_html_e( 'Enabled', 'botshido' ); ?></span>
              <?php else : ?>
                <span style="display:inline-block;padding:2px 8px;border-radius:10px;background:#f5c6cb;color:#721c24;font-size:12px;font-weight:600;"><?php esc_html_e( 'Disabled', 'botshido' ); ?></span>
              <?php endif; ?>
            </td>
            <td><?php echo esc_html( $block_priority ); ?></td>
            <td><strong><?php
              // Same translated labels as the editor's trigger select below.
              $list_trigger_labels = array(
                ''              => __( 'No trigger', 'botshido' ),
                'message_count' => __( 'Chatbot responses count', 'botshido' ),
                'intent'        => __( 'Intent', 'botshido' ),
                'keyword'       => __( 'Keyword match (last user message)', 'botshido' ),
                'regex'         => __( 'Regex match (last user message)', 'botshido' ),
              );
              $list_trigger = isset( $b['trigger_type'] ) ? (string) $b['trigger_type'] : '';
              echo esc_html( $list_trigger_labels[ $list_trigger ] ?? $list_trigger );
              ?></strong><br><small><?php echo esc_html( $b['trigger_value'] ); ?></small></td>
            <td>
              <?php if ( $b['content_type'] === 'flow' ) : ?>
                <?php
                $step_count = ( isset( $b['flow_steps'] ) && is_array( $b['flow_steps'] ) ) ? count( $b['flow_steps'] ) : 0;
                $field_names = array();
                if ( $step_count > 0 ) {
                  foreach ( $b['flow_steps'] as $fs ) {
                    if ( ! empty( $fs['field'] ) ) {
                      $field_names[] = $fs['field'];
                    }
                  }
                }
                ?>
                <span style="color:#555;font-size:12px;">
                  <?php echo esc_html( sprintf( /* translators: %d: number of steps. */ _n( '%d step', '%d steps', $step_count, 'botshido' ), $step_count ) ); ?>
                  <?php if ( ! empty( $field_names ) ) : ?>
                    <br><small><?php echo esc_html( implode( ', ', $field_names ) ); ?></small>
                  <?php endif; ?>
                </span>
              <?php else : ?>
                <span class="ninjaibot-block-excerpt"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $b['content_value'] ), 18, '…' ) ); ?></span>
              <?php endif; ?>
            </td>
            <td><a href="<?php echo esc_url(
                                        add_query_arg( array( 'edit_block' => $b['block_id'], 'chatbot_id' => $chatbot_filter ), admin_url('admin.php?page=botshido-content-blocks&tab=blocks_manager') )
                                    ); ?>">
              <?php esc_html_e('Edit', 'botshido'); ?>
              </a> | <a href="<?php echo esc_url(
                                        wp_nonce_url(
                                            admin_url('admin-post.php?action=ninjaibot_delete_block&block_id=' . urlencode($b['block_id']) . '&chatbot_id=' . intval( $chatbot_filter )),
                                            'ninjaibot_delete_block',
                                            'ninjaibot_nonce'
                                        )
                                    ); ?>"
                                       data-botshido-confirm="<?php echo esc_attr__( 'Are you sure you want to delete this block?', 'botshido' ); ?>">
              <?php esc_html_e('Delete', 'botshido'); ?>
              </a></td>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <!-- .inside --> 
  </div>
  <!-- #existing-blocks --> 
  
  <!-- Sezione: Form per aggiungere/modificare un Content Block -->
  <div class="ninjaibot-block-editor-layout" <?php if ( ! $blocks_editor_open ) : ?>hidden<?php endif; ?>>
  <div id="block-form-section" class="postbox">
    <h2 class="hndle"><?php echo esc_html( $block_to_edit ? __( 'Edit Content Block', 'botshido' ) : __( 'Add New Content Block', 'botshido' ) ); ?></h2>
    <div class="inside">
      <?php
      $ninjaibot_block_uses_pro = $block_to_edit && (
        ( isset( $block_to_edit['content_type'] ) && in_array( $block_to_edit['content_type'], array( 'flow', 'shortcode' ), true ) )
        || ( isset( $block_to_edit['trigger_type'] ) && in_array( $block_to_edit['trigger_type'], array( 'intent', 'regex' ), true ) )
      );
      ?>
      <?php if ( $ninjaibot_block_uses_pro && ! ninjaibot_has_pro() ) : ?>
        <p><?php esc_html_e( 'This block uses a Botshido Pro feature (guided flow, shortcode, or an intent or regex trigger). It stays saved but is not active in the free version, and it cannot be edited here.', 'botshido' ); ?></p>
        <?php ninjaibot_render_pro_upsell( __( 'Guided flows, shortcodes and advanced triggers', 'botshido' ), __( 'Collect leads with step-by-step questions and branches, show other plugins\' shortcodes in the chat, and trigger blocks by detected intent or regular expression.', 'botshido' ) ); ?>
        <p><a href="<?php echo esc_url( add_query_arg( array( 'chatbot_id' => $chatbot_filter ), admin_url( 'admin.php?page=botshido-content-blocks&tab=blocks_manager' ) ) ); ?>" class="button"><?php esc_html_e( 'Back to the list', 'botshido' ); ?></a></p>
      <?php else : ?>
      <form method="post" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>">
        <?php wp_nonce_field( 'ninjaibot_save_block', 'ninjaibot_nonce' ); ?>
        <input type="hidden" name="action" value="ninjaibot_save_block">
        <input type="hidden" name="redirect_tab" value="blocks_manager">
        <input type="hidden" name="chatbot_id" value="<?php echo esc_attr( (string) $chatbot_filter ); ?>">
        <?php if ( $block_to_edit ) : ?>
        <input type="hidden" name="old_block_id" value="<?php echo esc_attr($block_to_edit['block_id']); ?>">
        <?php endif; ?>
        <p class="ninjaibot-form-actions-top" style="margin: 10px 0 20px;">
          <button type="submit" class="button button-primary button-large">
            <?php echo esc_html( $block_to_edit ? __( 'Save Block Changes', 'botshido' ) : __( 'Save Block', 'botshido' ) ); ?>
          </button>
          <?php if ( $block_to_edit ) : ?>
          &nbsp;<a href="<?php echo esc_url( add_query_arg( array( 'chatbot_id' => $chatbot_filter ), admin_url( 'admin.php?page=botshido-content-blocks&tab=blocks_manager' ) ) ); ?>" class="button button-secondary button-large">
            <?php esc_html_e( 'Cancel', 'botshido' ); ?>
          </a>
          <?php endif; ?>
        </p>
        <fieldset>
          <legend>
          <?php esc_html_e('Basic Settings', 'botshido'); ?>
          </legend>
          <p>
            <label for="block_id"><strong>
              <?php esc_html_e('Block ID', 'botshido'); ?>
              </strong></label>
            <br>
            <input type="text" name="block_id" id="block_id" class="regular-text" required
                               value="<?php echo esc_attr($block_to_edit ? $block_to_edit['block_id'] : ''); ?>">
            <span class="description">
            <?php esc_html_e('Unique identifier (e.g. my_first_block)', 'botshido'); ?>
            </span> </p>
          <p>
            <?php $is_enabled = $block_to_edit ? ( isset( $block_to_edit['enabled'] ) ? intval( $block_to_edit['enabled'] ) : 1 ) : 1; ?>
            <label>
              <input type="checkbox" name="enabled" value="1" <?php checked( 1, $is_enabled ); ?> />
              <strong><?php esc_html_e('Enabled', 'botshido'); ?></strong>
            </label>
          </p>
          <p>
            <?php $current_priority = $block_to_edit ? ( isset( $block_to_edit['priority'] ) ? intval( $block_to_edit['priority'] ) : 100 ) : 100; ?>
            <label for="priority"><strong><?php esc_html_e('Priority', 'botshido'); ?></strong></label>
            <br>
            <input type="number" min="1" max="9999" name="priority" id="priority" class="small-text" value="<?php echo esc_attr( $current_priority ); ?>">
            <span class="description">
            <?php esc_html_e('Lower values run first (1 = highest priority).', 'botshido'); ?>
            </span>
          </p>
          <p>
            <label for="content_type"><strong>
              <?php esc_html_e('Content Type', 'botshido'); ?>
              </strong></label>
            <br>
            <select name="content_type" id="content_type">
              <?php
              $types = array(
                'shortcode' => __( 'Shortcode', 'botshido' ),
                'html'      => __( 'Custom Block', 'botshido' ),
                'flow'      => __( 'Guided Flow', 'botshido' ),
              );
              if ( ! ninjaibot_has_pro() ) {
                unset( $types['flow'], $types['shortcode'] );
              }
              $curr_type = $block_to_edit ? $block_to_edit[ 'content_type' ] : '';
              foreach ( $types as $val => $lab ) {
                echo '<option value="' . esc_attr( $val ) . '" ' . selected( $curr_type, $val, false ) . '>' . esc_html( $lab ) . '</option>';
              }
              ?>
            </select>
          </p>
        </fieldset>
        <fieldset>
          <legend>
          <?php esc_html_e('When to show this block', 'botshido'); ?>
          </legend>
          <p>
            <label for="trigger_type"><strong>
              <?php esc_html_e('Trigger Type', 'botshido'); ?>
              </strong></label>
            <br>
            <select name="trigger_type" id="trigger_type">
              <?php
              $trigger_options = array(
                '' => __( 'No trigger', 'botshido' ),
                'message_count' => __( 'Chatbot responses count', 'botshido' ),
                'intent' => __( 'Intent', 'botshido' ),
                'keyword' => __( 'Keyword match (last user message)', 'botshido' ),
                'regex' => __( 'Regex match (last user message)', 'botshido' ),
              );
              if ( ! ninjaibot_has_pro() ) {
                unset( $trigger_options['intent'], $trigger_options['regex'] );
              }
              $curr_trigger_type = $block_to_edit ? $block_to_edit[ 'trigger_type' ] : '';
              foreach ( $trigger_options as $val => $label ) {
                echo '<option value="' . esc_attr( $val ) . '" ' . selected( $curr_trigger_type, $val, false ) . '>' . esc_html( $label ) . '</option>';
              }
              ?>
            </select>
          </p>
          <p id="trigger_value_wrapper">
            <label for="trigger_value"><strong>
              <?php esc_html_e('Trigger Value', 'botshido'); ?>
              </strong></label>
            <br>
            <input type="text" name="trigger_value" id="trigger_value" class="regular-text"
                               value="<?php echo esc_attr($block_to_edit ? $block_to_edit['trigger_value'] : ''); ?>">
            <span class="description" id="trigger_value_description"></span>
          </p>
          <?php if ( file_exists( __DIR__ . '/partials/block-intent-picker__premium_only.php' ) ) { include __DIR__ . '/partials/block-intent-picker__premium_only.php'; } ?>
          <p>
            <?php $current_display_once = $block_to_edit ? ( isset( $block_to_edit['display_once'] ) ? intval( $block_to_edit['display_once'] ) : 0 ) : 0; ?>
            <label>
              <input type="checkbox" name="display_once" value="1" <?php checked( 1, $current_display_once ); ?> />
              <strong><?php esc_html_e( 'Show once per session', 'botshido' ); ?></strong>
            </label>
            <span class="description"><?php esc_html_e( 'When checked, this block will not re-trigger for the same user during the same browser session.', 'botshido' ); ?></span>
          </p>
          <p>
            <?php $current_delay_ms = $block_to_edit ? ( isset( $block_to_edit['display_delay_ms'] ) ? intval( $block_to_edit['display_delay_ms'] ) : 0 ) : 0; ?>
            <label for="display_delay_ms"><strong><?php esc_html_e( 'Display delay (ms)', 'botshido' ); ?></strong></label><br>
            <input type="number" name="display_delay_ms" id="display_delay_ms" class="small-text" min="0" max="30000" step="100" value="<?php echo esc_attr( $current_delay_ms ); ?>">
            <span class="description"><?php esc_html_e( 'Delay in milliseconds before the block appears (0 = immediate, 1000 = 1 s, 3000 = 3 s). Max 30 000.', 'botshido' ); ?></span>
          </p>
        </fieldset>
        <fieldset>
          <legend>
          <?php esc_html_e('Content Settings', 'botshido'); ?>
          </legend>
          <div id="prebuilt-structures-section">
            <p> <strong>
              <?php esc_html_e('Prebuilt Structures', 'botshido'); ?>
              </strong><br>
              <select id="ninjaibot_prebuilt_select">
                <option value="">
                <?php esc_html_e('-- Select a structure --', 'botshido'); ?>
                </option>
                <option value="linked_text">
                <?php esc_html_e('Linked Text', 'botshido'); ?>
                </option>
                <option value="linked_image">
                <?php esc_html_e('Linked Image / Banner', 'botshido'); ?>
                </option>
                <?php if ( ninjaibot_has_pro() ) : ?>
                <option value="lead_collector">
                <?php esc_html_e('Lead Collector', 'botshido'); ?>
                </option>
                <?php endif; ?>
                <option value="youtube_video">
                <?php esc_html_e('YouTube Video', 'botshido'); ?>
                </option>
                <option value="vimeo_video">
                <?php esc_html_e('Vimeo Video', 'botshido'); ?>
                </option>
                <?php if ( ninjaibot_has_pro() ) : ?>
                <option value="chatbot_switch">
                <?php esc_html_e('Chatbot Switch', 'botshido'); ?>
                </option>
                <?php endif; ?>
              </select>
              <button type="button" class="button" id="ninjaibot_open_structure_form">
              <?php esc_html_e('Edit Structure', 'botshido'); ?>
              </button>
            </p>
            <div id="ninjaibot_structure_form_container" style="display:none; border:1px solid #ccc; padding:10px; margin-top:10px;">
              <div id="ninjaibot_structure_form_fields"></div>
              <p>
                <button type="button" class="button button-primary" id="ninjaibot_insert_prebuilt_btn">
                <?php esc_html_e('Insert into Content', 'botshido'); ?>
                </button>
                <button type="button" class="button" id="ninjaibot_cancel_prebuilt_btn">
                <?php esc_html_e('Cancel', 'botshido'); ?>
                </button>
              </p>
            </div>
          </div>
          <p>
            <label for="content_value"><strong>
              <?php esc_html_e('Content Value', 'botshido'); ?>
              </strong></label>
            <br>
            <textarea name="content_value" id="content_value" rows="5" class="large-text"><?php echo esc_textarea( $block_to_edit ? $block_to_edit['content_value'] : '' ); ?></textarea>
            <span class="description">
            <?php esc_html_e('For "shortcode": e.g. [contact-form-7 id="123"]. For "html": enter any HTML (it will be stored as is).', 'botshido'); ?>
            </span> </p>
        </fieldset>
        <?php if ( file_exists( __DIR__ . '/partials/block-flow-editor__premium_only.php' ) ) { include __DIR__ . '/partials/block-flow-editor__premium_only.php'; } ?>

        <p class="ninjaibot-form-actions-bottom" style="margin-top: 16px;">
          <button type="submit" class="button button-primary button-large">
            <?php echo esc_html( $block_to_edit ? __( 'Save Block Changes', 'botshido' ) : __( 'Save Block', 'botshido' ) ); ?>
          </button>
          <?php if ( $block_to_edit ) : ?>
          &nbsp;<a href="<?php echo esc_url( add_query_arg( array( 'chatbot_id' => $chatbot_filter ), admin_url( 'admin.php?page=botshido-content-blocks&tab=blocks_manager' ) ) ); ?>" class="button button-secondary button-large">
            <?php esc_html_e( 'Cancel', 'botshido' ); ?>
          </a>
          <?php endif; ?>
        </p>
      </form>
      <?php endif; ?>
    </div>
  </div>
  
  <!-- Sezione: Live Preview -->
  <div id="live-preview" class="postbox">
    <h2 class="hndle">
      <?php esc_html_e('Live Preview', 'botshido'); ?>
    </h2>
    <div class="inside">
      <p class="description"><?php esc_html_e( 'Visual preview. Shortcodes run in the chatbot; forms and links are inactive here.', 'botshido' ); ?></p>
      <iframe id="ninjaibot-block-preview-frame" title="<?php esc_attr_e( 'Chat preview', 'botshido' ); ?>" sandbox="" referrerpolicy="no-referrer"></iframe>
      <div id="content-block-preview" hidden> 
        <!-- Live preview content is rendered here -->
      </div>
    </div>
  </div>
</div>
</div>
<?php botshido_inline_open(); ?>
jQuery(document).ready(function($){
    // Per-trigger-type descriptions shown below trigger_value.
    var triggerDescriptions = {
        '':              '',
        'message_count': <?php echo wp_json_encode( __( 'Integer: the block appears after this many chatbot responses (e.g. 3).', 'botshido' ) ); ?>,
        'intent':        '',
        'keyword':       <?php echo wp_json_encode( __( 'One or more keywords separated by commas or newlines. The block triggers when the user\'s last message contains any of them.', 'botshido' ) ); ?>,
        'regex':         <?php echo wp_json_encode( __( 'A full PHP-compatible regular expression (e.g. /preventivo|quote/i). The block triggers when it matches the user\'s last message.', 'botshido' ) ); ?>
    };

    // Toggle trigger value inputs based on the selected trigger type.
    function toggleTriggerValueFields() {
        var triggerType = $('#trigger_type').val();
        if(triggerType === 'intent') {
            $('#trigger_value_intent_wrapper').show();
            $('#trigger_value_wrapper').hide();
        } else {
            $('#trigger_value_wrapper').show();
            $('#trigger_value_intent_wrapper').hide();
        }
        var desc = triggerDescriptions[triggerType] || '';
        $('#trigger_value_description').text(desc);
    }
    toggleTriggerValueFields();
    $('#trigger_type').on('change', toggleTriggerValueFields);

    // Hide prebuilt structures when the content type is not shortcode.
    function togglePrebuiltStructures() {
        var contentType = $('#content_type').val();
        if(contentType === 'shortcode') {
            $('#prebuilt-structures-section').hide();
        } else {
            $('#prebuilt-structures-section').show();
        }
    }
    togglePrebuiltStructures();
    $('#content_type').on('change', togglePrebuiltStructures);

    // Show/hide the Guided Flow fieldset and Content Settings based on content_type.
    function toggleFlowFieldset() {
        var contentType = $('#content_type').val();
        if (contentType === 'flow') {
            $('#ninjaibot-flow-fieldset').show();
            // Hide content_value area — flow blocks don't use it.
            $('#content_value').closest('p').hide();
            $('#prebuilt-structures-section').hide();
        } else {
            $('#ninjaibot-flow-fieldset').hide();
            $('#content_value').closest('p').show();
        }
    }
    toggleFlowFieldset();
    $('#content_type').on('change', toggleFlowFieldset);

    // Toggle options cell visibility when input type changes (delegated).
    $('#ninjaibot-flow-steps-table').on('change', '.ninjaibot-step-input-type', function () {
        var $row = $(this).closest('tr');
        if ($(this).val() === 'buttons') {
            $row.find('.ninjaibot-step-options-cell').show();
            $row.find('.ninjaibot-step-noopt-cell').hide();
        } else {
            $row.find('.ninjaibot-step-options-cell').hide();
            $row.find('.ninjaibot-step-noopt-cell').show();
        }
    });

    // Add a new step row.
    $('#ninjaibot-add-flow-step').on('click', function () {
        var rowCount = $('#ninjaibot-flow-steps-table tbody tr').length;
        var autoId = 'step_' + rowCount;
        while ($('.ninjaibot-step-id').filter(function () { return this.value === autoId; }).length) { autoId = 'step_' + (++rowCount); }
        var newRow = '<tr class="ninjaibot-flow-step-row">' +
            '<td><input type="text" name="flow_steps_id[]" value="' + autoId + '" class="small-text ninjaibot-step-id" style="width:80px;" placeholder="step_0"></td>' +
            '<td><input type="text" name="flow_steps_field[]" class="regular-text" placeholder="<?php echo esc_js( __( 'e.g. email', 'botshido' ) ); ?>"></td>' +
            '<td><textarea name="flow_steps_question[]" rows="2" class="large-text" placeholder="<?php echo esc_js( __( 'e.g. What is your email address?', 'botshido' ) ); ?>"></textarea></td>' +
            '<td><select name="flow_steps_input_type[]" class="ninjaibot-step-input-type">' +
                '<option value="text"><?php echo esc_js( __( 'Free text', 'botshido' ) ); ?></option>' +
                '<option value="buttons"><?php echo esc_js( __( 'Buttons', 'botshido' ) ); ?></option>' +
            '</select></td>' +
            '<td class="ninjaibot-step-options-cell" style="display:none;">' +
                '<textarea name="flow_steps_options[]" rows="3" class="large-text ninjaibot-step-options-textarea" placeholder="<?php echo esc_js( __( 'One option per line', 'botshido' ) ); ?>"></textarea>' +
                '<span class="description" style="font-size:11px;"><?php echo esc_js( __( 'One option per line', 'botshido' ) ); ?></span>' +
                '<textarea name="flow_steps_branches[]" rows="3" class="large-text ninjaibot-step-branches-textarea" style="margin-top:6px;" placeholder="<?php echo esc_js( __( 'Yes: step_2', 'botshido' ) ); ?>"></textarea>' +
                '<span class="description" style="font-size:11px;"><?php echo esc_js( __( 'Branch: Button label: step_id', 'botshido' ) ); ?></span>' +
            '</td>' +
            '<td class="ninjaibot-step-noopt-cell">' +

                '<span style="color:#aaa;font-size:11px;"><?php echo esc_js( __( '—', 'botshido' ) ); ?></span>' +
            '</td>' +
            '<td><input type="text" name="flow_steps_next[]" value="" class="small-text" style="width:80px;" placeholder="<?php echo esc_js( __( 'auto', 'botshido' ) ); ?>">' +
                '<span class="description" style="font-size:10px;display:block;"><?php echo esc_js( __( 'Leave blank for sequential. Use &quot;end&quot; to stop.', 'botshido' ) ); ?></span>' +
            '</td>' +
            '<td><button type="button" class="button ninjaibot-remove-step"><?php echo esc_js( __( 'Remove', 'botshido' ) ); ?></button></td>' +
            '</tr>';
        $('#ninjaibot-flow-steps-table tbody').append(newRow);
    });

    // Remove a step row (delegated).
    $('#ninjaibot-flow-steps-table').on('click', '.ninjaibot-remove-step', function () {
        var $rows = $('#ninjaibot-flow-steps-table tbody tr');
        if ($rows.length > 1) {
            $(this).closest('tr').remove();
        } else {
            // Keep at least one row — just clear its inputs.
            $(this).closest('tr').find('input:not(.ninjaibot-step-id), textarea').val('');
        }
    });

    // Keep trigger value inputs aligned before form submission.
    $('form').on('submit', function(){
        if($('#trigger_type').val() === 'intent') {
            var chosen = $('#trigger_value_intent').val();
            $('#trigger_value').val(chosen);
        }
    });

    // Gestione dei Prebuilt Structures
    $('#ninjaibot_open_structure_form').on('click', function(e){
        e.preventDefault();
        var chosen = $('#ninjaibot_prebuilt_select').val();
        if(!chosen) {
            alert("<?php esc_html_e('Please select a structure first!', 'botshido'); ?>");
            return;
        }
        buildFormFields(chosen);
        $('#ninjaibot_structure_form_container').slideDown();
    });
    $('#ninjaibot_cancel_prebuilt_btn').on('click', function(){
        $('#ninjaibot_structure_form_container').slideUp();
        $('#ninjaibot_structure_form_fields').empty();
    });
    $('#ninjaibot_insert_prebuilt_btn').on('click', function(){
        var chosen = $('#ninjaibot_prebuilt_select').val();
        var htmlOutput = '';
        if(chosen === 'linked_text'){
            var urlContent = $('#urlContent').val();
            var urlText    = $('#urlText').val();
            var urlLink    = $('#urlLink').val();
            htmlOutput = ninjaibotGenerateLinkedText(urlContent, urlText, urlLink);
        } else if(chosen === 'linked_image'){
            var imageText  = $('#imageText').val();
            var imageUrl   = $('#imageUrl').val();
            var linkUrl    = $('#linkUrl').val();
            htmlOutput = ninjaibotGenerateLinkedImage(imageText, imageUrl, linkUrl);
        } else if(chosen === 'lead_collector'){
            htmlOutput = ninjaibotGenerateLeadCollector();
        } else if(chosen === 'youtube_video'){
            var introText = $('#videoIntro').val();
            var videoUrl  = $('#videoUrl').val();
            htmlOutput = ninjaibotGenerateYouTubeVideo(introText, videoUrl);
        } else if(chosen === 'vimeo_video'){
            var introText = $('#videoIntro').val();
            var videoUrl  = $('#videoUrl').val();
            htmlOutput = ninjaibotGenerateVimeoVideo(introText, videoUrl);
        } else if(chosen === 'chatbot_switch'){
            var switchIntro    = $('#switchIntro').val();
            var switchLabel    = $('#switchLabel').val();
            var switchTargetId = parseInt($('#switchTargetId').val() || 0, 10);
            htmlOutput = ninjaibotGenerateChatbotSwitch(switchIntro, switchLabel, switchTargetId);
        }
        if(htmlOutput) {
            let $ta = $('#content_value');
            if(confirm("<?php esc_html_e('Overwrite existing content?', 'botshido'); ?>")) {
                $ta.val(htmlOutput);
            } else {
                $ta.val( $ta.val() + "\n" + htmlOutput );
            }
        }
        $('#ninjaibot_structure_form_container').slideUp();
        $('#ninjaibot_structure_form_fields').empty();
        updateLivePreview();
    });

    var cbL10n = {
        urlContent:       <?php echo wp_json_encode( __( 'URL Content', 'botshido' ) ); ?>,
        urlText:          <?php echo wp_json_encode( __( 'URL Text', 'botshido' ) ); ?>,
        url:              <?php echo wp_json_encode( __( 'URL', 'botshido' ) ); ?>,
        imageText:        <?php echo wp_json_encode( __( 'Image Text', 'botshido' ) ); ?>,
        imageUrl:         <?php echo wp_json_encode( __( 'Image URL', 'botshido' ) ); ?>,
        linkUrl:          <?php echo wp_json_encode( __( 'Link URL', 'botshido' ) ); ?>,
        uploadImage:      <?php echo wp_json_encode( __( 'Upload Image', 'botshido' ) ); ?>,
        introMessage:     <?php echo wp_json_encode( __( 'Intro Message', 'botshido' ) ); ?>,
        introPlaceholder: <?php echo wp_json_encode( __( 'Enter introductory message', 'botshido' ) ); ?>,
        title:            <?php echo wp_json_encode( __( 'Title', 'botshido' ) ); ?>,
        titlePlaceholder: <?php echo wp_json_encode( __( 'Enter title', 'botshido' ) ); ?>,
        fieldsToDisplay:  <?php echo wp_json_encode( __( 'Fields to display', 'botshido' ) ); ?>,
        fieldName:        <?php echo wp_json_encode( __( 'Name', 'botshido' ) ); ?>,
        fieldEmail:       <?php echo wp_json_encode( __( 'Email (required)', 'botshido' ) ); ?>,
        fieldPhone:       <?php echo wp_json_encode( __( 'Phone', 'botshido' ) ); ?>,
        leadNameLabel:   <?php echo wp_json_encode( __( 'Name:', 'botshido' ) ); ?>,
        leadNamePh:      <?php echo wp_json_encode( __( 'Your name', 'botshido' ) ); ?>,
        leadEmailLabel:  <?php echo wp_json_encode( __( 'Email:', 'botshido' ) ); ?>,
        leadEmailPh:     <?php echo wp_json_encode( __( 'Your email', 'botshido' ) ); ?>,
        leadPhoneLabel:  <?php echo wp_json_encode( __( 'Phone:', 'botshido' ) ); ?>,
        leadPhonePh:     <?php echo wp_json_encode( __( 'Your phone (optional)', 'botshido' ) ); ?>,
        privacyLinkText: <?php echo wp_json_encode( __( 'Privacy Policy', 'botshido' ) ); ?>,
        enableGdpr:       <?php echo wp_json_encode( __( 'Enable GDPR Consent?', 'botshido' ) ); ?>,
        gdprText:         <?php echo wp_json_encode( __( 'GDPR Consent Text (use [link] as placeholder)', 'botshido' ) ); ?>,
        gdprDefault:      <?php echo wp_json_encode( __( 'I consent to the processing of my personal data. I have read and agree to the [link].', 'botshido' ) ); ?>,
        privacyUrl:       <?php echo wp_json_encode( __( 'Privacy Policy URL', 'botshido' ) ); ?>,
        ctaText:          <?php echo wp_json_encode( __( 'CTA Button Text', 'botshido' ) ); ?>,
        ctaTextDefault:   <?php echo wp_json_encode( __( 'Send now', 'botshido' ) ); ?>,
        ctaBgColor:       <?php echo wp_json_encode( __( 'Button Background Color', 'botshido' ) ); ?>,
        ctaTextColor:     <?php echo wp_json_encode( __( 'Button Text Color', 'botshido' ) ); ?>,
        webhookUrl:       <?php echo wp_json_encode( __( 'Webhook URL (Optional)', 'botshido' ) ); ?>,
        thankYouMsg:      <?php echo wp_json_encode( __( 'Thank You Message', 'botshido' ) ); ?>,
        thankYouDefault:  <?php echo wp_json_encode( __( 'Thank you! We have received your contact information and will get back to you shortly.', 'botshido' ) ); ?>,
        customEmail:      <?php echo wp_json_encode( __( 'Custom Admin Email (Optional)', 'botshido' ) ); ?>,
        customEmailPh:    <?php echo wp_json_encode( __( 'Leave blank to use site admin email', 'botshido' ) ); ?>,
        videoIntro:       <?php echo wp_json_encode( __( 'Video Intro', 'botshido' ) ); ?>,
        youtubeDefault:   <?php echo wp_json_encode( __( 'Check out this amazing video!', 'botshido' ) ); ?>,
        vimeoDefault:     <?php echo wp_json_encode( __( 'Check out this Vimeo video!', 'botshido' ) ); ?>,
        youtubeUrl:       <?php echo wp_json_encode( __( 'YouTube Video URL', 'botshido' ) ); ?>,
        vimeoUrl:         <?php echo wp_json_encode( __( 'Vimeo Video URL', 'botshido' ) ); ?>,
        selectImage:      <?php echo wp_json_encode( __( 'Select Image', 'botshido' ) ); ?>,
        useThisImage:     <?php echo wp_json_encode( __( 'Use this image', 'botshido' ) ); ?>,
        switchIntro:      <?php echo wp_json_encode( __( 'Intro text', 'botshido' ) ); ?>,
        switchIntroPh:    <?php echo wp_json_encode( __( 'Would you like to talk to a different assistant?', 'botshido' ) ); ?>,
        switchLabel:      <?php echo wp_json_encode( __( 'Button label', 'botshido' ) ); ?>,
        switchLabelPh:    <?php echo wp_json_encode( __( 'Switch chatbot', 'botshido' ) ); ?>,
        switchTargetId:   <?php echo wp_json_encode( __( 'Target chatbot ID', 'botshido' ) ); ?>
    };

    function buildFormFields(chosen){
    var s = cbL10n;
    let html = '';
    if(chosen === 'linked_text'){
        html += '<p><label>' + s.urlContent + '</label><br><input type="text" id="urlContent" class="regular-text"></p>';
        html += '<p><label>' + s.urlText + '</label><br><input type="text" id="urlText" class="regular-text"></p>';
        html += '<p><label>' + s.url + '</label><br><input type="text" id="urlLink" class="regular-text"></p>';
    } else if(chosen === 'linked_image'){
        html += '<p><label>' + s.imageText + '</label><br><input type="text" id="imageText" class="regular-text"></p>';
        html += '<p><label>' + s.imageUrl + '</label><br>';
        html += '<input type="text" id="imageUrl" class="regular-text" style="width:70%;"> ';
        html += '<input type="button" id="upload_image_button" class="button" value="' + s.uploadImage + '">';
        html += '</p>';
        html += '<p><label>' + s.linkUrl + '</label><br><input type="text" id="linkUrl" class="regular-text"></p>';
    } else if(chosen === 'lead_collector'){
        html += '<p><label>' + s.introMessage + '</label><br><input type="text" id="leadIntro" class="regular-text" placeholder="' + s.introPlaceholder + '"></p>';
        html += '<p><label>' + s.title + '</label><br><input type="text" id="leadTitle" class="regular-text" placeholder="' + s.titlePlaceholder + '"></p>';
        html += '<p><label>' + s.fieldsToDisplay + '</label><br>';
        html += '<input type="checkbox" id="fieldName" value="name" checked> ' + s.fieldName + ' ';
        html += '<input type="checkbox" id="fieldEmail" value="email" checked disabled> ' + s.fieldEmail + ' ';
        html += '<input type="checkbox" id="fieldPhone" value="phone"> ' + s.fieldPhone;
        html += '</p>';
        html += '<p><label>' + s.enableGdpr + '</label> <input type="checkbox" id="gdprEnabled"></p>';
        html += '<p id="gdprOptions" style="display:none;">';
        html += '<label>' + s.gdprText + '</label><br>';
        html += '<input type="text" id="gdprText" class="regular-text" value="' + s.gdprDefault + '"><br>';
        html += '<label>' + s.privacyUrl + '</label><br>';
        html += '<input type="text" id="privacyUrl" class="regular-text" value="https://www.botshido.com/privacy-policy/"></p>';
        html += '<p><label>' + s.ctaText + '</label><br><input type="text" id="ctaText" class="regular-text" value="' + s.ctaTextDefault + '"></p>';
        html += '<p><label>' + s.ctaBgColor + '</label><br><input type="text" id="ctaBgColor" class="regular-text" value="#0073aa"></p>';
        html += '<p><label>' + s.ctaTextColor + '</label><br><input type="text" id="ctaTextColor" class="regular-text" value="#ffffff"></p>';
        html += '<p><label>' + s.webhookUrl + '</label><br><input type="text" id="webhookUrl" class="regular-text"></p>';
        html += '<p><label>' + s.thankYouMsg + '</label><br><input type="text" id="thankYouMsg" class="regular-text" value="' + s.thankYouDefault + '"></p>';
        html += '<p><label>' + s.customEmail + '</label><br><input type="text" id="customAdminEmail" class="regular-text" placeholder="' + s.customEmailPh + '"></p>';
    } else if(chosen === 'youtube_video'){
        html += '<p><label>' + s.videoIntro + '</label><br><input type="text" id="videoIntro" class="regular-text" value="' + s.youtubeDefault + '"></p>';
        html += '<p><label>' + s.youtubeUrl + '</label><br><input type="text" id="videoUrl" class="regular-text"></p>';
    } else if(chosen === 'vimeo_video'){
        html += '<p><label>' + s.videoIntro + '</label><br><input type="text" id="videoIntro" class="regular-text" value="' + s.vimeoDefault + '"></p>';
        html += '<p><label>' + s.vimeoUrl + '</label><br><input type="text" id="videoUrl" class="regular-text"></p>';
    } else if(chosen === 'chatbot_switch'){
        html += '<p><label>' + s.switchIntro + '</label><br><input type="text" id="switchIntro" class="regular-text" placeholder="' + s.switchIntroPh + '"></p>';
        html += '<p><label>' + s.switchLabel + '</label><br><input type="text" id="switchLabel" class="regular-text" placeholder="' + s.switchLabelPh + '"></p>';
        html += '<p><label>' + s.switchTargetId + '</label><br><input type="number" id="switchTargetId" class="small-text" min="1"></p>';
    }
    $('#ninjaibot_structure_form_fields').html(html);

    // Inizializza il media uploader per il campo Image URL
    $('#upload_image_button').on('click', function(e){
        e.preventDefault();
        var mediaUploader = wp.media({
            title: s.selectImage,
            button: {
                text: s.useThisImage
            },
            multiple: false
        });
        mediaUploader.on('select', function(){
            var attachment = mediaUploader.state().get('selection').first().toJSON();
            $('#imageUrl').val(attachment.url);
        });
        mediaUploader.open();
    });

    $('#gdprEnabled').on('change', function(){
        if ($(this).is(':checked')) {
            $('#gdprOptions').slideDown();
        } else {
            $('#gdprOptions').slideUp();
        }
    });
}


    // Funzioni generatrici dei prebuilt content
    function ninjaibotGenerateLinkedText(urlContent, urlText, urlLink){
        return `
<div class="ninjaibot-linked-text">
  <p>${escapeHtml(urlContent)}</p>
  <p><a href="${escapeAttr(urlLink)}" target="_blank">${escapeHtml(urlText)}</a></p>
</div>
`;
    }

    function ninjaibotGenerateLinkedImage(imageText, imageUrl, linkUrl){
        return `
<div class="ninjaibot-banner">
  <p>${escapeHtml(imageText)}</p>
  <a href="${escapeAttr(linkUrl)}" target="_blank">
    <img src="${escapeAttr(imageUrl)}" alt="" />
  </a>
</div>
`;
    }

    function ninjaibotGenerateLeadCollector(){
        var leadIntro = $('#leadIntro').val();
        var leadTitle = $('#leadTitle').val();
        var fields = [];
        if($('#fieldName').is(':checked')) { fields.push('name'); }
        // Email is always included as a required field.
        if($('#fieldPhone').is(':checked')) { fields.push('phone'); }
        var gdprEnabled = $('#gdprEnabled').is(':checked') ? 1 : 0;
        var gdprText = $('#gdprText').val();
        var privacyUrl = $('#privacyUrl').val();
        var ctaText = $('#ctaText').val();
        var ctaBgColor = $('#ctaBgColor').val();
        var ctaTextColor = $('#ctaTextColor').val();
        var webhookUrl = $('#webhookUrl').val();
        var thankYouMsg = $('#thankYouMsg').val();
        var customAdminEmail = $('#customAdminEmail').val();
        
        var privacyLink = '<a href="'+ escapeAttr(privacyUrl) +'" target="_blank" rel="noopener noreferrer">' + escapeHtml(cbL10n.privacyLinkText) + '</a>';
        var gdprTextFormatted = (gdprText.indexOf('[link]') !== -1) ? gdprText.replace('[link]', privacyLink) : gdprText + ' ' + privacyLink;
        
        var htmlOutput = `
<div class="ninjaibot-lead-collector">
  <h3>${escapeHtml(leadTitle)}</h3>
  <p>${escapeHtml(leadIntro)}</p>
  <form method="post" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>">
    <input type="hidden" name="action" value="ninjaibot_lead_collector_submit">
    <?php wp_nonce_field( 'ninjaibot_lead_collector', 'ninjaibot_lead_collector_nonce' ); ?>
    <input type="hidden" name="ninjaibot_session_id" value="">
    <input type="hidden" name="thank_you_message" value="${escapeAttr(thankYouMsg)}">
    ${ customAdminEmail ? `<input type="hidden" name="custom_admin_email" value="${escapeAttr(customAdminEmail)}">` : '' }
    ${ webhookUrl ? `<input type="hidden" name="webhook_url" value="${escapeAttr(webhookUrl)}">` : '' }
    ${ fields.indexOf('name') > -1 ? '<p><label>' + escapeHtml(cbL10n.leadNameLabel) + '</label><input type="text" name="user_name" placeholder="' + escapeAttr(cbL10n.leadNamePh) + '"></p>' : '' }
    <p><label>${escapeHtml(cbL10n.leadEmailLabel)}</label><input type="email" name="user_email" placeholder="${escapeAttr(cbL10n.leadEmailPh)}" required></p>
    ${ fields.indexOf('phone') > -1 ? '<p><label>' + escapeHtml(cbL10n.leadPhoneLabel) + '</label><input type="text" name="user_phone" placeholder="' + escapeAttr(cbL10n.leadPhonePh) + '"></p>' : '' }
    ${ gdprEnabled ? `<p class="gdpr-row"><label><input type="checkbox" name="gdpr_consent" required> ${gdprTextFormatted}</label></p>` : '' }
    <p><button type="submit" class="lead-btn-invia" style="background-color:${escapeAttr(ctaBgColor)}; color:${escapeAttr(ctaTextColor)};">${escapeHtml(ctaText)}</button></p>
  </form>
</div>
        `;
        return htmlOutput;
    }

    function ninjaibotGenerateYouTubeVideo(introText, videoUrl) {
        var embedUrl = videoUrl;
        if (videoUrl.indexOf('watch?v=') !== -1) {
            embedUrl = videoUrl.replace('watch?v=', 'embed/');
        } else if (videoUrl.indexOf('youtu.be/') !== -1) {
            var parts = videoUrl.split('/');
            var videoId = parts.pop();
            embedUrl = 'https://www.youtube.com/embed/' + videoId;
        }
        return `
<div class="ninjaibot-youtube">
  <p>${escapeHtml(introText)}</p>
  <iframe width="560" height="315" src="${escapeAttr(embedUrl)}" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>
</div>
`;
    }
    function ninjaibotGenerateVimeoVideo(introText, videoUrl){
        var embedUrl = videoUrl;
        if(videoUrl.indexOf('vimeo.com') !== -1 && videoUrl.indexOf('player.vimeo.com') === -1) {
            var parts = videoUrl.split('/');
            var videoId = parts.pop();
            embedUrl = 'https://player.vimeo.com/video/' + videoId;
        }
        return `
<div class="ninjaibot-vimeo">
  <p>${escapeHtml(introText)}</p>
  <iframe width="560" height="315" src="${escapeAttr(embedUrl)}" frameborder="0" allowfullscreen></iframe>
</div>
`;
    }
    function ninjaibotGenerateChatbotSwitch(introText, buttonLabel, targetId){
        if (!targetId || targetId < 1) { return ''; }
        return `<div class="ninjaibot-chatbot-switch">
  <p>${escapeHtml(introText)}</p>
  <button type="button" data-ninjaibot-switch-to="${parseInt(targetId, 10)}">${escapeHtml(buttonLabel)}</button>
</div>`;
    }
    function escapeHtml(str){
        if(!str) return '';
        return str.replace(/[&<>"']/g, function(m){
            switch(m){
                case '&': return '&amp;';
                case '<': return '&lt;';
                case '>': return '&gt;';
                case '"': return '&quot;';
                case "'": return '&#39;';
            }
        });
    }
    function escapeAttr(str){
        if(!str) return '';
        return escapeHtml(str);
    }
    function updateLivePreview() {
        var content = $('#content_value').val();
        var type = $('#content_type').val();
        if (type === 'shortcode') { content = '<p>' + escapeHtml(content) + '</p>'; }
        if (type === 'flow') {
            content = '';
            $('#ninjaibot-flow-steps-table .ninjaibot-flow-step-row').each(function (i) {
                content += '<p><strong>' + (i + 1) + '.</strong> ' + escapeHtml($(this).find('textarea[name="flow_steps_question[]"]').val()) + '</p>';
            });
        }
        var frame = document.getElementById('ninjaibot-block-preview-frame');
        if (frame) { frame.srcdoc = '<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src https: data:; script-src \'none\'; style-src \'unsafe-inline\'; form-action \'none\'"><' + 'style>body{font:14px/1.6 system-ui;margin:0;padding:20px;background:#f1f3f5;color:#1e293b}article{padding:18px;border-radius:16px;background:white;overflow-wrap:anywhere}img,video,iframe{max-width:100%}a,button,input,select,textarea{pointer-events:none}h1,h2,h3{line-height:1.3}<' + '/style></head><body><article>' + (content || '<p>…</p>') + '</article></body></html>'; }

    }
    $('#block-form-section').on('input change', 'input, select, textarea', updateLivePreview);
    $('#ninjaibot-add-flow-step').on('click', function () { setTimeout(updateLivePreview, 0); });
    $('#ninjaibot-flow-steps-table').on('click', '.ninjaibot-remove-step', function () { setTimeout(updateLivePreview, 0); });
    function filterBlocks() {
        var query = ($('#ninjaibot-block-search').val() || '').toLowerCase();
        var status = $('#ninjaibot-block-status').val() || '';
        var type = $('#ninjaibot-block-type').val() || '';
        var shown = 0, rows = $('.ninjaibot-block-row');
        rows.each(function () {
            var row = $(this);
            var visible = (!status || row.attr('data-block-status') === status) && (!type || row.attr('data-block-type') === type) && (row.attr('data-block-search') || '').toLowerCase().indexOf(query) !== -1;
            row.prop('hidden', !visible); if (visible) { shown++; }
        });
        $('#ninjaibot-block-results').text(shown + ' / ' + rows.length);
    }
    $('#ninjaibot-block-search, #ninjaibot-block-status, #ninjaibot-block-type').on('input change', filterBlocks);
    filterBlocks();
    var dirty = false;
    $('#block-form-section form').on('input change', function () { dirty = true; }).on('submit', function () { dirty = false; });
    $('#block-form-section').on('click', '#ninjaibot-add-flow-step, .ninjaibot-remove-step', function () { dirty = true; });
    window.addEventListener('beforeunload', function (event) { if (dirty) { event.preventDefault(); event.returnValue = ''; } });
    updateLivePreview();
});
<?php botshido_inline_js_close( 'botshido-blocks-js-1' ); ?> 








<?php
wp_register_script( 'ninjaibot-flow-editor', NINJAIBOT_PLUGIN_URL . 'assets/admin/js/ninjaibot-flow-editor.js', array( 'jquery' ), (string) filemtime( NINJAIBOT_PLUGIN_DIR . 'assets/admin/js/ninjaibot-flow-editor.js' ), true );
wp_add_inline_script( 'ninjaibot-flow-editor', 'window.ninjaibotFlowI18n = ' . wp_json_encode( array(
  'Try the flow' => __( 'Try the flow', 'botshido' ),
  'Local simulation: no messages or emails are sent. Restart after editing.' => __( 'Local simulation: no messages or emails are sent. Restart after editing.', 'botshido' ),
  'Restart' => __( 'Restart', 'botshido' ),
  'Use step destination' => __( 'Use step destination', 'botshido' ),
  'Next step' => __( 'Next step', 'botshido' ),
  'Finish flow' => __( 'Finish flow', 'botshido' ),
  'Missing step: ' => __( 'Missing step: ', 'botshido' ),
  'Save answer as' => __( 'Save answer as', 'botshido' ),
  'Question' => __( 'Question', 'botshido' ),
  'Answer type' => __( 'Answer type', 'botshido' ),
  'Button labels (one per line)' => __( 'Button labels (one per line)', 'botshido' ),
  'After this step' => __( 'After this step', 'botshido' ),
  'New question' => __( 'New question', 'botshido' ),
  'Step' => __( 'Step', 'botshido' ),
  'enter a question.' => __( 'enter a question.', 'botshido' ),
  'duplicate or empty step ID.' => __( 'duplicate or empty step ID.', 'botshido' ),
  'use a unique field name (lowercase letters, numbers, _ or -).' => __( 'use a unique field name (lowercase letters, numbers, _ or -).', 'botshido' ),
  'add distinct button labels.' => __( 'add distinct button labels.', 'botshido' ),
  'choose an existing destination.' => __( 'choose an existing destination.', 'botshido' ),
  'Flow completed.' => __( 'Flow completed.', 'botshido' ),
  'Simulation stopped after 50 steps. Check for a loop.' => __( 'Simulation stopped after 50 steps. Check for a loop.', 'botshido' ),
  'Test answer' => __( 'Test answer', 'botshido' ),
  'Continue' => __( 'Continue', 'botshido' ),
), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
wp_enqueue_script( 'ninjaibot-flow-editor' );
?>
