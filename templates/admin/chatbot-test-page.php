<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

include_once plugin_dir_path( __FILE__ ) . '/header.php';
$current_chatbot = isset( $this ) && method_exists( $this, 'get_current_chatbot' ) ? $this->get_current_chatbot() : null;
$preview_html = isset( $this ) && method_exists( $this, 'render_current_chatbot_preview' ) ? $this->render_current_chatbot_preview() : '';
?>
<div class="wrap ninjaibot-chatbot-test-wrap" id="ninjaibot-chatbot-test-wrap">
    <h1><?php esc_html_e( 'Botshido - Preview', 'botshido' ); ?></h1>
    <p><?php esc_html_e( 'This preview uses the last saved settings and makes real AI requests, with normal provider charges. Save your changes before testing. A chatbot hidden in Display & Placement can still be tested here.', 'botshido' ); ?></p>
    <?php if ( $current_chatbot ) : ?>
        <p><strong><?php esc_html_e( 'Previewing chatbot:', 'botshido' ); ?></strong> <?php echo esc_html( $current_chatbot->get_name() ); ?></p>
    <?php endif; ?>
    <div id="ninjaibot-test-container">
        <?php
        if ( '' !== $preview_html ) {
            // The chatbot widget HTML is intentionally output without escaping.
            // Safety rationale:
            //   1. This page requires manage_options (see add_submenu_page call).
            //   2. $preview_html is produced entirely by NinjaiBot_Chat_Renderer::render(),
            //      which is server-generated and contains inline <script> configuration
            //      blocks that must not be stripped.
            //   3. All user-supplied values (chatbot name, colours, URLs) are sanitized
            //      via register_setting() callbacks before being stored and before
            //      reaching the renderer.
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo $preview_html;
        } else {
            echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'No active chatbot available for preview.', 'botshido' ) . '</p></div>';
        }
        ?>
    </div>
</div>
<?php include_once plugin_dir_path( __FILE__ ) . '/footer.php'; ?>
<?php botshido_inline_open(); ?>
    .ninjaibot-chatbot-test-wrap {
        display: flex;
        flex-direction: column;
        height: 76vh;
    }

    #ninjaibot-test-container {
        flex: 1;
        overflow: auto;
        background-image: url('<?php echo esc_url( plugin_dir_url( __FILE__ ) . '../../assets/images/dojo-training.webp' ); ?>');
        background-size: cover;
        background-position: center;
        background-repeat: no-repeat;
        position: relative;
        padding: 24px;
    }
<?php botshido_inline_css_close( 'botshido-test-page-css' ); ?>