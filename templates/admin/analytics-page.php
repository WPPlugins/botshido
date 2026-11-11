<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

include_once plugin_dir_path( __FILE__ ) . '/header.php';
$analytics_view_data = isset( $analytics_view_data ) && is_array( $analytics_view_data ) ? $analytics_view_data : array();
$analytics_defaults  = array(
  'table_exists'                => false,
  'retention_saved'             => false,
  'gdpr_consent_gating_enabled' => false,
  'chatbot_filter'              => 0,
  'retention_days'              => 180,
  'analytics_form_action'       => admin_url( 'admin.php' ),
  'table_has_chatbot_id'        => false,
  'chatbots'                    => array(),
  'date_from'                   => '',
  'date_to'                     => '',
  'event_filter'                => 'all',
  'event_options'               => array(),
  'page_contains'               => '',
  'allowed_recent_per_page'     => array( 10, 25, 50 ),
  'recent_per_page'             => 25,
  'analytics_page_url'          => admin_url( 'admin.php?page=botshido-analytics' ),
  'totals'                      => array(
    'teaser_impression'  => 0,
    'teaser_click'       => 0,
    'chat_open'          => 0,
    'first_user_message' => 0,
    'lead_submit'        => 0,
  ),
  'open_rate'                   => 0,
  'click_rate'                  => 0,
  'start_rate'                  => 0,
  'lead_rate'                   => 0,
  'winner_variant_id'           => '',
  'winner_min_impressions'      => 20,
  'winner_rate'                 => -1,
  'opening_text_map'            => array( 1 => '', 2 => '', 3 => '' ),
  'active_opening_metrics'      => array(),
  'by_variant'                  => array(),
  'by_page'                     => array(),
  'recent_page'                 => 1,
  'recent_total'                => 0,
  'recent_total_pages'          => 1,
  'recent_events'               => array(),
);
$analytics_view_data          = wp_parse_args( $analytics_view_data, $analytics_defaults );
$table_exists                 = $analytics_view_data['table_exists'];
$retention_saved              = $analytics_view_data['retention_saved'];
$gdpr_consent_gating_enabled  = $analytics_view_data['gdpr_consent_gating_enabled'];
$chatbot_filter               = $analytics_view_data['chatbot_filter'];
$retention_days               = $analytics_view_data['retention_days'];
$analytics_form_action        = $analytics_view_data['analytics_form_action'];
$table_has_chatbot_id         = $analytics_view_data['table_has_chatbot_id'];
$chatbots                     = $analytics_view_data['chatbots'];
$date_from                    = $analytics_view_data['date_from'];
$date_to                      = $analytics_view_data['date_to'];
$event_filter                 = $analytics_view_data['event_filter'];
$event_options                = $analytics_view_data['event_options'];
$page_contains                = $analytics_view_data['page_contains'];
$allowed_recent_per_page      = $analytics_view_data['allowed_recent_per_page'];
$recent_per_page              = $analytics_view_data['recent_per_page'];
$analytics_page_url           = $analytics_view_data['analytics_page_url'];
$totals                       = $analytics_view_data['totals'];
$open_rate                    = $analytics_view_data['open_rate'];
$click_rate                   = $analytics_view_data['click_rate'];
$start_rate                   = $analytics_view_data['start_rate'];
$lead_rate                    = $analytics_view_data['lead_rate'];
$winner_variant_id            = $analytics_view_data['winner_variant_id'];
$winner_min_impressions       = $analytics_view_data['winner_min_impressions'];
$winner_rate                  = $analytics_view_data['winner_rate'];
$opening_text_map             = $analytics_view_data['opening_text_map'];
$active_opening_metrics       = $analytics_view_data['active_opening_metrics'];
$by_variant                   = $analytics_view_data['by_variant'];
$by_page                      = $analytics_view_data['by_page'];
$recent_page                  = $analytics_view_data['recent_page'];
$recent_total                 = $analytics_view_data['recent_total'];
$recent_total_pages           = $analytics_view_data['recent_total_pages'];
$recent_events                = $analytics_view_data['recent_events'];
$resolve_opener_text          = array( $this, 'resolve_analytics_opener_text' );
?>

