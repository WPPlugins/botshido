<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

include_once plugin_dir_path( __FILE__ ) . '/header.php';
$quick_questions_url = isset( $this ) && method_exists( $this, 'get_admin_page_url' ) ? $this->get_admin_page_url( 'botshido-content-blocks', array( 'tab' => 'quick_questions' ) ) : add_query_arg( array( 'page' => 'botshido-content-blocks', 'tab' => 'quick_questions', 'chatbot_id' => isset( $_GET['chatbot_id'] ) ? absint( wp_unslash( $_GET['chatbot_id'] ) ) : 0 ), admin_url( 'admin.php' ) );
$blocks_manager_url = isset( $this ) && method_exists( $this, 'get_admin_page_url' ) ? $this->get_admin_page_url( 'botshido-content-blocks', array( 'tab' => 'blocks_manager' ) ) : add_query_arg( array( 'page' => 'botshido-content-blocks', 'tab' => 'blocks_manager', 'chatbot_id' => isset( $_GET['chatbot_id'] ) ? absint( wp_unslash( $_GET['chatbot_id'] ) ) : 0 ), admin_url( 'admin.php' ) );
?>
<div class="wrap">
    <h1><?php esc_html_e( 'Botshido - Content Blocks', 'botshido' ); ?></h1>
    <?php settings_errors(); ?>
    <h2 class="nav-tab-wrapper">
        <a href="<?php echo esc_url( $quick_questions_url ); ?>"
           class="nav-tab <?php echo $active_tab === 'quick_questions' ? 'nav-tab-active' : ''; ?>">
           <?php esc_html_e( 'Quick Questions', 'botshido' ); ?>
        </a>
        <a href="<?php echo esc_url( $blocks_manager_url ); ?>"
           class="nav-tab <?php echo $active_tab === 'blocks_manager' ? 'nav-tab-active' : ''; ?>">
           <?php esc_html_e( 'Content Blocks Manager', 'botshido' ); ?>
        </a>
    </h2>

    <?php
    if ( 'quick_questions' === $active_tab ) {
        include NINJAIBOT_PLUGIN_DIR . 'templates/admin/tabs/quick-questions.php';
    } elseif ( 'blocks_manager' === $active_tab ) {
        include NINJAIBOT_PLUGIN_DIR . 'templates/admin/tabs/content-blocks-manager.php';
    }
    ?>

</div>
<?php include_once plugin_dir_path( __FILE__ ) . '/footer.php'; ?>