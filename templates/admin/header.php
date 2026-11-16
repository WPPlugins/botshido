<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

if ( ! current_user_can( 'manage_options' ) ) {
  wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'botshido' ) );
}

$logo_url = plugins_url( '../../assets/images/ninjaibot-logo.png', __FILE__ );
$current_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'botshido';
$current_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
$current_chatbot = ( isset( $this ) && method_exists( $this, 'get_current_chatbot' ) ) ? $this->get_current_chatbot() : null;
$current_chatbot_id = ( isset( $this ) && method_exists( $this, 'get_current_chatbot_id' ) ) ? (int) $this->get_current_chatbot_id() : 0;
$chatbots = ( isset( $this ) && method_exists( $this, 'get_admin_chatbots' ) ) ? $this->get_admin_chatbots() : array();
$is_scoped_page = ( isset( $this ) && method_exists( $this, 'is_chatbot_scoped_page' ) ) ? $this->is_chatbot_scoped_page( $current_page ) : false;

$subpages = array(
  array(
    'title' => __( 'Settings', 'botshido' ),
    'slug'  => 'botshido',
  ),
  array(
    'title' => __( 'Sources', 'botshido' ),
    'slug'  => 'botshido-sources',
  ),
  array(
    'title' => __( 'Appearance', 'botshido' ),
    'slug'  => 'botshido-appearance',
  ),
  array(
    'title' => __( 'Content Blocks', 'botshido' ),
    'slug'  => 'botshido-content-blocks',
  ),
  array(
    'title' => __( 'Preview', 'botshido' ),
    'slug'  => 'botshido-chatbot-test',
  ),
  array(
    'title' => __( 'Conversations', 'botshido' ),
    'slug'  => 'botshido-conversation',
  ),
  array(
    'title' => __( 'Analytics', 'botshido' ),
    'slug'  => 'botshido-analytics',
  ),
  array(
    'title' => __( 'Chatbots', 'botshido' ),
    'slug'  => 'botshido-chatbots',
  ),
);
?>
<?php /* Anchor for WordPress core: admin notices from other plugins are moved here, above the Botshido header, instead of landing inside it. */ ?>
<h2 class="wp-header-end" style="display:none;"></h2>
<div class="ninjaibot-admin-css">
<div class="ninjaibot-admin-header">
  <div class="ninjaibot-header-left">
    <img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php esc_attr_e( 'Botshido Logo', 'botshido' ); ?>" class="ninjaibot-logo" />
  </div>
  <div class="ninjaibot-header-right">
    <?php if ( $is_scoped_page && ! empty( $chatbots ) ) : ?>
      <div>
        <label for="ninjaibot-chatbot-selector" class="screen-reader-text"><?php esc_html_e( 'Select Chatbot', 'botshido' ); ?></label>
        <select id="ninjaibot-chatbot-selector" aria-label="<?php esc_attr_e( 'Select Chatbot', 'botshido' ); ?>">
          <?php foreach ( $chatbots as $chatbot ) : ?>
            <?php
            $chatbot_url = admin_url( 'admin.php?page=' . $current_page );
            $chatbot_args = array();
            if ( '' !== $current_tab ) {
              $chatbot_args['tab'] = $current_tab;
            }
            $chatbot_args['chatbot_id'] = (int) $chatbot->get_id();
            // get_admin_page_url() adds the nonce that lets this switch be remembered.
            $chatbot_url = ( isset( $this ) && method_exists( $this, 'get_admin_page_url' ) )
              ? $this->get_admin_page_url( $current_page, $chatbot_args )
              : add_query_arg( $chatbot_args, $chatbot_url );
            ?>
            <option value="<?php echo esc_url( $chatbot_url ); ?>" <?php selected( $current_chatbot_id, (int) $chatbot->get_id() ); ?>>
              <?php echo esc_html( $chatbot->get_name() . ' (#' . $chatbot->get_id() . ')' ); ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>
  </div>
</div>

<nav class="ninjaibot-admin-nav" aria-label="<?php esc_attr_e( 'Botshido sections', 'botshido' ); ?>">
  <?php foreach ( $subpages as $subpage ) : ?>
    <?php
    $subpage_url = admin_url( 'admin.php?page=' . $subpage['slug'] );
    if ( isset( $this ) && method_exists( $this, 'get_admin_page_url' ) ) {
      $extra_args = array();
      if ( '' !== $current_tab && $current_page === $subpage['slug'] ) {
        $extra_args['tab'] = $current_tab;
      }
      $subpage_url = $this->get_admin_page_url( $subpage['slug'], $extra_args );
    }
    ?>
    <a href="<?php echo esc_url( $subpage_url ); ?>" class="ninjaibot-admin-nav-item<?php echo $current_page === $subpage['slug'] ? ' is-current' : ''; ?>"<?php echo $current_page === $subpage['slug'] ? ' aria-current="page"' : ''; ?>>
      <?php echo esc_html( $subpage['title'] ); ?>
    </a>
  <?php endforeach; ?>
</nav>

<?php if ( $is_scoped_page && $current_chatbot ) : ?>
  <?php
  $ninjaibot_ctx_status = (string) $current_chatbot->get_status();
  $ninjaibot_ctx_avatar = (string) $current_chatbot->get_ui_setting( 'bot_avatar' );
  if ( '' === $ninjaibot_ctx_avatar ) {
    $ninjaibot_ctx_avatar = NINJAIBOT_PLUGIN_URL . 'assets/public/images/bot-avatar.webp';
  }
  ?>
  <div class="ninjaibot-context-bar">
    <img src="<?php echo esc_url( $ninjaibot_ctx_avatar ); ?>" alt="" class="ninjaibot-context-avatar" width="28" height="28" />
    <span class="ninjaibot-context-label"><?php esc_html_e( 'Editing chatbot', 'botshido' ); ?></span>
    <span class="ninjaibot-context-name">
      <?php echo esc_html( $current_chatbot->get_name() ); ?>
      <span class="ninjaibot-context-id">#<?php echo (int) $current_chatbot->get_id(); ?></span>
    </span>
    <span class="ninjaibot-context-status is-<?php echo esc_attr( 'active' === $ninjaibot_ctx_status && ! $current_chatbot->get_configuration_setting( 'enabled', true ) ? 'inactive' : $ninjaibot_ctx_status ); ?>">
      <?php
      if ( 'active' === $ninjaibot_ctx_status ) {
        echo esc_html( $current_chatbot->get_configuration_setting( 'enabled', true ) ? __( 'Enabled for site display', 'botshido' ) : __( 'Hidden from site', 'botshido' ) );
      } elseif ( 'inactive' === $ninjaibot_ctx_status ) {
        esc_html_e( 'Inactive', 'botshido' );
      } else {
        esc_html_e( 'Archived', 'botshido' );
      }
      ?>
    </span>
  </div>
<?php endif; ?>

