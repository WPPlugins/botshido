<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Load content blocks available for this chatbot (for the block trigger select).
$_qq_chatbot_id    = isset( $this ) && method_exists( $this, 'get_current_chatbot_id' ) ? $this->get_current_chatbot_id() : 0;
$_qq_block_storage = function_exists( 'ninjaibot_get_content_block_storage' ) ? ninjaibot_get_content_block_storage() : null;
$_qq_blocks        = ( $_qq_block_storage instanceof NinjaiBot_Content_Block_Storage )
    ? $_qq_block_storage->get_blocks( $_qq_chatbot_id )
    : get_option( 'ninjaibot_content_blocks', array() );
if ( ! is_array( $_qq_blocks ) ) {
    $_qq_blocks = array();
}
$_qq_enabled_blocks = array_filter( $_qq_blocks, static function( $b ) {
    return ! empty( $b['enabled'] ) && ! empty( $b['block_id'] );
} );
?>
<h2><?php esc_html_e( 'Quick Questions', 'botshido' ); ?></h2>
<p class="description"><?php esc_html_e( 'Quick questions are clickable suggestions. Without a linked content block, clicking one sends its text to the AI. With a linked block, it opens that content or starts its flow. Empty questions are not shown.', 'botshido' ); ?></p>
<form method="post" action="options.php">
    <?php
    settings_fields( 'ninjaibot_content_blocks_quick_questions' );
    echo '<input type="hidden" name="chatbot_id" value="' . esc_attr( (string) $_qq_chatbot_id ) . '" />';
    do_settings_sections( 'ninjaibot_content_blocks_quick_questions' );
    ?>
    <table class="form-table">
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Quick Questions Label', 'botshido' ); ?></th>
            <td>
                <?php $quick_questions_label = get_option( 'custom_ai_chatbot_quick_questions_label', __( 'Quick Questions', 'botshido' ) ); ?>
                <input type="text" name="custom_ai_chatbot_quick_questions_label" value="<?php echo esc_attr( $quick_questions_label ); ?>" size="50" />
                <p><?php esc_html_e( 'Rename the label for the Quick Questions bar displayed in the chatbot widget.', 'botshido' ); ?></p>
            </td>
        </tr>
        <?php
        // Repeater over the 10 fixed question options: rows with an empty
        // question stay in the DOM (hidden, value '') so the settings group
        // still posts every registered option; JS only toggles visibility.
        $_qq_questions = array();
        for ( $i = 1; $i <= 10; $i++ ) {
            $_qq_questions[ $i ] = array(
                'question' => (string) get_option( 'custom_ai_chatbot_quick_question_' . $i, '' ),
                'block'    => (string) get_option( 'custom_ai_chatbot_quick_question_block_' . $i, '' ),
            );
        }
        $_qq_any_filled = false;
        foreach ( $_qq_questions as $_qq_row ) {
            if ( '' !== trim( $_qq_row['question'] ) ) {
                $_qq_any_filled = true;
                break;
            }
        }
        ?>
        <?php foreach ( $_qq_questions as $i => $_qq_row ) : ?>
            <?php $_qq_row_visible = '' !== trim( $_qq_row['question'] ) || ( 1 === $i && ! $_qq_any_filled ); ?>
            <tr valign="top" class="ninjaibot-qq-row" <?php if ( ! $_qq_row_visible ) : ?>style="display:none;"<?php endif; ?>>
                <th scope="row"><?php printf( /* translators: %d: question number. */ esc_html__( 'Question %d', 'botshido' ), absint( $i ) ); ?></th>
                <td>
                    <input type="text" class="ninjaibot-qq-input" name="custom_ai_chatbot_quick_question_<?php echo esc_attr( absint( $i ) ); ?>" value="<?php echo esc_attr( $_qq_row['question'] ); ?>" size="50" />
                    <button type="button" class="button ninjaibot-qq-remove" style="margin-left:6px;"><?php esc_html_e( 'Remove', 'botshido' ); ?></button>
                    <?php if ( ! empty( $_qq_enabled_blocks ) ) : ?>
                    <br style="margin-bottom:6px;">
                    <label style="font-size:12px; color:#666;">
                        <?php esc_html_e( 'Trigger Content Block:', 'botshido' ); ?>
                    </label>
                    <select class="ninjaibot-qq-block" name="custom_ai_chatbot_quick_question_block_<?php echo esc_attr( absint( $i ) ); ?>" style="margin-left:6px;">
                        <option value=""><?php esc_html_e( '— Send to AI —', 'botshido' ); ?></option>
                        <?php foreach ( $_qq_enabled_blocks as $block ) : ?>
                            <option value="<?php echo esc_attr( $block['block_id'] ); ?>" <?php selected( $_qq_row['block'], $block['block_id'] ); ?>>
                                <?php echo esc_html( $block['block_id'] ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <tr valign="top">
            <th scope="row"></th>
            <td>
                <button type="button" class="button" id="ninjaibot-qq-add">+ <?php esc_html_e( 'Add Question', 'botshido' ); ?></button>
                <span class="description" style="margin-left:8px;"><?php esc_html_e( 'Up to 10 questions. Empty questions are not shown in the widget.', 'botshido' ); ?></span>
                <?php if ( empty( $_qq_enabled_blocks ) ) : ?>
                <p class="description"><?php esc_html_e( 'No active Content Blocks found for this chatbot — all questions are sent to the AI. Create blocks in the Content Blocks Manager tab to trigger them from a quick question.', 'botshido' ); ?></p>
                <?php endif; ?>
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Bar Background Color', 'botshido' ); ?></th>
            <td>
                <?php $quick_questions_bar_bg_color = ninjaibot_get_option_value( 'custom_ai_chatbot_quick_questions_bar_bg_color', '#f1f1f1' ); ?>
                <input type="text" name="custom_ai_chatbot_quick_questions_bar_bg_color" value="<?php echo esc_attr( $quick_questions_bar_bg_color ); ?>" class="my-color-field" data-default-color="#f1f1f1" />
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Bar Text Color', 'botshido' ); ?></th>
            <td>
                <?php $quick_questions_bar_text_color = ninjaibot_get_option_value( 'custom_ai_chatbot_quick_questions_bar_text_color', '#000000' ); ?>
                <input type="text" name="custom_ai_chatbot_quick_questions_bar_text_color" value="<?php echo esc_attr( $quick_questions_bar_text_color ); ?>" class="my-color-field" data-default-color="#000000" />
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Questions Background Color', 'botshido' ); ?></th>
            <td>
                <?php $quick_questions_item_bg_color = ninjaibot_get_option_value( 'custom_ai_chatbot_quick_questions_item_bg_color', '#ffffff' ); ?>
                <input type="text" name="custom_ai_chatbot_quick_questions_item_bg_color" value="<?php echo esc_attr( $quick_questions_item_bg_color ); ?>" class="my-color-field" data-default-color="#ffffff" />
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Questions Text Color', 'botshido' ); ?></th>
            <td>
                <?php $quick_questions_item_text_color = ninjaibot_get_option_value( 'custom_ai_chatbot_quick_questions_item_text_color', '#000000' ); ?>
                <input type="text" name="custom_ai_chatbot_quick_questions_item_text_color" value="<?php echo esc_attr( $quick_questions_item_text_color ); ?>" class="my-color-field" data-default-color="#000000" />
            </td>
        </tr>
    </table>
    <?php submit_button(); ?>
</form>
<?php botshido_inline_open(); ?>
(function () {
    var addBtn = document.getElementById('ninjaibot-qq-add');

    function rows() {
        return Array.prototype.slice.call(document.querySelectorAll('.ninjaibot-qq-row'));
    }

    function hiddenRows() {
        return rows().filter(function (row) { return row.style.display === 'none'; });
    }

    function refreshAddButton() {
        if (addBtn) { addBtn.style.display = hiddenRows().length ? '' : 'none'; }
    }

    if (addBtn) {
        addBtn.addEventListener('click', function () {
            var next = hiddenRows()[0];
            if (!next) { return; }
            next.style.display = '';
            var input = next.querySelector('.ninjaibot-qq-input');
            if (input) { input.focus(); }
            refreshAddButton();
        });
    }

    rows().forEach(function (row) {
        var removeBtn = row.querySelector('.ninjaibot-qq-remove');
        if (!removeBtn) { return; }
        removeBtn.addEventListener('click', function () {
            var input  = row.querySelector('.ninjaibot-qq-input');
            var select = row.querySelector('.ninjaibot-qq-block');
            if (input) {
                input.value = '';
                // Native change event so the unsaved-changes guard sees the edit.
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }
            if (select) { select.value = ''; }
            row.style.display = 'none';
            refreshAddButton();
        });
    });

    refreshAddButton();
}());
<?php botshido_inline_js_close( 'botshido-quick-questions-js-1' ); ?>
