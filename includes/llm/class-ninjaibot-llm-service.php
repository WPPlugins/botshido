<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

class NinjaiBot_LLM_Service {

  /**
   * Provider map.
   *
   * @var array
   */
  private $providers = array();

  /** @var float|null Deadline for interactive chat requests only. */
  private static $request_deadline = null;

  public static function start_request_budget() {
    self::$request_deadline = microtime( true ) + 120;
  }

  /**
   * POST a JSON body to an LLM endpoint with an enforced timeout.
   *
   * Centralizes the HTTP plumbing shared by every provider: JSON encoding,
   * timeout resolution, and a max-priority http_request_args filter so the
   * timeout cannot be reduced by other plugins.
   *
   * @param string $url             Endpoint URL.
   * @param array  $headers         Extra request headers (Content-Type is added).
   * @param array  $body            Request body (will be JSON-encoded).
   * @param string $context         Context label passed to the timeout filter (e.g. 'openai', 'embedding').
   * @param int    $default_timeout Default timeout in seconds before filtering.
   * @return array|WP_Error wp_remote_post() result.
   */
  public static function remote_post_json( $url, array $headers, array $body, $context = '', $default_timeout = 45 ) {
    /**
     * Filter the LLM request timeout in seconds.
     *
     * @param int    $timeout Timeout in seconds.
     * @param string $context Request context ('openai', 'mistral', 'anthropic', 'embedding').
     * @param string $url     Endpoint URL.
     */
    $timeout = (int) apply_filters( 'ninjaibot_llm_request_timeout', (int) $default_timeout, $context, $url );
    $timeout = max( 5, min( 120, $timeout ) );
    if ( null !== self::$request_deadline ) {
      $remaining = self::$request_deadline - microtime( true );
      if ( $remaining < 1 ) {
        return new WP_Error( 'ninjaibot_request_timeout', __( 'The AI assistant took too long to respond. Please try again.', 'botshido' ) );
      }
      $timeout = min( $timeout, $remaining );
    }

    $args = array(
      'headers' => array_merge( array( 'Content-Type' => 'application/json' ), $headers ),
      'body'    => wp_json_encode( $body ),
      'timeout' => $timeout,
    );

    // Enforce the timeout even if another plugin lowers it via http_request_args.
    $timeout_filter = function ( $req_args, $request_url ) use ( $timeout, $url ) {
      if ( $request_url === $url ) {
        $req_args['timeout'] = $timeout;
      }
      return $req_args;
    };
    add_filter( 'http_request_args', $timeout_filter, PHP_INT_MAX, 2 );
    try {
      return wp_remote_post( $url, $args );
    } finally {
      remove_filter( 'http_request_args', $timeout_filter, PHP_INT_MAX );
    }
  }

  /**
   * Resolve the output token cap for a chat completion request.
   *
   * @param string $provider_slug Provider slug.
   * @param string $model         Model id.
   * @return int
   */
  public static function get_max_tokens( $provider_slug, $model ) {
    /**
     * Filter the maximum output tokens requested from the LLM.
     *
     * @param int    $max_tokens    Token cap. Default 4096.
     * @param string $provider_slug Provider slug.
     * @param string $model         Model id.
     */
    $max_tokens = (int) apply_filters( 'ninjaibot_llm_max_tokens', 4096, $provider_slug, $model );

    return max( 1, $max_tokens );
  }

  /**
   * Daily global circuit breaker for chat completions.
   *
   * The per-IP rate limiter cannot stop distributed abuse (IPv6 pools,
   * botnets): every new address gets a fresh bucket while each request still
   * spends provider credits. This counter caps total chat requests per UTC
   * day, site-wide. Change the cap via the `ninjaibot_llm_daily_budget`
   * option or filter; 0 disables the breaker.
   *
   * @return bool True when today's budget is exhausted.
   */
  public static function daily_budget_exceeded() {
    $budget = (int) apply_filters( 'ninjaibot_llm_daily_budget', (int) get_option( 'ninjaibot_llm_daily_budget', 5000 ) );
    if ( $budget <= 0 ) {
      return false;
    }

    global $wpdb;
    $slug = 'ninjaibot_rl_llm_global_' . gmdate( 'Ymd' );

    // Same atomic increment as ninjaibot_is_rate_limited(); the *_exp marker
    // (next UTC midnight) lets the daily cleanup sweep drop past days' rows.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic daily counter: update_option() would lose increments under concurrent requests.
    $wpdb->query(
      $wpdb->prepare(
        "INSERT INTO {$wpdb->options} (option_name, option_value, autoload)
         VALUES (%s, 1, 'no')
         ON DUPLICATE KEY UPDATE option_value = option_value + 1",
        $slug
      )
    );
    if ( false === get_option( $slug . '_exp', false ) ) {
      add_option( $slug . '_exp', (string) ( ( (int) floor( time() / DAY_IN_SECONDS ) + 1 ) * DAY_IN_SECONDS ), '', 'no' );
    }

    wp_cache_delete( $slug, 'options' );
    $count = (int) get_option( $slug, 0 );

    if ( $count === $budget + 1 ) {
      ninjaibot_debug_log( 'daily LLM request budget (' . $budget . ') exhausted; chat requests are rejected until midnight UTC. Raise the ninjaibot_llm_daily_budget option/filter if this is legitimate traffic.' );
    }

    self::maybe_send_budget_alert( $count, $budget );

    return $count > $budget;
  }

