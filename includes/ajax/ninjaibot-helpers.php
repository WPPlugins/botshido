<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

/**
 * Returns the best-effort client IP for rate limiting.
 *
 * Forwarded headers (X-Forwarded-For, CF-Connecting-IP) are only trusted when
 * REMOTE_ADDR matches a declared trusted proxy range. Configure trusted proxies
 * via the 'ninjaibot_trusted_proxy_ranges' filter (array of IPv4/IPv6 addresses
 * or CIDR ranges). Default is empty — safe for direct-connection servers.
 *
 * @return string
 */
function ninjaibot_get_client_ip() {
  $remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0.0.0.0';
  if ( '' === $remote ) {
    $remote = '0.0.0.0';
  }

  $trusted_proxies = (array) apply_filters( 'ninjaibot_trusted_proxy_ranges', array() );

  if ( ! empty( $trusted_proxies ) && ninjaibot_ip_in_ranges( $remote, $trusted_proxies ) ) {
    foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR' ) as $header ) {
      if ( empty( $_SERVER[ $header ] ) ) {
        continue;
      }
      // X-Forwarded-For can be a comma-separated list; the leftmost is the client.
      $forwarded = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) );
      $candidate = trim( explode( ',', $forwarded )[0] );
      if ( filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
        return $candidate;
      }
    }
  }

  return $remote;
}

/**
 * Check whether an IP address falls within any of the given CIDR ranges or
 * exact addresses.
 *
 * @param string   $ip     IP address to test.
 * @param string[] $ranges Array of IPs or CIDR notations (e.g. '10.0.0.0/8').
 * @return bool
 */
function ninjaibot_ip_in_ranges( $ip, array $ranges ) {
  $ip_long = ip2long( $ip );
  if ( false === $ip_long ) {
    return false; // IPv6 not handled — treat as untrusted.
  }

  foreach ( $ranges as $range ) {
    $range = trim( (string) $range );
    if ( strpos( $range, '/' ) !== false ) {
      list( $subnet, $bits ) = explode( '/', $range, 2 );
      $bits      = (int) $bits;
      $subnet_long = ip2long( $subnet );
      if ( false === $subnet_long || $bits < 0 || $bits > 32 ) {
        continue;
      }
      $mask = $bits > 0 ? ( ~0 << ( 32 - $bits ) ) : 0;
      if ( ( $ip_long & $mask ) === ( $subnet_long & $mask ) ) {
        return true;
      }
    } else {
      if ( $ip_long === ip2long( $range ) ) {
        return true;
      }
    }
  }

  return false;
}

if ( ! defined( 'NINJAIBOT_SESSION_AUTH_MAX_SESSIONS' ) ) {
  // How many chat sessions (browser tabs) one cookie authorizes per chatbot.
  define( 'NINJAIBOT_SESSION_AUTH_MAX_SESSIONS', 5 );
}

/**
 * Return the cookie name used to authorize a chatbot session.
 *
 * @param int $chatbot_id Chatbot ID.
 * @return string
 */
function ninjaibot_get_session_auth_cookie_name( $chatbot_id ) {
  return 'ninjaibot_auth_' . absint( $chatbot_id );
}

/**
 * Build the signed cookie value for a chatbot session.
 *
 * @param string $session_id Session ID.
 * @param int    $chatbot_id Chatbot ID.
 * @return string
 */
function ninjaibot_get_session_auth_cookie_value( $session_id, $chatbot_id ) {
  $session_id = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $session_id );
  if ( '' === $session_id ) {
    return '';
  }

  return hash_hmac( 'sha256', absint( $chatbot_id ) . '|' . $session_id, wp_salt( 'auth' ) );
}

/**
 * Determine whether the current request presents a valid chatbot session cookie.
 *
 * @param string $session_id Session ID.
 * @param int    $chatbot_id Chatbot ID.
 * @return bool
 */
function ninjaibot_has_valid_session_auth_cookie( $session_id, $chatbot_id ) {
  $expected = ninjaibot_get_session_auth_cookie_value( $session_id, $chatbot_id );
  if ( '' === $expected ) {
    return false;
  }

  $valid = false;
  foreach ( ninjaibot_get_session_auth_cookie_signatures( $chatbot_id ) as $signature ) {
    // No early exit: compare every stored signature in constant time.
    if ( hash_equals( $expected, $signature ) ) {
      $valid = true;
    }
  }

  return $valid;
}

/**
 * Signatures stored in the chatbot session cookie.
 *
 * The session ID lives in sessionStorage (one per browser tab) while the cookie
 * is shared by all tabs, so the cookie keeps the signatures of the most recent
 * sessions, separated by dots. A cookie written by 1.2.5 or earlier holds a
 * single signature and is read as a list of one.
 *
 * @param int $chatbot_id Chatbot ID.
 * @return array<int, string> 64-char hex signatures, oldest first.
 */
function ninjaibot_get_session_auth_cookie_signatures( $chatbot_id ) {
  $cookie_name = ninjaibot_get_session_auth_cookie_name( $chatbot_id );
  $raw         = isset( $_COOKIE[ $cookie_name ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ $cookie_name ] ) ) : '';
  if ( '' === $raw ) {
    return array();
  }

  $signatures = array();
  foreach ( explode( '.', $raw ) as $part ) {
    if ( 1 === preg_match( '/^[a-f0-9]{64}$/', $part ) && ! in_array( $part, $signatures, true ) ) {
      $signatures[] = $part;
    }
  }

  // Never trust more entries than the plugin itself writes.
  return array_slice( $signatures, -NINJAIBOT_SESSION_AUTH_MAX_SESSIONS );
}

/**
 * Persist a signed chatbot session cookie for the current browser.
 *
 * @param string $session_id Session ID.
 * @param int    $chatbot_id Chatbot ID.
 * @return void
 */
