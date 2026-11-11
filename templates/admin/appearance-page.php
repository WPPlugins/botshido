<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

include_once plugin_dir_path( __FILE__ ) . '/header.php';
?>
<div class="wrap">
    <h1><?php esc_html_e( 'Botshido - Appearance', 'botshido' ); ?></h1>
    <?php settings_errors(); ?>

    <?php include NINJAIBOT_PLUGIN_DIR . 'templates/admin/tabs/personalizzazione-grafica.php'; ?>
</div>
<?php include_once plugin_dir_path( __FILE__ ) . '/footer.php'; ?>