<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// Include the header
include_once plugin_dir_path( __FILE__ ) . '/header.php';
?>
<div class="wrap">
    <h1><?php esc_html_e( 'Botshido - Conversations', 'botshido' ); ?></h1>
    <?php settings_errors(); ?>

    <?php
    // Include the content of the "Conversations" tab
    include NINJAIBOT_PLUGIN_DIR . 'templates/admin/tabs/conversazioni.php';
    ?>
</div>
<?php
// Include the footer
include_once plugin_dir_path( __FILE__ ) . '/footer.php';
?>

