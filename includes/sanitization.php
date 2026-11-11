<?php
if ( !defined( 'ABSPATH' ) ) {
  exit;
}

/**
 * Limit untrusted message text by Unicode characters, never by UTF-8 bytes.
 * The PCRE fallback also works on hosts without mbstring.
 */
function ninjaibot_truncate_message( $text, $max_chars ) {
  $text = wp_check_invalid_utf8( (string) $text, true );
  $max_chars = max( 0, (int) $max_chars );
  if ( function_exists( 'mb_substr' ) ) {
    return mb_substr( $text, 0, $max_chars, 'UTF-8' );
  }
  if ( 0 === $max_chars ) {
    return '';
  }
  preg_match( '/\A.{0,' . $max_chars . '}/us', $text, $matches );
  return isset( $matches[0] ) ? $matches[0] : '';
}

/**
 * Sanitizza un contenuto HTML consentendo anche il tag <iframe> con alcuni attributi,
 * e converte gli URL non embed (es. YouTube watch o Vimeo standard) in URL embed validi.
 *
 * @param string $html Il contenuto HTML da sanificare.
 * @return string Il contenuto sanificato e con embed corretto.
 */
function ninjaibot_sanitize_content_with_iframe( $html ) {
  // Recupera i tag consentiti per il contesto "post"
  $allowed_tags = wp_kses_allowed_html( 'post' );

  // Aggiungi (o sovrascrivi) il tag <iframe> con gli attributi consentiti
  $allowed_tags[ 'iframe' ] = array(
    'src' => true,
    'height' => true,
    'width' => true,
    'frameborder' => true,
    'allow' => true,
    'allowfullscreen' => true,
    'loading' => true,
    'referrerpolicy' => true,
    'sandbox' => true,
    'title' => true,
  );

  // AGGIUNTA: consentire i tag form, input, label e button
  $allowed_tags[ 'form' ] = array(
    'action' => true,
    'method' => true,
    'data-webhook' => true,
    'data-custom-email' => true,
  );
  $allowed_tags[ 'input' ] = array(
    'type' => true,
    'name' => true,
    'required' => true,
    'value' => true,
    'placeholder' => true,
  );
  $allowed_tags[ 'label' ] = array(
    'for' => true,
  );
  $allowed_tags[ 'button' ] = array(
    'data-ninjaibot-switch-to' => true,
    'class' => true,
    'aria-label' => true,
    'type' => true,
    'style' => true,
  );

  // Applica wp_kses per rimuovere HTML non consentito
  $html = wp_kses( $html, $allowed_tags );

  // Carica l'HTML in DOMDocument per elaborare gli iframe
  $previous_libxml_error_mode = libxml_use_internal_errors( true );
  $dom = new DOMDocument();
  // Inseriamo il contenuto in un wrapper <div> per gestire frammenti HTML
  $loaded = $dom->loadHTML( '<?xml encoding="utf-8" ?>
<div>' . $html . '</div>
', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
    libxml_clear_errors();
    libxml_use_internal_errors( $previous_libxml_error_mode );

    if ( ! $loaded ) {
        return '';
    }

    // Definiamo i domini consentiti (per sicurezza)
    $allowed_domains = array(
        'youtube.com',
        'youtu.be',
        'youtube-nocookie.com',
        'vimeo.com'
    );

    // Otteniamo tutti gli elementi iframe
    $iframes = $dom->getElementsByTagName( 'iframe' );
    // Iteriamo al contrario perché NodeList è live
    for ( $i = $iframes->length - 1; $i >= 0; $i-- ) {
        $iframe = $iframes->item( $i );
        $src = $iframe->getAttribute( 'src' );
        if ( empty( $src ) ) {
            $iframe->parentNode->removeChild( $iframe );
            continue;
        }
        $parsed = wp_parse_url( $src );
        $scheme = isset( $parsed['scheme'] ) ? strtolower( (string) $parsed['scheme'] ) : '';
        $host = isset( $parsed['host'] ) ? strtolower( $parsed['host'] ) : '';
        $allowed = false;
        if ( 'https' !== $scheme ) {
            $iframe->parentNode->removeChild( $iframe );
            continue;
        }
        foreach ( $allowed_domains as $domain ) {
            if ( $host === $domain || ( substr( $host, -strlen( '.' . $domain ) ) === '.' . $domain ) ) {
                $allowed = true;
                break;
            }
        }
        // Se il dominio non è consentito, rimuoviamo l'iframe
        if ( ! $allowed ) {
            $iframe->parentNode->removeChild( $iframe );
            continue;
        }
        
        // Se siamo su YouTube e l'URL contiene "watch?v=", converti in formato embed
        if ( strpos( $host, 'youtube.com' ) !== false && strpos( $src, 'watch?v=' ) !== false ) {
            if ( isset( $parsed['query'] ) ) {
                parse_str( $parsed['query'], $query_vars );
                if ( isset( $query_vars['v'] ) && preg_match( '/^[a-zA-Z0-9_-]{6,64}$/', (string) $query_vars['v'] ) ) {
                    $videoId = $query_vars['v'];
                    $new_src = 'https://www.youtube.com/embed/' . $videoId;
                    $iframe->setAttribute( 'src', $new_src );
                } else {
                    $iframe->parentNode->removeChild( $iframe );
                    continue;
                }
            }
        }
        // Se siamo su youtu.be
        elseif ( strpos( $host, 'youtu.be' ) !== false ) {
            $path = isset( $parsed['path'] ) ? trim( $parsed['path'], '/' ) : '';
            if ( preg_match( '/^[a-zA-Z0-9_-]{6,64}$/', $path ) ) {
                $new_src = 'https://www.youtube.com/embed/' . $path;
                $iframe->setAttribute( 'src', $new_src );
            } else {
                $iframe->parentNode->removeChild( $iframe );
                continue;
            }
        }
        // Se siamo su vimeo.com e l'URL non contiene già "player.vimeo.com"
        elseif ( strpos( $host, 'vimeo.com' ) !== false && strpos( $src, 'player.vimeo.com' ) === false ) {
            $path = isset( $parsed['path'] ) ? trim( $parsed['path'], '/' ) : '';
            if ( is_numeric( $path ) ) {
                $new_src = 'https://player.vimeo.com/video/' . $path;
                $iframe->setAttribute( 'src', $new_src );
            }
        }

        $iframe->setAttribute( 'loading', 'lazy' );
        $iframe->setAttribute( 'referrerpolicy', 'no-referrer' );
        $iframe->setAttribute( 'sandbox', 'allow-scripts allow-same-origin allow-presentation' );
        if ( ! $iframe->hasAttribute( 'title' ) ) {
            $iframe->setAttribute( 'title', __( 'Embedded media', 'botshido' ) );
        }
    }

    // Recuperiamo l'HTML interno del wrapper div
    $wrapper = $dom->getElementsByTagName('div')->item(0);
    $clean_html = '';
    foreach ( $wrapper->childNodes as $child ) {
        $clean_html .= $dom->saveHTML( $child );
    }
    return $clean_html;
} 

/** Try the original search first, then remove common Italian/English question words. */
function ninjaibot_integration_search_queries( $query ) {
  $query = sanitize_text_field( (string) $query );
  if ( '' === trim( $query ) ) { return array(); }
  $queries = array( $query );
  $words = preg_split( '/[^\p{L}\p{N}_-]+/u', $query, -1, PREG_SPLIT_NO_EMPTY );
  $stop = ninjaibot_integration_stopwords();
  $terms = array();
  foreach ( (array) $words as $word ) {
    if ( ! in_array( ninjaibot_integration_lowercase( $word ), $stop, true ) ) { $terms[] = $word; }
  }
  if ( ! empty( $terms ) && count( $terms ) <= 8 ) {
    $queries[] = implode( ' ', $terms );
  }
  return array_values( array_unique( $queries ) );
}

/** Common Italian/English question words ignored by integration searches. */
function ninjaibot_integration_stopwords() {
  return explode( ' ', 'a an the is are do does have has how much what which please can could you your me tell about i would like of for in on with and il lo la i gli le un uno una di del dello della dei degli delle da in con su per tra fra e o che cosa quanto costa costano prezzo prezzi avete hai disponibile disponibili disponibilita disponibilità vorrei voglio sapere informazioni sul sulla sui sulle mi puoi potete dirmi mostrami ciao grazie salve il l dell questo questa questi queste prodotto product parlare parlami dimmi dettagli maggiori delle info conosci conoscere avete vendete vendi vostri vostro negozio articoli shop store products sell sells selling more details information does it its è sono sapresti potreste a proposito riguardo prodotti prodotto articolo articoli catalogo cerco cercando qualcosa avreste c ce' );
}

/** Lowercase with multibyte support when available. */
function ninjaibot_integration_lowercase( $text ) {
  return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
}

/**
 * Single search terms for a per-word fallback search.
 *
 * A store search requires every word of a phrase, so "prodotti per diventare
 * atleta vincente" finds nothing. Each remaining word is searched on its own;
 * long words lose their final vowel so plurals still match ("videocorsi" ->
 * "videocors" matches "Videocorso").
 *
 * @param string $query User message.
 * @return array<int, string>
 */
function ninjaibot_integration_search_terms( $query ) {
  $words = preg_split( '/[^\p{L}\p{N}_-]+/u', sanitize_text_field( (string) $query ), -1, PREG_SPLIT_NO_EMPTY );
  $stop  = ninjaibot_integration_stopwords();
  $terms = array();
  foreach ( (array) $words as $word ) {
    $word = ninjaibot_integration_lowercase( $word );
    $len  = function_exists( 'mb_strlen' ) ? mb_strlen( $word, 'UTF-8' ) : strlen( $word );
    if ( $len < 3 || in_array( $word, $stop, true ) ) { continue; }
    if ( $len >= 5 && preg_match( '/[aeiouàèéìòù]$/u', $word ) ) {
      $word = function_exists( 'mb_substr' ) ? mb_substr( $word, 0, $len - 1, 'UTF-8' ) : substr( $word, 0, -1 );
    }
    $terms[] = $word;
  }
  return array_slice( array_values( array_unique( $terms ) ), 0, 6 );
}
