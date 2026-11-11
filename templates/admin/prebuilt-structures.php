<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Prebuilt structures for Botshido content blocks
 */

// Linked Text
function ninjaibot_structure_linked_text( $urlContent, $urlText, $url ) {
    $html = '<div class="ninjaibot-linked-text">' . "\n"
          . '  <p>' . esc_html( $urlContent ) . '</p>' . "\n"
          . '  <p><a href="' . esc_url( $url ) . '" target="_blank">' . esc_html( $urlText ) . '</a></p>' . "\n"
          . '</div>';
    return $html;
}

// Linked Image / Banner
function ninjaibot_structure_linked_image( $imageText, $imageUrl, $linkUrl ) {
    $html = '<div class="ninjaibot-banner">' . "\n"
          . '  <p>' . esc_html( $imageText ) . '</p>' . "\n"
          . '  <a href="' . esc_url( $linkUrl ) . '" target="_blank">' . "\n"
          . '    <img src="' . esc_url( $imageUrl ) . '" alt="Botshido Banner" />' . "\n"
          . '  </a>' . "\n"
          . '</div>';
    return $html;
}

// Lead Collector – versione aggiornata
function ninjaibot_structure_lead_collect( $leadMessage, $leadTitle, $fields, $gdprEnabled, $gdprText, $ctaText, $ctaBgColor, $ctaTextColor, $webhookUrl, $thankYouMsg, $customEmail ) {
    /**
     * Parametri:
     * - $leadMessage: testo introduttivo
     * - $leadTitle: titolo della sezione
     * - $fields: array associativo con chiavi 'name', 'email', 'phone'. (Es. [ 'name' => 1, 'email' => 1, 'phone' => 0 ])
     * - $gdprEnabled: (1/0) se attivare la richiesta di consenso
     * - $gdprText: testo HTML (con link alla Privacy Policy) da mostrare insieme al checkbox
     * - $ctaText: testo del pulsante
     * - $ctaBgColor: colore di sfondo del pulsante
     * - $ctaTextColor: colore del testo del pulsante
     * - $webhookUrl: URL opzionale per eventuale webhook (se non usato, lascia una stringa vuota)
     * - $thankYouMsg: messaggio di ringraziamento (da mostrare dopo l’invio)
     * - $customEmail: email custom a cui inviare i dati (se vuota, si usa quella dell’amministratore)
     *
     * Il modulo viene generato con i campi selezionati.
     * Il form verrà inviato via AJAX (gestito dal JS) e il messaggio di ringraziamento è nascosto inizialmente.
     */

    // Costruisco il form: aggiungo un ID e un attributo data-endpoint
    $ajax_url = esc_url( admin_url('admin-ajax.php') );
    $formHtml = '<form id="ninjaibot-lead-collector-form" action="#" method="post" data-endpoint="' . $ajax_url . '">';
    // Campo hidden per l’azione AJAX (handler: ninjaibot_lead_collector_submit_ajax)
    $formHtml .= '<input type="hidden" name="action" value="ninjaibot_lead_collector_submit_ajax">';
    // Campo hidden per il nonce
    $formHtml .= '<input type="hidden" name="ninjaibot_lead_collector_nonce" value="' . esc_attr( wp_create_nonce('ninjaibot_lead_collector') ) . '">';
    // Campo hidden per tracciare la conversazione (valorizzato dal frontend)
    $formHtml .= '<input type="hidden" name="ninjaibot_session_id" value="">';
    // Campo hidden per il messaggio di ringraziamento.
    $formHtml .= '<input type="hidden" name="thank_you_message" value="' . esc_attr( $thankYouMsg ) . '">';
    // Campo hidden per il webhook (se fornito)
    if ( ! empty( $webhookUrl ) ) {
        $formHtml .= '<input type="hidden" name="webhook_url" value="' . esc_attr($webhookUrl) . '">';
    }
    // Campo hidden per custom email (anche se vuoto)
    $formHtml .= '<input type="hidden" name="custom_admin_email" value="' . esc_attr($customEmail) . '">';

    // Aggiungo i campi in base all'array $fields
    if ( ! empty( $fields['name'] ) ) {
        $formHtml .= '<p><label>' . esc_html__( 'Name:', 'botshido' ) . '</label>';
        $formHtml .= '<input type="text" name="user_name" placeholder="' . esc_attr__( 'Your name', 'botshido' ) . '"></p>';
    }
    if ( ! empty( $fields['email'] ) ) {
        $formHtml .= '<p><label>' . esc_html__( 'Email:', 'botshido' ) . '</label>';
        $formHtml .= '<input type="email" name="user_email" placeholder="' . esc_attr__( 'Your email', 'botshido' ) . '" required></p>';
    }
    if ( ! empty( $fields['phone'] ) ) {
        $formHtml .= '<p><label>' . esc_html__( 'Phone:', 'botshido' ) . '</label>';
        $formHtml .= '<input type="text" name="user_phone" placeholder="' . esc_attr__( 'Your phone (optional)', 'botshido' ) . '"></p>';
    }
    if ( $gdprEnabled ) {
        // Mostro il testo GDPR con link cliccabile e checkbox nella stessa riga
        $formHtml .= '<p class="gdpr-row"><label><input type="checkbox" name="gdpr_consent" required> ' . wp_kses_post( $gdprText ) . '</label></p>';
    }
    $formHtml .= '<p><button type="submit" class="lead-btn-invia" style="background-color:' . esc_attr( $ctaBgColor ) . '; color:' . esc_attr( $ctaTextColor ) . ';">' . esc_html( $ctaText ) . '</button></p>';
    $formHtml .= '</form>';

    // Componi l'output finale: il blocco Lead Collector
    $html = '<div class="ninjaibot-lead-collect">';
    $html .= '<h3>' . esc_html( $leadTitle ) . '</h3>';
    $html .= '<p>' . esc_html( $leadMessage ) . '</p>';
    $html .= $formHtml;
    $html .= '</div>';

    return $html;
}

// Chatbot Switch
function ninjaibot_structure_chatbot_switch( $intro_text, $button_label, $target_id ) {
    $html = '<div class="ninjaibot-chatbot-switch">' . "\n"
          . '  <p>' . esc_html( $intro_text ) . '</p>' . "\n"
          . '  <button type="button" data-ninjaibot-switch-to="' . absint( $target_id ) . '">'
          . esc_html( $button_label ) . '</button>' . "\n"
          . '</div>';
    return $html;
}

// Vimeo Video
function ninjaibot_structure_vimeo_video( $introText, $videoUrl ) {
    if ( preg_match( '/vimeo\.com\/(\d+)/', $videoUrl, $matches ) ) {
        $videoId = $matches[1];
        $embedUrl = 'https://player.vimeo.com/video/' . $videoId;
    } else {
        $embedUrl = $videoUrl;
    }
    
    $html = '<div class="ninjaibot-vimeo">' . "\n"
          . '  <p>' . esc_html( $introText ) . '</p>' . "\n"
          . '  <iframe width="560" height="315" src="' . esc_url( $embedUrl ) . '" frameborder="0" allowfullscreen></iframe>' . "\n"
          . '</div>';
    return $html;
}
?>