function ninjaibot_set_session_auth_cookie( $session_id, $chatbot_id ) {
  $cookie_name = ninjaibot_get_session_auth_cookie_name( $chatbot_id );
  $signature   = ninjaibot_get_session_auth_cookie_value( $session_id, $chatbot_id );

  if ( '' === $signature || headers_sent() ) {
    return;
  }

  // Keep the other tabs' sessions authorized: append this session's signature
  // to the ones already in the cookie (most recent last, capped).
  $signatures   = array_values( array_diff( ninjaibot_get_session_auth_cookie_signatures( $chatbot_id ), array( $signature ) ) );
  $signatures[] = $signature;
  $signatures   = array_slice( $signatures, -NINJAIBOT_SESSION_AUTH_MAX_SESSIONS );
  $cookie_value = implode( '.', $signatures );

  $cookie_path = defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/';
  $cookie_domain = defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '';
  $cookie_secure = is_ssl();

  if ( defined( 'PHP_VERSION_ID' ) && PHP_VERSION_ID >= 70300 ) {
    setcookie(
      $cookie_name,
      $cookie_value,
      array(
        'expires'  => 0,
        'path'     => $cookie_path,
        'domain'   => $cookie_domain,
        'secure'   => $cookie_secure,
        'httponly' => true,
        'samesite' => 'Lax',
      )
    );
  } else {
    setcookie(
      $cookie_name,
      $cookie_value,
      0,
      $cookie_path . '; samesite=Lax',
      $cookie_domain,
      $cookie_secure,
      true
    );
  }

  $_COOKIE[ $cookie_name ] = $cookie_value;
}

/**
 * Write a diagnostic line to the PHP error log, only when WP_DEBUG is on.
 *
 * Production sites do not get log noise; developers see the message after
 * enabling WordPress debug mode.
 *
 * @param string $message Message to log (without the plugin prefix).
 * @return void
 */
function ninjaibot_debug_log( $message ) {
  if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
    return;
  }
  // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Gated on WP_DEBUG above.
  error_log( 'Botshido: ' . $message );
}

/**
 * Atomic rate limiter backed by wp_options via MySQL INSERT … ON DUPLICATE KEY.
 *
 * Uses a single atomic SQL statement to increment the counter, avoiding the
 * read-increment-write race condition of transient-based implementations.
 * A separate expiry option resets the counter after the window has elapsed.
 *
 * @param string $bucket Logical bucket name.
 * @param int    $max    Max requests allowed in the window.
 * @param int    $window Window duration in seconds.
 * @return bool          True when the request must be blocked.
 */
function ninjaibot_is_rate_limited( $bucket, $max, $window ) {
  global $wpdb;

  $ip = ninjaibot_get_client_ip();

  // Bucket IPv6 clients by /64: providers assign whole /64s to a single
  // host, so per-address buckets would let one machine rotate through
  // effectively unlimited fresh addresses.
  if ( false !== strpos( $ip, ':' ) ) {
    $packed = @inet_pton( $ip );
    if ( false !== $packed && 16 === strlen( $packed ) ) {
      $ip = inet_ntop( substr( $packed, 0, 8 ) . str_repeat( "\0", 8 ) ) . '/64';
    }
  }

  $slug       = 'ninjaibot_rl_' . md5( $bucket . '|' . $ip );
  $expiry_key = $slug . '_exp';
  $now        = time();

  // Reset counter if the previous window has expired.
  $expiry = (int) get_option( $expiry_key, 0 );
  if ( $expiry > 0 && $now >= $expiry ) {
    delete_option( $slug );
    delete_option( $expiry_key );
    $expiry = 0;
  }

  // Atomically increment (or insert) the counter in a single SQL round-trip.
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic counter: update_option() would lose increments under concurrent requests; the value must not come from cache.
  $wpdb->query(
    $wpdb->prepare(
      "INSERT INTO {$wpdb->options} (option_name, option_value, autoload)
       VALUES (%s, 1, 'no')
       ON DUPLICATE KEY UPDATE option_value = option_value + 1",
      $slug
    )
  );

  // Set the expiry marker only when creating a new window.
  if ( 0 === $expiry ) {
    add_option( $expiry_key, $now + $window, '', 'no' );
  }

  wp_cache_delete( $slug, 'options' );
  $count = (int) get_option( $slug, 0 );
  return $count > $max;
}

/**
 * Per-visitor (per-IP) limits for AI chat requests, one entry per window.
 *
 * Configurable in Settings → API (0 disables a window) and through the
 * `ninjaibot_chat_rate_limits` filter. Defaults are deliberately generous:
 * offices, schools and mobile carriers put many people behind one address.
 *
 * @return array<string, array{0:int, 1:int}> window => array( max, seconds ).
 */
function ninjaibot_get_chat_rate_limits() {
  $limits = array(
    'minute' => array( absint( get_option( 'ninjaibot_rate_limit_minute', 15 ) ), MINUTE_IN_SECONDS ),
    'hour'   => array( absint( get_option( 'ninjaibot_rate_limit_hour', 100 ) ), HOUR_IN_SECONDS ),
    'day'    => array( absint( get_option( 'ninjaibot_rate_limit_day', 400 ) ), DAY_IN_SECONDS ),
  );

  return (array) apply_filters( 'ninjaibot_chat_rate_limits', $limits );
}

/**
 * Whether the current visitor exceeded one of the AI chat windows.
 *
 * Administrators are never limited (testing must not lock the owner out).
 * Windows are checked shortest first; a blocked request stops at the first
 * exceeded window, so it does not also count against the longer ones.
 *
 * @return bool True when the request must be rejected.
 */