<div class="wrap">
  <h1><?php esc_html_e( 'Botshido - Analytics', 'botshido' ); ?></h1>

  <?php if ( ! $table_exists ) : ?>
    <div class="notice notice-warning"><p><?php esc_html_e( 'Analytics table not found yet. Open the chatbot once to initialize events.', 'botshido' ); ?></p></div>
  <?php endif; ?>

  <?php if ( $retention_saved ) : ?>
    <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Analytics retention saved.', 'botshido' ); ?></p></div>
  <?php endif; ?>

  <?php if ( $gdpr_consent_gating_enabled ) : ?>
    <div class="notice notice-info"><p><?php esc_html_e( 'GDPR consent gating is active: analytics events are tracked only after consent is accepted.', 'botshido' ); ?></p></div>
  <?php endif; ?>

  <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin: 16px 0; display:flex; gap:10px; align-items:flex-end; flex-wrap:wrap;">
    <?php wp_nonce_field( 'ninjaibot_save_analytics_retention', 'ninjaibot_analytics_retention_nonce' ); ?>
    <input type="hidden" name="action" value="ninjaibot_save_analytics_retention" />
    <input type="hidden" name="chatbot_id" value="<?php echo esc_attr( (string) $chatbot_filter ); ?>" />

    <label>
      <span style="display:block; margin-bottom:4px;"><?php esc_html_e( 'Analytics retention (days)', 'botshido' ); ?></span>
      <input type="number" name="analytics_retention_days" min="7" max="3650" step="1" value="<?php echo esc_attr( (string) $retention_days ); ?>" />
    </label>

    <button type="submit" class="button"><?php esc_html_e( 'Save retention', 'botshido' ); ?></button>
    <p class="description" style="flex-basis:100%;"><?php esc_html_e( 'Analytics events older than this are deleted automatically, for all chatbots (7 to 3650 days).', 'botshido' ); ?></p>
  </form>

  <form method="get" action="<?php echo esc_url( $analytics_form_action ); ?>" style="margin: 16px 0; display:flex; gap:10px; align-items:flex-end; flex-wrap:wrap;">
    <input type="hidden" name="page" value="ninjaibot-analytics" />

    <?php if ( $table_has_chatbot_id && ! empty( $chatbots ) ) : ?>
      <label>
        <span style="display:block; margin-bottom:4px;"><?php esc_html_e( 'Chatbot', 'botshido' ); ?></span>
        <select name="chatbot_id">
          <option value="0"><?php esc_html_e( 'All chatbots', 'botshido' ); ?></option>
          <?php foreach ( $chatbots as $chatbot_row ) : ?>
            <?php
            $chatbot_row_id = 0;
            $chatbot_row_name = '';

            if ( is_array( $chatbot_row ) ) {
              $chatbot_row_id   = isset( $chatbot_row['id'] ) ? (int) $chatbot_row['id'] : 0;
              $chatbot_row_name = isset( $chatbot_row['name'] ) ? (string) $chatbot_row['name'] : '';
            } elseif ( is_object( $chatbot_row ) ) {
              if ( method_exists( $chatbot_row, 'get_id' ) ) {
                $chatbot_row_id = (int) $chatbot_row->get_id();
              } elseif ( isset( $chatbot_row->id ) ) {
                $chatbot_row_id = (int) $chatbot_row->id;
              }

              if ( method_exists( $chatbot_row, 'get_name' ) ) {
                $chatbot_row_name = (string) $chatbot_row->get_name();
              } elseif ( isset( $chatbot_row->name ) ) {
                $chatbot_row_name = (string) $chatbot_row->name;
              }
            }
            ?>
            <option value="<?php echo esc_attr( (string) $chatbot_row_id ); ?>" <?php selected( $chatbot_filter, $chatbot_row_id ); ?>><?php echo esc_html( sprintf( '#%d - %s', $chatbot_row_id, $chatbot_row_name ) ); ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    <?php endif; ?>

    <label>
      <span style="display:block; margin-bottom:4px;"><?php esc_html_e( 'From', 'botshido' ); ?></span>
      <input type="date" name="date_from" value="<?php echo esc_attr( $date_from ); ?>" />
    </label>

    <label>
      <span style="display:block; margin-bottom:4px;"><?php esc_html_e( 'To', 'botshido' ); ?></span>
      <input type="date" name="date_to" value="<?php echo esc_attr( $date_to ); ?>" />
    </label>

    <label>
      <span style="display:block; margin-bottom:4px;"><?php esc_html_e( 'Event', 'botshido' ); ?></span>
      <select name="event_filter">
        <?php foreach ( $event_options as $event_key => $event_label ) : ?>
          <option value="<?php echo esc_attr( $event_key ); ?>" <?php selected( $event_filter, $event_key ); ?>>
            <?php echo esc_html( $event_label ); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>

    <label style="min-width:260px;">
      <span style="display:block; margin-bottom:4px;"><?php esc_html_e( 'Page URL contains', 'botshido' ); ?></span>
      <input type="text" name="page_contains" value="<?php echo esc_attr( $page_contains ); ?>" placeholder="/pricing" style="width:100%;" />
    </label>

    <label>
      <span style="display:block; margin-bottom:4px;"><?php esc_html_e( 'Recent events per page', 'botshido' ); ?></span>
      <select name="recent_per_page">
        <?php foreach ( $allowed_recent_per_page as $per_page ) : ?>
          <option value="<?php echo esc_attr( (string) $per_page ); ?>" <?php selected( $recent_per_page, $per_page ); ?>><?php echo esc_html( (string) $per_page ); ?></option>
        <?php endforeach; ?>
      </select>
    </label>

    <button type="submit" class="button button-primary"><?php esc_html_e( 'Apply filters', 'botshido' ); ?></button>
    <a class="button" href="<?php echo esc_url( $analytics_page_url ); ?>"><?php esc_html_e( 'Reset', 'botshido' ); ?></a>
  </form>

  <?php
  if ( file_exists( __DIR__ . '/partials/analytics-csv__premium_only.php' ) ) {
    include __DIR__ . '/partials/analytics-csv__premium_only.php';
  }
  ?>

  <h2><?php esc_html_e( 'Global Metrics', 'botshido' ); ?></h2>
  <p class="description"><?php esc_html_e( 'Counts are raw events. Rates are computed on visitor sessions: for example, the open rate is the share of sessions that saw the teaser and then opened the chat.', 'botshido' ); ?></p>
  <table class="widefat striped" style="max-width:900px; margin-bottom: 20px;">
    <tbody>
      <tr><th><?php esc_html_e( 'Teaser Impressions', 'botshido' ); ?></th><td><?php echo esc_html( (string) $totals['teaser_impression'] ); ?></td></tr>
      <tr><th><?php esc_html_e( 'Teaser Clicks', 'botshido' ); ?></th><td><?php echo esc_html( (string) $totals['teaser_click'] ); ?></td></tr>
      <tr><th><?php esc_html_e( 'Chat Opens', 'botshido' ); ?></th><td><?php echo esc_html( (string) $totals['chat_open'] ); ?></td></tr>
      <tr><th><?php esc_html_e( 'Conversations Started', 'botshido' ); ?></th><td><?php echo esc_html( (string) $totals['first_user_message'] ); ?></td></tr>
      <?php if ( ninjaibot_has_pro() ) : ?>
      <tr><th><?php esc_html_e( 'Lead Submissions', 'botshido' ); ?></th><td><?php echo esc_html( (string) $totals['lead_submit'] ); ?></td></tr>
      <?php endif; ?>
      <tr><th><?php esc_html_e( 'Open Rate', 'botshido' ); ?></th><td><?php echo esc_html( number_format_i18n( $open_rate, 2 ) . '%' ); ?></td></tr>
      <tr><th><?php esc_html_e( 'Teaser CTR', 'botshido' ); ?></th><td><?php echo esc_html( number_format_i18n( $click_rate, 2 ) . '%' ); ?></td></tr>
      <tr><th><?php esc_html_e( 'Start Rate (Open -> First Message)', 'botshido' ); ?></th><td><?php echo esc_html( number_format_i18n( $start_rate, 2 ) . '%' ); ?></td></tr>
      <?php if ( ninjaibot_has_pro() ) : ?>
      <tr><th><?php esc_html_e( 'Lead Rate (Open -> Lead)', 'botshido' ); ?></th><td><?php echo esc_html( number_format_i18n( $lead_rate, 2 ) . '%' ); ?></td></tr>
      <?php endif; ?>
    </tbody>
  </table>

  <?php if ( file_exists( __DIR__ . '/partials/analytics-openers__premium_only.php' ) ) : ?>
    <?php include __DIR__ . '/partials/analytics-openers__premium_only.php'; ?>
  <?php else : ?>
    <?php ninjaibot_render_pro_upsell( __( 'A/B test and CSV export', 'botshido' ), __( 'Compare up to three opening messages to see which one gets more chats and leads, and export the filtered events to CSV.', 'botshido' ) ); ?>
  <?php endif; ?>

  <h2><?php esc_html_e( 'Top Pages', 'botshido' ); ?></h2>
  <table class="widefat striped" style="max-width:1200px; margin-bottom: 20px;">
    <thead>
      <tr>
        <th><?php esc_html_e( 'Page', 'botshido' ); ?></th>
        <th><?php esc_html_e( 'Events', 'botshido' ); ?></th>
        <th><?php esc_html_e( 'Opens', 'botshido' ); ?></th>
        <th><?php esc_html_e( 'Leads', 'botshido' ); ?></th>
      </tr>
    </thead>
    <tbody>
      <?php if ( empty( $by_page ) ) : ?>
        <tr><td colspan="4"><?php esc_html_e( 'No page data yet.', 'botshido' ); ?></td></tr>
      <?php else : ?>
        <?php foreach ( $by_page as $row ) : ?>
          <tr>
            <td style="word-break: break-all;"><?php echo esc_html( (string) $row['page_label'] ); ?></td>
            <td><?php echo esc_html( (string) (int) $row['events_count'] ); ?></td>
            <td><?php echo esc_html( (string) (int) $row['opens'] ); ?></td>
            <td><?php echo esc_html( (string) (int) $row['leads'] ); ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <h2><?php esc_html_e( 'Recent Events', 'botshido' ); ?></h2>
  <?php
  $recent_query_args = array(
    'page' => 'botshido-analytics',
    'date_from' => $date_from,
    'date_to' => $date_to,
    'event_filter' => $event_filter,
    'page_contains' => $page_contains,
    'recent_per_page' => $recent_per_page,
    'chatbot_id' => $chatbot_filter,
  );
  $recent_query_args = array_filter(
    $recent_query_args,
    static function( $val ) {
      return '' !== (string) $val;
    }
  );
  $shown_from = $recent_total > 0 ? ( ( ( $recent_page - 1 ) * $recent_per_page ) + 1 ) : 0;
  $shown_to = min( $recent_total, $recent_page * $recent_per_page );
  ?>
  <p>
    <?php
    echo esc_html(
      sprintf(
        /* translators: 1: first event number, 2: last event number, 3: total number of events. */ __( 'Showing %1$d-%2$d of %3$d events.', 'botshido' ),
        $shown_from,
        $shown_to,
        $recent_total
      )
    );
    ?>
  </p>

  <?php if ( $recent_total_pages > 1 ) : ?>
    <p style="display:flex; gap:8px; align-items:center; margin: 8px 0 12px;">
      <?php if ( $recent_page > 1 ) : ?>
        <a class="button" href="<?php echo esc_url( add_query_arg( array_merge( $recent_query_args, array( 'recent_page' => $recent_page - 1 ) ), $analytics_form_action ) ); ?>">&larr; <?php esc_html_e( 'Previous', 'botshido' ); ?></a>
      <?php endif; ?>
      <span><?php echo esc_html( sprintf( /* translators: 1: current page number, 2: total number of pages. */ __( 'Page %1$d of %2$d', 'botshido' ), $recent_page, $recent_total_pages ) ); ?></span>
      <?php if ( $recent_page < $recent_total_pages ) : ?>
        <a class="button" href="<?php echo esc_url( add_query_arg( array_merge( $recent_query_args, array( 'recent_page' => $recent_page + 1 ) ), $analytics_form_action ) ); ?>"><?php esc_html_e( 'Next', 'botshido' ); ?> &rarr;</a>
      <?php endif; ?>
    </p>
  <?php endif; ?>
  <table class="widefat striped" style="max-width:1200px;">
    <thead>
      <tr>
        <th><?php esc_html_e( 'Time', 'botshido' ); ?></th>
        <th><?php esc_html_e( 'Event', 'botshido' ); ?></th>
        <th><?php esc_html_e( 'Variant', 'botshido' ); ?></th>
        <th><?php esc_html_e( 'Opener text', 'botshido' ); ?></th>
        <th><?php esc_html_e( 'Session ID', 'botshido' ); ?></th>
        <th><?php esc_html_e( 'Page URL', 'botshido' ); ?></th>
      </tr>
    </thead>
    <tbody>
      <?php if ( empty( $recent_events ) ) : ?>
        <tr><td colspan="6"><?php esc_html_e( 'No events found for current filters.', 'botshido' ); ?></td></tr>
      <?php else : ?>
        <?php foreach ( $recent_events as $row ) : ?>
          <?php
          $row_text = call_user_func(
            $resolve_opener_text,
            isset( $row['opener_text'] ) ? (string) $row['opener_text'] : '',
            isset( $row['opener_slot'] ) ? (int) $row['opener_slot'] : 0,
            isset( $row['variant'] ) ? (string) $row['variant'] : '',
            $opening_text_map
          );
          ?>
          <tr>
            <td><?php echo esc_html( (string) $row['created_at'] ); ?></td>
            <td><?php echo esc_html( (string) $row['event_name'] ); ?></td>
            <td><code><?php echo esc_html( (string) $row['variant'] ); ?></code></td>
            <td><?php echo esc_html( $row_text ); ?></td>
            <td><?php echo esc_html( (string) $row['session_id'] ); ?></td>
            <td style="word-break: break-all;"><?php echo esc_html( (string) $row['page_url'] ); ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <?php if ( $recent_total_pages > 1 ) : ?>
    <p style="display:flex; gap:8px; align-items:center; margin: 12px 0 0;">
      <?php if ( $recent_page > 1 ) : ?>
        <a class="button" href="<?php echo esc_url( add_query_arg( array_merge( $recent_query_args, array( 'recent_page' => $recent_page - 1 ) ), $analytics_form_action ) ); ?>">&larr; <?php esc_html_e( 'Previous', 'botshido' ); ?></a>
      <?php endif; ?>
      <span><?php echo esc_html( sprintf( /* translators: 1: current page number, 2: total number of pages. */ __( 'Page %1$d of %2$d', 'botshido' ), $recent_page, $recent_total_pages ) ); ?></span>
      <?php if ( $recent_page < $recent_total_pages ) : ?>
        <a class="button" href="<?php echo esc_url( add_query_arg( array_merge( $recent_query_args, array( 'recent_page' => $recent_page + 1 ) ), $analytics_form_action ) ); ?>"><?php esc_html_e( 'Next', 'botshido' ); ?> &rarr;</a>
      <?php endif; ?>
    </p>
  <?php endif; ?>
</div>

<?php include_once plugin_dir_path( __FILE__ ) . '/footer.php'; ?>

