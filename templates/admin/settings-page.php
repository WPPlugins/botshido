<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

include_once plugin_dir_path( __FILE__ ) . '/header.php';
$active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'impostazioni_api';
$settings_tab_api_url          = isset( $this ) && method_exists( $this, 'get_admin_page_url' ) ? $this->get_admin_page_url( 'botshido', array( 'tab' => 'impostazioni_api' ) ) : admin_url( 'admin.php?page=botshido&tab=impostazioni_api' );
$settings_tab_display_url      = isset( $this ) && method_exists( $this, 'get_admin_page_url' ) ? $this->get_admin_page_url( 'botshido', array( 'tab' => 'display' ) ) : admin_url( 'admin.php?page=botshido&tab=display' );
$settings_tab_gdpr_url         = isset( $this ) && method_exists( $this, 'get_admin_page_url' ) ? $this->get_admin_page_url( 'botshido', array( 'tab' => 'compliance_gdpr' ) ) : admin_url( 'admin.php?page=botshido&tab=compliance_gdpr' );
$settings_tab_integrations_url = isset( $this ) && method_exists( $this, 'get_admin_page_url' ) ? $this->get_admin_page_url( 'botshido', array( 'tab' => 'integrations' ) ) : admin_url( 'admin.php?page=botshido&tab=integrations' );
$settings_tab_handoff_url      = isset( $this ) && method_exists( $this, 'get_admin_page_url' ) ? $this->get_admin_page_url( 'botshido', array( 'tab' => 'handoff' ) ) : admin_url( 'admin.php?page=botshido&tab=handoff' );
?>
<div class="wrap">
  <?php settings_errors(); ?>
  <h1><?php esc_html_e( 'Botshido - Settings', 'botshido' ); ?></h1>
  <?php include NINJAIBOT_PLUGIN_DIR . 'templates/admin/getting-started.php'; ?>
  <h2 class="nav-tab-wrapper">
    <a href="<?php echo esc_url( $settings_tab_api_url ); ?>" class="nav-tab <?php echo $active_tab === 'impostazioni_api' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'API Settings', 'botshido' ); ?></a>
    <a href="<?php echo esc_url( $settings_tab_display_url ); ?>" class="nav-tab <?php echo $active_tab === 'display' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Display & Placement', 'botshido' ); ?></a>
    <a href="<?php echo esc_url( $settings_tab_gdpr_url ); ?>" class="nav-tab <?php echo $active_tab === 'compliance_gdpr' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'GDPR Compliance', 'botshido' ); ?></a>
    <a href="<?php echo esc_url( $settings_tab_integrations_url ); ?>" class="nav-tab <?php echo $active_tab === 'integrations' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Integrations', 'botshido' ); ?><?php echo ninjaibot_has_pro() ? '' : ninjaibot_pro_badge(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
    <a href="<?php echo esc_url( $settings_tab_handoff_url ); ?>" class="nav-tab <?php echo $active_tab === 'handoff' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Human Handoff', 'botshido' ); ?><?php echo ninjaibot_has_pro() ? '' : ninjaibot_pro_badge(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
  </h2>
  <?php
  if ( 'impostazioni_api' === $active_tab ) {
    include 'tabs/impostazioni-api.php';
  } elseif ( 'display' === $active_tab ) {
    include 'tabs/display-placement.php';
  } elseif ( 'compliance_gdpr' === $active_tab ) {
    include 'tabs/compliance-gdpr.php';
  } elseif ( 'integrations' === $active_tab ) {
    // Pro tab: the file is stripped from the Free build.
    if ( file_exists( __DIR__ . '/tabs/integrations__premium_only.php' ) ) {
      include 'tabs/integrations__premium_only.php';
    } else {
      ninjaibot_render_pro_upsell( __( 'WooCommerce integration', 'botshido' ), __( 'The chatbot answers with your store data: products, prices, stock and links, always up to date.', 'botshido' ) );
    }
  } elseif ( 'handoff' === $active_tab ) {
    if ( file_exists( __DIR__ . '/tabs/handoff-settings__premium_only.php' ) ) {
      include 'tabs/handoff-settings__premium_only.php';
    } else {
      ninjaibot_render_pro_upsell( __( 'Human handoff', 'botshido' ), __( 'Visitors can ask for a person: your team replies from WordPress, with opening hours, email and webhook notifications.', 'botshido' ) );
    }
  }
  ?>
</div>
<?php include_once plugin_dir_path( __FILE__ ) . '/footer.php'; ?>