function ninjaibot_chat_rate_limit_exceeded() {
  if ( current_user_can( 'manage_options' ) ) {
    return false;
  }

  foreach ( ninjaibot_get_chat_rate_limits() as $window => $limit ) {
    $max     = isset( $limit[0] ) ? (int) $limit[0] : 0;
    $seconds = isset( $limit[1] ) ? (int) $limit[1] : 0;
    if ( $max <= 0 || $seconds <= 0 ) {
      continue;
    }
    if ( ninjaibot_is_rate_limited( 'chat_response_' . sanitize_key( (string) $window ), $max, $seconds ) ) {
      return true;
    }
  }

  return false;
}

/**
 * Allow a single AI request at a time per chat session.
 *
 * The widget already disables input while waiting; this stops scripted
 * parallel requests on one session. The lock is an atomic INSERT IGNORE row
 * (add_option() is not atomic) released on shutdown, so every exit path
 * (wp_send_json, wp_die, fatal errors) frees it. A lock left behind by a
 * killed process expires after the request deadline and is taken over.
 * The ninjaibot_rl_ prefix lets the daily rate-limit sweep and uninstall
 * remove leftovers.
 *
 * @param string $session_id Session ID.
 * @param int    $chatbot_id Chatbot ID.
 * @return bool True when the lock was acquired.
 */
function ninjaibot_acquire_chat_session_lock( $session_id, $chatbot_id ) {
  global $wpdb;

  $name    = 'ninjaibot_rl_lock_' . md5( absint( $chatbot_id ) . '|' . (string) $session_id );
  $ttl     = (int) apply_filters( 'ninjaibot_chat_session_lock_ttl', 150 );
  $now     = time();
  $expires = (string) ( $now + max( 30, $ttl ) );

  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Session lock: INSERT IGNORE is the atomic acquire; add_option() cannot report a lost race.
  $inserted = $wpdb->query(
    $wpdb->prepare(
      "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
      $name,
      $expires
    )
  );

  if ( 1 !== (int) $inserted ) {
    // Held by another request: take it over only when it has expired, with a
    // compare-and-set so two late requests cannot both win.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Session lock: must read the live row, a cached value would allow a double take-over.
    $current = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
    if ( null === $current || (int) $current > $now ) {
      return false;
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Session lock: compare-and-set take-over, only possible in a single UPDATE.
    $taken = $wpdb->query(
      $wpdb->prepare(
        "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
        $expires,
        $name,
        (string) $current
      )
    );
    if ( 1 !== (int) $taken ) {
      return false;
    }
  }

  wp_cache_delete( $name, 'options' );
  register_shutdown_function(
    static function () use ( $name, $expires ) {
      global $wpdb;
      // Delete only our own lock (a stale take-over sets a different value).
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Session lock: conditional delete; delete_option() would also remove a lock taken over by another request.
      $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, $expires ) );
    }
  );

  return true;
}

/**
 * Message shown to visitors when the site-wide daily AI budget is used up.
 *
 * @return string
 */
function ninjaibot_get_budget_exhausted_message() {
  $message = trim( (string) get_option( 'ninjaibot_budget_exhausted_message', '' ) );
  if ( '' === $message ) {
    $message = __( 'Our AI assistant is unavailable right now. Please try again later or contact us directly.', 'botshido' );
  }

  return (string) apply_filters( 'ninjaibot_budget_exhausted_message', $message );
}

/**
 * Stop the request because the daily AI budget is exhausted.
 *
 * The flag lets the widget switch to reduced mode (predefined answers and
 * contacts only) instead of showing a generic error.
 *
 * @return void
 */
function ninjaibot_send_budget_exhausted_error() {
  wp_send_json_error(
    array(
      'message'          => ninjaibot_get_budget_exhausted_message(),
      'budget_exhausted' => true,
    ),
    503
  );
  wp_die();
}

/**
 * Validate webhook URLs against an explicit allowlist to prevent SSRF.
 *
 * The previous implementation resolved hostnames with gethostbynamel() and
 * then fired the actual request with a second DNS lookup — a classic TOCTOU
 * / DNS-rebinding window. This version removes the DNS resolution entirely
 * and relies solely on an admin-configured host allowlist.
 *
 * Webhooks are blocked by default when the allowlist is empty. Site admins
 * must explicitly declare allowed hosts via the filter:
 *
 *   add_filter( 'ninjaibot_allowed_webhook_hosts', function( $hosts ) {
 *       $hosts[] = 'hooks.example.com';
 *       return $hosts;
 *   } );
 *
 * @param string $url Webhook URL to validate.
 * @return bool True when the URL is safe to use.
 */
function ninjaibot_is_allowed_webhook_url( $url ) {
  if ( empty( $url ) || ! wp_http_validate_url( $url ) ) {
    return false;
  }

  $parts = wp_parse_url( $url );
  if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
    return false;
  }

  $scheme = strtolower( (string) $parts['scheme'] );
  $host   = strtolower( (string) $parts['host'] );
  $port   = isset( $parts['port'] ) ? (int) $parts['port'] : 0;

  // Only allow standard web schemes.
  if ( ! in_array( $scheme, array( 'https', 'http' ), true ) ) {
    return false;
  }

  // Reject embedded credentials.
  if ( ! empty( $parts['user'] ) || ! empty( $parts['pass'] ) ) {
    return false;
  }

  // Reject non-standard ports.
  if ( $port && ! in_array( $port, array( 80, 443 ), true ) ) {
    return false;
  }

  // Reject bare IP addresses pointing at private/reserved ranges.
  $ip_flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
  if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
    if ( ! filter_var( $host, FILTER_VALIDATE_IP, $ip_flags ) ) {
      return false;
    }
  }

  // Require an explicit allowlist. If the filter returns an empty array,
  // all webhooks are blocked — this is the safe default.
  $allowed_hosts = (array) apply_filters( 'ninjaibot_allowed_webhook_hosts', array() );
  if ( empty( $allowed_hosts ) ) {
    return false;
  }

  return in_array( $host, $allowed_hosts, true );
}