  /**
   * Today's counted AI requests (site-wide), for the settings screen.
   *
   * @return int
   */
  public static function get_daily_request_count() {
    $slug = 'ninjaibot_rl_llm_global_' . gmdate( 'Ymd' );
    wp_cache_delete( $slug, 'options' );

    return (int) get_option( $slug, 0 );
  }

  /**
   * Email the administrator once a day when usage reaches 80% and 100%.
   *
   * Each level is claimed with an atomic INSERT IGNORE flag (ninjaibot_rl_
   * prefix + _exp marker, so the daily sweep removes it), so concurrent
   * requests send one email per level and day, also when the cap is changed
   * during the day.
   *
   * @param int $count  Requests counted today, including the current one.
   * @param int $budget Daily cap.
   * @return void
   */
  private static function maybe_send_budget_alert( $count, $budget ) {
    if ( $budget <= 0 || ! (int) get_option( 'ninjaibot_budget_alerts_enabled', 1 ) ) {
      return;
    }

    if ( $count > $budget ) {
      $level = 100;
    } elseif ( $count >= (int) ceil( $budget * 0.8 ) ) {
      $level = 80;
    } else {
      return;
    }

    global $wpdb;
    $flag    = 'ninjaibot_rl_budget_alert_' . $level . '_' . gmdate( 'Ymd' );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Budget alert: INSERT IGNORE claims the flag atomically so only one request sends the email.
    $claimed = $wpdb->query(
      $wpdb->prepare(
        "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'no')",
        $flag
      )
    );
    if ( 1 !== (int) $claimed ) {
      return;
    }
    add_option( $flag . '_exp', (string) ( ( (int) floor( time() / DAY_IN_SECONDS ) + 1 ) * DAY_IN_SECONDS ), '', 'no' );

    $recipient = (string) apply_filters( 'ninjaibot_budget_alert_recipient', (string) get_option( 'admin_email' ) );
    if ( '' === $recipient || ! is_email( $recipient ) ) {
      return;
    }

    $site     = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
    $settings = admin_url( 'admin.php?page=botshido' );

    if ( 100 === $level ) {
      /* translators: %s: site name. */
      $subject = sprintf( __( '[%s] Botshido: daily AI limit reached', 'botshido' ), $site );
      $body    = sprintf(
        /* translators: 1: daily request limit, 2: settings URL. */
        __( "The chatbot has used all %1\$d AI requests allowed today. Until midnight UTC visitors see the \"limit reached\" message, the quick answers linked to content blocks and the contact options; the AI is not called.\n\nIf this is legitimate traffic, raise the daily limit in Settings → API: %2\$s\n\nIf you did not expect this traffic, check the conversations and consider lowering the per-visitor limits. Also set a spending limit in your AI provider's account: it is the only cap that covers every use of your API key.", 'botshido' ),
        $budget,
        $settings
      );
    } else {
      /* translators: %s: site name. */
      $subject = sprintf( __( '[%s] Botshido: 80%% of the daily AI limit used', 'botshido' ), $site );
      $body    = sprintf(
        /* translators: 1: requests used today, 2: daily request limit, 3: settings URL. */
        __( "The chatbot has used %1\$d of the %2\$d AI requests allowed today. When the limit is reached the AI stops answering until midnight UTC.\n\nYou can change the daily limit and the per-visitor limits in Settings → API: %3\$s", 'botshido' ),
        $count,
        $budget,
        $settings
      );
    }

    wp_mail( $recipient, $subject, $body );
  }

