<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

include_once plugin_dir_path( __FILE__ ) . '/header.php';
$active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'base_prompt';
$tab_base_prompt_url = isset( $this ) && method_exists( $this, 'get_admin_page_url' ) ? $this->get_admin_page_url( 'botshido-sources', array( 'tab' => 'base_prompt' ) ) : admin_url( 'admin.php?page=botshido-sources&tab=base_prompt' );
$tab_kb_url          = isset( $this ) && method_exists( $this, 'get_admin_page_url' ) ? $this->get_admin_page_url( 'botshido-sources', array( 'tab' => 'knowledge_base' ) ) : admin_url( 'admin.php?page=botshido-sources&tab=knowledge_base' );
// The Human Handoff tab moved to the Settings page; point old links there.
$handoff_new_url     = isset( $this ) && method_exists( $this, 'get_admin_page_url' ) ? $this->get_admin_page_url( 'botshido', array( 'tab' => 'handoff' ) ) : admin_url( 'admin.php?page=botshido&tab=handoff' );
?>
<div class="wrap">
    <h1><?php esc_html_e( 'Botshido - Sources', 'botshido' ); ?></h1>
    <?php settings_errors(); ?>
    <h2 class="nav-tab-wrapper">
      <a href="<?php echo esc_url( $tab_base_prompt_url ); ?>" class="nav-tab <?php echo $active_tab === 'base_prompt' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Base Prompt', 'botshido' ); ?></a>
      <a href="<?php echo esc_url( $tab_kb_url ); ?>" class="nav-tab <?php echo ( $active_tab === 'knowledge_base' || $active_tab === 'dati_addestramento' ) ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Knowledge Base', 'botshido' ); ?></a>
    </h2>

    <?php
    if ( 'handoff' === $active_tab ) {
        // Moved to Settings → Human Handoff.
        echo '<div class="notice notice-info" style="margin-top:16px;"><p>';
        printf(
            /* translators: %s: link to the new Human Handoff settings location */
            esc_html__( 'The Human Handoff settings have moved to %s.', 'botshido' ),
            '<a href="' . esc_url( $handoff_new_url ) . '">' . esc_html__( 'Settings → Human Handoff', 'botshido' ) . '</a>'
        );
        echo '</p></div>';
    } elseif ( 'knowledge_base' === $active_tab || 'dati_addestramento' === $active_tab ) {
        include 'tabs/knowledge-base.php';
    } else {
        include 'tabs/base-prompt.php';
    }
    ?>
</div>
<?php include_once plugin_dir_path( __FILE__ ) . '/footer.php'; ?>