/**
 * Return the shared chatbot config resolver when available.
 *
 * @return NinjaiBot_Chatbot_Config_Resolver|null
 */
function ninjaibot_get_chatbot_config_resolver() {
  if ( class_exists( 'NinjaiBot_Plugin' ) && method_exists( 'NinjaiBot_Plugin', 'get_instance' ) ) {
    $plugin = NinjaiBot_Plugin::get_instance();
    if ( $plugin instanceof NinjaiBot_Plugin && method_exists( $plugin, 'get_chatbot_config_resolver' ) ) {
      return $plugin->get_chatbot_config_resolver();
    }
  }

  return null;
}

/**
 * Return the shared content block storage when available.
 *
 * @return NinjaiBot_Content_Block_Storage|null
 */
function ninjaibot_get_content_block_storage() {
  if ( class_exists( 'NinjaiBot_Plugin' ) && method_exists( 'NinjaiBot_Plugin', 'get_instance' ) ) {
    $plugin = NinjaiBot_Plugin::get_instance();
    if ( $plugin instanceof NinjaiBot_Plugin && method_exists( $plugin, 'get_content_block_storage' ) ) {
      return $plugin->get_content_block_storage();
    }
  }

  return null;
}

/**
 * Resolve chatbot context for the current request.
 *
 * @return NinjaiBot_Chatbot_Context|null
 */
function ninjaibot_get_current_chatbot_context() {
  $resolver = ninjaibot_get_chatbot_config_resolver();
  if ( $resolver instanceof NinjaiBot_Chatbot_Config_Resolver ) {
    return $resolver->resolve_from_request();
  }

  return null;
}

/** Enforce public availability at request entry points, not in background KB lookups. */
function ninjaibot_require_available_chatbot( $context ) {
    $requested_id = isset( $_POST['chatbot_id'] ) ? absint( wp_unslash( $_POST['chatbot_id'] ) ) : ( isset( $_GET['chatbot_id'] ) ? absint( wp_unslash( $_GET['chatbot_id'] ) ) : 0 );
    $bot = $context instanceof NinjaiBot_Chatbot_Context ? $context->get_chatbot() : null;
    // An explicit target must never silently become a different chatbot.
    // Administrators may test hidden bots, but public requests must honor visibility.
    if ( ! $bot instanceof NinjaiBot_Chatbot_Model || ! $bot->is_active()
      || ( $requested_id && $requested_id !== $bot->get_id() )
      || ( ! $bot->get_configuration_setting( 'enabled', true ) && ! current_user_can( 'manage_options' ) ) ) {
      wp_send_json_error( array( 'message' => __( 'This chatbot is currently unavailable.', 'botshido' ) ), 403 );
      return null;
    }

}

/**
 * Whether GDPR consent is required for the current chatbot context.
 *
 * @param NinjaiBot_Chatbot_Context|null $context Chatbot context.
 * @return bool
 */
function ninjaibot_is_gdpr_consent_required( $context = null ) {
  return (bool) ninjaibot_get_runtime_config_value( $context, 'gdpr_enabled', 'custom_ai_chatbot_gdpr_enabled', 0 );
}

/**
 * Whether the current request carries an affirmative consent flag.
 *
 * @return bool
 */
function ninjaibot_has_request_gdpr_consent() {
  $raw_value = isset( $_POST['gdpr_consent'] ) ? wp_unslash( $_POST['gdpr_consent'] ) : '';

  if ( is_array( $raw_value ) ) {
    return false;
  }

  $value = strtolower( trim( sanitize_text_field( (string) $raw_value ) ) );

  return in_array( $value, array( '1', 'true', 'yes', 'on', 'consent_given' ), true );
}

/**
 * Return a consent error in the appropriate transport format.
 *
 * @param bool $is_ajax Whether the request expects JSON.
 * @return void
 */
function ninjaibot_send_gdpr_consent_required_error( $is_ajax = true ) {
  $message = __( 'Privacy consent is required before using this chatbot.', 'botshido' );

  if ( $is_ajax ) {
    wp_send_json_error( array( 'message' => $message ), 403 );
  }

  wp_die( esc_html( $message ) );
}

/**
 * Whether the current chatbot requires an authenticated WordPress user.
 *
 * @param NinjaiBot_Chatbot_Context|null $context Chatbot context.
 * @return bool
 */
function ninjaibot_is_login_required( $context = null ) {
  return (bool) ninjaibot_get_runtime_config_value( $context, 'require_login', 'custom_ai_chatbot_require_login', 0 );
}

/**
 * Stop public requests when the chatbot is configured for logged-in users only.
 *
 * @param NinjaiBot_Chatbot_Context|null $context Chatbot context.
 * @param bool                           $is_ajax Whether the request expects JSON.
 * @return void
 */
function ninjaibot_maybe_send_login_required_error( $context = null, $is_ajax = true ) {
  if ( ! ninjaibot_is_login_required( $context ) || is_user_logged_in() ) {
    return;
  }

  $message = __( 'Please log in to use this chatbot.', 'botshido' );
  if ( $is_ajax ) {
    wp_send_json_error( array( 'message' => $message ), 403 );
  }

  wp_die( esc_html( $message ) );
}

/**
 * Return a pseudonymous analytics session token.
 *
 * @param string $session_id Raw session ID.
 * @return string
 */
function ninjaibot_anonymize_analytics_session_id( $session_id ) {
  $session_id = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $session_id );

  if ( '' === $session_id ) {
    return '';
  }

  return substr( hash_hmac( 'sha256', $session_id, wp_salt( 'nonce' ) ), 0, 64 );
}