  /**
   * Read-only check of the daily breaker, without counting a request.
   *
   * Used before paid pre-steps (query embeddings for KB retrieval) so an
   * exhausted budget also stops those calls; send_chat() still does the
   * counting check.
   *
   * @return bool True when today's budget is already exhausted.
   */
  public static function daily_budget_is_exhausted() {
    $budget = (int) apply_filters( 'ninjaibot_llm_daily_budget', (int) get_option( 'ninjaibot_llm_daily_budget', 5000 ) );
    if ( $budget <= 0 ) {
      return false;
    }

    $slug = 'ninjaibot_rl_llm_global_' . gmdate( 'Ymd' );
    wp_cache_delete( $slug, 'options' );

    return (int) get_option( $slug, 0 ) >= $budget;
  }

  /** Normalize provider-specific errors; never log credentials or prompt content. */
  public static function provider_http_error( $provider, $status, $body, $api_key = '' ) {
    $detail = '';
    if ( is_array( $body ) ) {
      $candidates = array( $body['error']['message'] ?? null, $body['message'] ?? null, $body['detail'] ?? null );
      foreach ( $candidates as $candidate ) {
        if ( is_string( $candidate ) && '' !== trim( $candidate ) ) { $detail = $candidate; break; }
        if ( is_array( $candidate ) ) {
          $parts = array();
          foreach ( $candidate as $entry ) {
            if ( is_array( $entry ) && isset( $entry['msg'] ) && is_string( $entry['msg'] ) ) { $parts[] = $entry['msg']; }
          }
          if ( $parts ) { $detail = implode( '; ', $parts ); break; }
        }
      }
    }
    if ( '' !== $api_key ) { $detail = str_replace( $api_key, '[redacted]', $detail ); }
    $detail = preg_replace( '/(?:Bearer\s+\S+|sk-[a-zA-Z0-9_-]+)/i', '[redacted]', $detail );
    $detail = ninjaibot_truncate_message( sanitize_text_field( $detail ), 500 );
    $message = sprintf( /* translators: 1: provider name, 2: HTTP status code. */ __( '%1$s request failed (HTTP %2$d).', 'botshido' ), ucfirst( $provider ), $status );
    if ( 401 === $status || 403 === $status ) {
      $message .= ' ' . __( 'Check the API key and its permissions.', 'botshido' );
    } elseif ( 404 === $status ) {
      $message .= ' ' . __( 'Check that the selected model is available to your account.', 'botshido' );
    } elseif ( 429 === $status ) {
      $message .= ' ' . __( 'The provider rate limit or quota was reached. Check your account limits and billing.', 'botshido' );
    }
    if ( current_user_can( 'manage_options' ) && '' !== $detail ) { $message .= ' ' . $detail; }
    // The public chat endpoint already replaces this message for visitors.
    return new WP_Error( 'ninjaibot_provider_http_error', $message, array( 'status' => $status, 'provider' => $provider ) );
  }

  public function __construct() {
    $openai = new NinjaiBot_OpenAI_Provider();
    $this->providers[ $openai->get_slug() ] = $openai;
    $mistral = new NinjaiBot_Mistral_Provider();
    $this->providers[ $mistral->get_slug() ] = $mistral;
    $anthropic = new NinjaiBot_Anthropic_Provider();
    $this->providers[ $anthropic->get_slug() ] = $anthropic;
    $grok = new NinjaiBot_Grok_Provider();
    $this->providers[ $grok->get_slug() ] = $grok;
  }

  /**
   * Send a chat request using selected provider and return normalized data.
   *
   * @param array $payload Request payload.
   * @param array $config  Runtime config.
   * @return array|WP_Error
   */
  public function send_chat( $payload, $config ) {
    $provider_slug = isset( $payload['provider'] ) ? sanitize_text_field( $payload['provider'] ) : 'openai';

    if ( ! isset( $this->providers[ $provider_slug ] ) ) {
      return new WP_Error( 'ninjaibot_provider_not_supported', __( 'The selected LLM provider is not supported yet.', 'botshido' ) );
    }

    if ( self::daily_budget_exceeded() ) {
      return new WP_Error( 'ninjaibot_llm_budget_exceeded', __( 'The AI assistant is temporarily unavailable.', 'botshido' ) );
    }

    $provider          = $this->providers[ $provider_slug ];
    $provider_response = $provider->send_chat( $payload, $config );

    if ( is_wp_error( $provider_response ) ) {
      return $provider_response;
    }

    $allowed_intents = isset( $payload['intent_list'] ) && is_array( $payload['intent_list'] )
      ? $payload['intent_list']
      : array();

    return NinjaiBot_LLM_Response_Normalizer::normalize( $provider_slug, $provider_response, $allowed_intents );
  }
}