/**
 * Reduce tracked page URLs to origin and path only.
 *
 * Query strings are dropped (campaign tags, search terms, tokens), except the
 * WordPress keys that identify the page itself: without them every page of a
 * site using plain permalinks (?page_id=12) would be reported as the home page.
 *
 * @param string $url Raw page URL.
 * @return string
 */
function ninjaibot_minimize_tracking_page_url( $url ) {
  $url = esc_url_raw( (string) $url );

  if ( '' === $url ) {
    return '';
  }

  $parts = wp_parse_url( $url );
  if ( empty( $parts['host'] ) ) {
    return '';
  }

  $scheme = ! empty( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : 'https';
  $host   = strtolower( (string) $parts['host'] );
  $port   = ! empty( $parts['port'] ) ? ':' . absint( $parts['port'] ) : '';
  $path   = isset( $parts['path'] ) ? (string) $parts['path'] : '/';
  $path   = '' !== $path ? $path : '/';

  $query = '';
  if ( ! empty( $parts['query'] ) ) {
    wp_parse_str( (string) $parts['query'], $query_args );
    $keys = (array) apply_filters( 'ninjaibot_tracking_page_url_query_keys', array( 'p', 'page_id', 'cat', 'tag', 'post_type' ) );
    $kept = array();
    foreach ( $keys as $key ) {
      if ( is_string( $key ) && isset( $query_args[ $key ] ) && is_scalar( $query_args[ $key ] ) && '' !== (string) $query_args[ $key ] ) {
        $kept[ $key ] = sanitize_title( (string) $query_args[ $key ] );
      }
    }
    if ( ! empty( $kept ) ) {
      $query = '?' . http_build_query( $kept, '', '&' );
    }
  }

  return esc_url_raw( $scheme . '://' . $host . $port . $path . $query );
}

/**
 * Return chatbot-scoped content blocks with legacy fallback.
 *
 * @param NinjaiBot_Chatbot_Context|null $context Chatbot context.
 * @return array
 */
function ninjaibot_get_runtime_content_blocks( $context = null ) {
  $storage = ninjaibot_get_content_block_storage();
  if ( $storage instanceof NinjaiBot_Content_Block_Storage ) {
    $chatbot_id = $context instanceof NinjaiBot_Chatbot_Context ? $context->get_chatbot_id() : 0;
    return $storage->get_blocks( $chatbot_id );
  }

  $blocks = array();

  if ( $context instanceof NinjaiBot_Chatbot_Context ) {
    $blocks = $context->get_config_value( 'content_blocks', array() );
  }

  if ( ! is_array( $blocks ) || empty( $blocks ) ) {
    $blocks = get_option( 'ninjaibot_content_blocks', array() );
  }

  return is_array( $blocks ) ? $blocks : array();
}

/**
 * Return a chatbot-scoped configuration value with legacy fallback.
 *
 * @param NinjaiBot_Chatbot_Context|null $context       Chatbot context.
 * @param string                         $chatbot_key   Chatbot config key.
 * @param string                         $legacy_option Legacy option name.
 * @param mixed                          $default       Default value.
 * @return mixed
 */
function ninjaibot_get_runtime_config_value( $context, $chatbot_key, $legacy_option, $default = '' ) {
  if ( $context instanceof NinjaiBot_Chatbot_Context ) {
    $value = $context->get_config_value( $chatbot_key, null );
    if ( null !== $value && '' !== $value ) {
      return $value;
    }
  }

  return get_option( $legacy_option, $default );
}

/**
 * Resolve the configured opening messages for a chatbot.
 *
 * Single source of truth shared by the frontend runtime payload and the chat
 * endpoint: chatbot configuration first, legacy per-chatbot UI settings next,
 * global options last. Values are translated and empty entries dropped.
 *
 * @param array<string, mixed> $configuration Chatbot configuration.
 * @param array<string, mixed> $ui_settings   Chatbot UI settings.
 * @param int                  $chatbot_id    Chatbot ID (for string translation).
 * @return array<int, string>
 */
function ninjaibot_resolve_opening_messages( array $configuration, array $ui_settings, $chatbot_id = 0 ) {
  $opening_messages = isset( $configuration['opening_messages'] ) && is_array( $configuration['opening_messages'] ) ? $configuration['opening_messages'] : array();
  $translation_prefix = 'configuration_opening_message_';
  $has_ui_slots = array_key_exists( 'opening_message_1', $ui_settings ) || array_key_exists( 'opening_message_2', $ui_settings ) || array_key_exists( 'opening_message_3', $ui_settings );
  if ( empty( $opening_messages ) ) {
    $translation_prefix = 'ui_opening_message_';
    $opening_messages = array(
      isset( $ui_settings['opening_message_1'] ) ? $ui_settings['opening_message_1'] : '',
      isset( $ui_settings['opening_message_2'] ) ? $ui_settings['opening_message_2'] : '',
      isset( $ui_settings['opening_message_3'] ) ? $ui_settings['opening_message_3'] : '',
    );
  }
  if ( ! $has_ui_slots && empty( array_filter( $opening_messages, 'strlen' ) ) ) {
    $opening_messages = array(
      (string) get_option( 'custom_ai_chatbot_opening_message_1', '' ),
      (string) get_option( 'custom_ai_chatbot_opening_message_2', '' ),
      (string) get_option( 'custom_ai_chatbot_opening_message_3', '' ),
    );
  }

  $opening_messages = array_map(
    static function( $message ) {
      return is_string( $message ) ? trim( $message ) : '';
    },
    $opening_messages
  );

  // Preserve slot numbers until translation, including gaps between messages.
  $opening_messages = array_filter( $opening_messages, 'strlen' );

  $chatbot_id = absint( $chatbot_id );
  if ( $chatbot_id > 0 && function_exists( 'ninjaibot_i18n_translate_chatbot_string' ) ) {
    $translated = array();
    foreach ( $opening_messages as $index => $message ) {
      $translated[] = (string) ninjaibot_i18n_translate_chatbot_string( $chatbot_id, $translation_prefix . ( $index + 1 ), $message );
    }
    $opening_messages = $translated;
  }

  return array_values( $opening_messages );
}

/**
 * Return the opening messages configured for a chatbot context.
 *
 * @param NinjaiBot_Chatbot_Context|null $context Chatbot context.
 * @return array<int, string>
 */
function ninjaibot_get_runtime_opening_messages( $context = null ) {
  if ( ! $context instanceof NinjaiBot_Chatbot_Context ) {
    $context = ninjaibot_get_current_chatbot_context();
  }

  if ( ! $context instanceof NinjaiBot_Chatbot_Context ) {
    return ninjaibot_resolve_opening_messages( array(), array(), 0 );
  }

  return ninjaibot_runtime_opening_variants( ninjaibot_resolve_opening_messages( $context->get_configuration(), $context->get_ui_settings(), $context->get_chatbot_id() ) );
}

/**
 * Opening messages actually shown to visitors.
 *
 * Free shows the first configured message only. Rotating several openers
 * (A/B testing) is Pro: its function lives in a __premium_only file.
 *
 * @param array<int, string> $messages Resolved opening messages.
 * @return array<int, string>
 */
function ninjaibot_runtime_opening_variants( array $messages ) {
  $messages = array_values( $messages );
  if ( function_exists( 'ninjaibot_pro_opening_message_variants' ) ) {
    return ninjaibot_pro_opening_message_variants( $messages );
  }
  return array_slice( $messages, 0, 1 );
}

/**
 * Model identifiers offered in the admin dropdowns, per provider.
 *
 * Single list shared by Settings > API and the setup wizard, so a model
 * update touches one place. Verified against the providers' docs on
 * 2026-11-14 (OpenAI pricing page: GPT-6.1, GPT-4o retired 2027-01-14); saved selections outside the list are kept by the UIs.
 *
 * @return array<string, string[]>
 */
function ninjaibot_get_provider_model_options() {
  $models = array(
    'openai'    => array( 'gpt-6-luna', 'gpt-6.1-terra', 'gpt-6.1-sol', 'gpt-6-astra', 'gpt-5.6-luna', 'gpt-5.6-terra', 'gpt-5.6-sol' ),
    'mistral'   => array( 'mistral-small-latest', 'mistral-small-2603', 'mistral-large-4', 'mistral-large-latest' ),
    'anthropic' => array( 'claude-haiku-5-5', 'claude-sonnet-5-5', 'claude-opus-5-5', 'claude-fable-5-2', 'claude-sonnet-5', 'claude-opus-5', 'claude-sonnet-4-6', 'claude-opus-4-6' ),
    'grok'      => array( 'grok-4.7', 'grok-4.6', 'grok-4.3' ),
  );

  /**
   * Filter the model identifiers offered in the admin dropdowns.
   *
   * @param array<string, string[]> $models Model IDs keyed by provider slug.
   */
  return (array) apply_filters( 'ninjaibot_provider_model_options', $models );
}

/**
 * Resolve the full LLM runtime configuration for a chatbot context.
 *
 * Single source of truth for provider, provider-specific model, API key
 * (provider-named key first, generic api_key fallback) and temperature.
 *
 * @param NinjaiBot_Chatbot_Context|null $chatbot_context Chatbot context.
 * @return array{provider:string,model:string,api_key:string,temperature:float}
 */
function ninjaibot_resolve_llm_runtime_config( $chatbot_context ) {
  $provider = sanitize_key( (string) ninjaibot_get_runtime_api_value( $chatbot_context, 'provider', 'custom_ai_chatbot_provider', 'openai' ) );
  if ( ! in_array( $provider, array( 'openai', 'mistral', 'anthropic', 'grok' ), true ) ) {
    $provider = 'openai';
  }

  $model = (string) ninjaibot_get_runtime_api_value( $chatbot_context, 'model', 'custom_ai_chatbot_model', 'gpt-6-luna' );
  if ( 'openai' === $provider ) {
    $model = (string) ninjaibot_get_runtime_api_value( $chatbot_context, 'model_openai', 'custom_ai_chatbot_model_openai', $model );
  } elseif ( 'mistral' === $provider ) {
    $model = (string) ninjaibot_get_runtime_api_value( $chatbot_context, 'model_mistral', 'custom_ai_chatbot_model_mistral', 'mistral-small-latest' );
  } elseif ( 'anthropic' === $provider ) {
    $model = (string) ninjaibot_get_runtime_api_value( $chatbot_context, 'model_anthropic', 'custom_ai_chatbot_model_anthropic', 'claude-sonnet-5-5' );
  } elseif ( 'grok' === $provider ) {
    $model = (string) ninjaibot_get_runtime_api_value( $chatbot_context, 'model_grok', 'custom_ai_chatbot_model_grok', 'grok-4.7' );
  }

  $api_key_option_map = array(
    'openai'    => 'openai_api_key',
    'mistral'   => 'mistral_api_key',
    'anthropic' => 'anthropic_api_key',
    'grok'      => 'grok_api_key',
  );
  // The chatbot JSON keeps the unprefixed field name ('openai_api_key');
  // the global wp_options fallback uses the ninjaibot_-prefixed option.
  $api_key_option = isset( $api_key_option_map[ $provider ] ) ? $api_key_option_map[ $provider ] : 'openai_api_key';
  $api_key = trim( (string) ninjaibot_get_runtime_api_value( $chatbot_context, $api_key_option, 'ninjaibot_' . $api_key_option, '' ) );
  if ( '' === $api_key ) {
    $api_key = trim( (string) ninjaibot_get_runtime_api_value( $chatbot_context, 'api_key', 'ninjaibot_' . $api_key_option, '' ) );
  }

  $temperature = floatval( ninjaibot_get_runtime_config_value( $chatbot_context, 'temperature', 'custom_ai_chatbot_temperature', 0.7 ) );
  if ( $temperature < 0 || $temperature > 1 ) {
    $temperature = 0.7;
  }

  return array(
    'provider'    => $provider,
    'model'       => $model,
    'api_key'     => $api_key,
    'temperature' => $temperature,
  );
}

/**
 * Return a chatbot-scoped API value with legacy fallback.
 *
 * @param NinjaiBot_Chatbot_Context|null $context       Chatbot context.
 * @param string                         $chatbot_key   Chatbot API key.
 * @param string                         $legacy_option Legacy option name.
 * @param mixed                          $default       Default value.
 * @return mixed
 */
function ninjaibot_get_runtime_api_value( $context, $chatbot_key, $legacy_option, $default = '' ) {
  // The generic 'api_key' chatbot field deliberately has NO constant mapping:
  // constants are provider-specific and each provider's own key ('openai_api_key',
  // 'grok_api_key', ...) is always looked up first, so mapping the generic field
  // to a constant would hand one provider's secret to another.
  $secret_constant_map = array(
    'openai_api_key'              => 'NINJAIBOT_OPENAI_API_KEY',
    'mistral_api_key'             => 'NINJAIBOT_MISTRAL_API_KEY',
    'anthropic_api_key'           => 'NINJAIBOT_ANTHROPIC_API_KEY',
    'grok_api_key'                => 'NINJAIBOT_GROK_API_KEY',
    // Prefixed aliases: the $legacy_option lookup below receives the
    // ninjaibot_-prefixed wp_options name.
    'ninjaibot_openai_api_key'    => 'NINJAIBOT_OPENAI_API_KEY',
    'ninjaibot_mistral_api_key'   => 'NINJAIBOT_MISTRAL_API_KEY',
    'ninjaibot_anthropic_api_key' => 'NINJAIBOT_ANTHROPIC_API_KEY',
    'ninjaibot_grok_api_key'      => 'NINJAIBOT_GROK_API_KEY',
  );

  if ( isset( $secret_constant_map[ $chatbot_key ] ) && defined( $secret_constant_map[ $chatbot_key ] ) ) {
    $constant_value = trim( (string) constant( $secret_constant_map[ $chatbot_key ] ) );
    if ( '' !== $constant_value ) {
      return $constant_value;
    }
  }

  if ( isset( $secret_constant_map[ $legacy_option ] ) && defined( $secret_constant_map[ $legacy_option ] ) ) {
    $constant_value = trim( (string) constant( $secret_constant_map[ $legacy_option ] ) );
    if ( '' !== $constant_value ) {
      return $constant_value;
    }
  }

  if ( $context instanceof NinjaiBot_Chatbot_Context ) {
    $value = $context->get_api_value( $chatbot_key, null );
    if ( null !== $value && '' !== $value ) {
      return $value;
    }
  }

  return get_option( $legacy_option, $default );
}

/**
 * Return a translated prompt-like value with chatbot fallback.
 *
 * @param NinjaiBot_Chatbot_Context|null $context       Chatbot context.
 * @param string                         $chatbot_key   Chatbot config key.
 * @param string                         $legacy_option Legacy option name.
 * @param mixed                          $default       Default value.
 * @return mixed
 */
function ninjaibot_get_runtime_prompt_value( $context, $chatbot_key, $legacy_option, $default = '' ) {
  if ( $context instanceof NinjaiBot_Chatbot_Context ) {
    $value = $context->get_config_value( $chatbot_key, null );
    if ( null !== $value && '' !== $value ) {
      return $value;
    }
  }

  return function_exists( 'ninjaibot_i18n_get_option' )
    ? ninjaibot_i18n_get_option( $legacy_option, $default )
    : get_option( $legacy_option, $default );
}

/**
 * Get last user message from conversation array.
 *
 * @param array $conversation Conversation entries.
 * @return string
 */
function ninjaibot_get_last_user_message_from_conversation( $conversation ) {
  if ( ! is_array( $conversation ) ) {
    return '';
  }

  for ( $i = count( $conversation ) - 1; $i >= 0; $i-- ) {
    if ( isset( $conversation[ $i ]['role'] ) && 'user' === $conversation[ $i ]['role'] ) {
      return isset( $conversation[ $i ]['content'] ) ? sanitize_text_field( (string) $conversation[ $i ]['content'] ) : '';
    }
  }

  return '';
}

/**
 * Collect allowed lead collector destinations from configured content blocks.
 *
 * @return array
 */
function ninjaibot_get_allowed_lead_destinations() {
  $blocks = ninjaibot_get_runtime_content_blocks( ninjaibot_get_current_chatbot_context() );

  $emails = array();
  $webhooks = array();

  foreach ( $blocks as $block ) {
    if ( ! is_array( $block ) ) {
      continue;
    }

    if ( isset( $block['enabled'] ) && 1 !== absint( $block['enabled'] ) ) {
      continue;
    }

    $content_value = function_exists( 'ninjaibot_i18n_get_block_field' )
      ? ninjaibot_i18n_get_block_field( $block, 'content_value' )
      : ( isset( $block['content_value'] ) ? $block['content_value'] : '' );

    $content_value = (string) $content_value;
    if ( '' === $content_value ) {
      continue;
    }

    if ( preg_match_all( '/name=[\'\"]custom_admin_email[\'\"][^>]*value=[\'\"]([^\'\"]+)[\'\"]/i', $content_value, $email_matches ) ) {
      foreach ( $email_matches[1] as $email_raw ) {
        $email = sanitize_email( html_entity_decode( (string) $email_raw, ENT_QUOTES, 'UTF-8' ) );
        if ( '' !== $email && is_email( $email ) ) {
          $emails[] = strtolower( $email );
        }
      }
    }

    if ( preg_match_all( '/name=[\'\"]webhook_url[\'\"][^>]*value=[\'\"]([^\'\"]+)[\'\"]/i', $content_value, $webhook_matches ) ) {
      foreach ( $webhook_matches[1] as $webhook_raw ) {
        $webhook = esc_url_raw( html_entity_decode( (string) $webhook_raw, ENT_QUOTES, 'UTF-8' ) );
        if ( '' !== $webhook && ninjaibot_is_allowed_webhook_url( $webhook ) ) {
          $webhooks[] = $webhook;
        }
      }
    }
  }

  return array(
    'emails'   => array_values( array_unique( $emails ) ),
    'webhooks' => array_values( array_unique( $webhooks ) ),
  );
}

/**
 * Basic regex safety guard to reduce ReDoS risk for admin-defined patterns.
 *
 * @param string $pattern Raw regex pattern.
 * @return bool
 */
function ninjaibot_is_safe_regex_pattern( $pattern ) {
  $pattern = trim( (string) $pattern );
  if ( '' === $pattern ) {
    return false;
  }

  if ( strlen( $pattern ) > 180 ) {
    return false;
  }

  if ( ! preg_match( '/^(.)(.*)\\1[imsxuADSUXJ]*$/s', $pattern, $parts ) ) {
    return false;
  }

  $body = isset( $parts[2] ) ? (string) $parts[2] : '';
  if ( '' === $body ) {
    return false;
  }

  if ( preg_match( '/\\.\\*[+{]|\\.\\+[+{]/', $body ) ) {
    return false;
  }

  if ( preg_match( '/\\((?:[^()\\\\]|\\\\.)*[+*](?:[^()\\\\]|\\\\.)*\\)[+*{]/', $body ) ) {
    return false;
  }

  return true;
}

/**
 * Whether a content block type can run in this build.
 *
 * Guided flows and shortcode blocks are Pro: in the Free build they stay
 * stored (nothing is deleted) but never trigger or render.
 *
 * @param string $content_type Block content type.
 * @return bool
 */
function ninjaibot_block_type_available( $content_type ) {
  if ( 'flow' === $content_type ) {
    return function_exists( 'ninjaibot_send_flow_start_response' );
  }
  if ( 'shortcode' === $content_type ) {
    return function_exists( 'ninjaibot_pro_render_shortcode_block' );
  }
  return true;
}

/**
 * Render public block content safely.
 *
 * @param array<string, mixed> $block Block data.
 * @param string               $content_value Raw block content.
 * @return string
 */
function ninjaibot_render_public_block_content( $block, $content_value ) {
  $content_type = isset( $block['content_type'] ) ? sanitize_key( (string) $block['content_type'] ) : 'text';
  $content_value = (string) $content_value;

  // Shortcode blocks are Pro: stored but not rendered without the Pro module.
  if ( 'shortcode' === $content_type ) {
    return function_exists( 'ninjaibot_pro_render_shortcode_block' ) ? ninjaibot_pro_render_shortcode_block( $content_value ) : '';
  }

  if ( 'html' === $content_type ) {
    if ( function_exists( 'ninjaibot_sanitize_content_with_iframe' ) ) {
      return '<div class="ninjaibot-content-block">' . ninjaibot_sanitize_content_with_iframe( $content_value ) . '</div>';
    }

    return '<div class="ninjaibot-content-block">' . wp_kses_post( $content_value ) . '</div>';
  }

  // Flow blocks are handled via the guided flow mechanism; they have no displayable HTML content.
  if ( 'flow' === $content_type ) {
    return '';
  }

  return '<div class="ninjaibot-content-block">' . esc_html( $content_value ) . '</div>';
}

/**
 * Whether the Pro module is present (Freemius strips it from the Free build).
 *
 * Only for admin UI choices (upsell vs. Pro screens): runtime code checks the
 * specific Pro function or class it needs.
 *
 * @return bool
 */
function ninjaibot_has_pro() {
  return function_exists( 'ninjaibot_pro_active' );
}

/**
 * Upgrade link shown in Free upsell boxes.
 *
 * The Freemius pricing/checkout page when the SDK is loaded, otherwise the
 * public Pro landing page.
 *
 * @return string
 */
function ninjaibot_pro_upgrade_url() {
  $url = 'https://botshido.com/pro/';
  if ( function_exists( 'botshido_fs' ) ) {
    $fs = botshido_fs();
    if ( is_object( $fs ) && method_exists( $fs, 'get_upgrade_url' ) ) {
      $url = (string) $fs->get_upgrade_url();
    }
  }
  return (string) apply_filters( 'ninjaibot_pro_upgrade_url', $url );
}

/**
 * Small "Pro" badge for tab labels and option names.
 *
 * @return string HTML.
 */
function ninjaibot_pro_badge() {
  return '<span class="ninjaibot-pro-badge">' . esc_html__( 'Pro', 'botshido' ) . '</span>';
}

/**
 * Print the Free-build box that replaces a Pro screen or section.
 *
 * @param string $title       Feature name.
 * @param string $description What the feature does, one or two sentences.
 * @return void
 */
function ninjaibot_render_pro_upsell( $title, $description ) {
  ?>
  <div class="ninjaibot-pro-upsell">
    <p class="ninjaibot-pro-upsell-title"><?php echo ninjaibot_pro_badge(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper ?> <strong><?php echo esc_html( $title ); ?></strong></p>
    <p><?php echo esc_html( $description ); ?></p>
    <p><a class="button button-primary" href="<?php echo esc_url( ninjaibot_pro_upgrade_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Discover Botshido Pro', 'botshido' ); ?></a></p>
  </div>
  <?php
}
