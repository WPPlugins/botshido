<?php
/**
 * Discreet request for a WordPress.org review (Free plugin only).
 *
 * Designed around the WordPress.org plugin guidelines (11: no admin hijacking; 9: no incentives
 * or pressure for reviews):
 * - shown only on Botshido's own admin screens, never site-wide;
 * - only after real use (days since first seen and number of conversations);
 * - dismissible for good, per user, plus a snooze;
 * - no incentive, no locked feature, no filtering by satisfaction, no star rating requested.
 *
 * @package Botshido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NinjaiBot_Review_Notice {

	const USER_META          = 'ninjaibot_review_notice';
	const OPTION_FIRST_SEEN  = 'ninjaibot_review_first_seen';
	const TRANSIENT_COUNT    = 'ninjaibot_review_conv_count';
	const MIN_DAYS           = 14;
	const MIN_CONVERSATIONS  = 10;
	const SNOOZE_DAYS        = 30;
	const REVIEW_URL         = 'https://wordpress.org/support/plugin/botshido/reviews/#new-post';
	const SUPPORT_URL        = 'https://wordpress.org/support/plugin/botshido/';

	/**
	 * Botshido screens where the notice may appear (the setup wizard and the test page are left alone).
	 *
	 * @var string[]
	 */
	protected $pages = array(
		'botshido',
		'botshido-sources',
		'botshido-appearance',
		'botshido-content-blocks',
		'botshido-conversation',
		'botshido-analytics',
		'botshido-chatbots',
	);

	/**
	 * Pure decision: should the notice be shown?
	 *
	 * @param int          $now           Current Unix time.
	 * @param int          $first_seen    Unix time the plugin was first seen in the admin (0 = unknown).
	 * @param int          $conversations Number of stored conversations.
	 * @param array|string $state         This user's saved choice (status/until).
	 * @param bool         $is_pro        Whether the Pro version is active.
	 * @return bool
	 */
	public function should_show( $now, $first_seen, $conversations, $state, $is_pro ) {
		if ( $is_pro || $first_seen <= 0 ) {
			return false;
		}
		if ( $now - $first_seen < self::MIN_DAYS * DAY_IN_SECONDS ) {
			return false;
		}
		if ( $conversations < self::MIN_CONVERSATIONS ) {
			return false;
		}
		if ( is_array( $state ) && ! empty( $state['status'] ) ) {
			if ( in_array( $state['status'], array( 'never', 'reviewed' ), true ) ) {
				return false;
			}
			if ( 'later' === $state['status'] && isset( $state['until'] ) && $now < (int) $state['until'] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Number of stored conversations, cached for a few hours.
	 *
	 * @return int
	 */
	protected function count_conversations() {
		$cached = get_transient( self::TRANSIENT_COUNT );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		global $wpdb;
		$table = $wpdb->prefix . 'ninjaibot_conversations';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name built from $wpdb->prefix, no user input.
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		set_transient( self::TRANSIENT_COUNT, $count, 6 * HOUR_IN_SECONDS );
		return $count;
	}

	/**
	 * Record, once, when an administrator first loaded the admin with this version.
	 *
	 * The review request counts its waiting period from this date. It does not depend on any
	 * request input and it is written a single time, outside of the notice rendering.
	 *
	 * @return void
	 */
	public function record_first_seen() {
		if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( (int) get_option( self::OPTION_FIRST_SEEN, 0 ) <= 0 ) {
			add_option( self::OPTION_FIRST_SEEN, time(), '', 'no' );
		}
	}

	/**
	 * Print the notice on Botshido screens when the conditions are met.
	 *
	 * @return void
	 */
	public function maybe_render() {
		if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'ninjaibot_has_pro' ) || ninjaibot_has_pro() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( ! in_array( $page, $this->pages, true ) ) {
			return;
		}

		$first_seen = (int) get_option( self::OPTION_FIRST_SEEN, 0 );
		if ( $first_seen <= 0 ) {
			// The first-seen date is recorded on admin_init (record_first_seen); nothing to show yet.
			return;
		}

		$state = get_user_meta( get_current_user_id(), self::USER_META, true );
		if ( ! $this->should_show( time(), $first_seen, $this->count_conversations(), $state, false ) ) {
			return;
		}

		$count  = $this->count_conversations();
		$action = admin_url( 'admin-post.php' );
		$link   = function ( $choice ) use ( $action ) {
			return wp_nonce_url( add_query_arg( array( 'action' => 'ninjaibot_review_notice', 'choice' => $choice ), $action ), 'ninjaibot_review_notice' );
		};
		?>
		<div class="notice notice-info ninjaibot-review-notice">
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: number of conversations */
						__( 'Botshido has handled %s conversations on this site. If it is useful to you, a review on WordPress.org helps other site owners find it. If something does not work as expected, the support forum is the best place to tell us.', 'botshido' ),
						number_format_i18n( $count )
					)
				);
				?>
			</p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( $link( 'reviewed' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Leave a review', 'botshido' ); ?></a>
				<a class="button" href="<?php echo esc_url( $link( 'later' ) ); ?>"><?php esc_html_e( 'Maybe later', 'botshido' ); ?></a>
				<a class="button" href="<?php echo esc_url( self::SUPPORT_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Support forum', 'botshido' ); ?></a>
				<a class="button-link" href="<?php echo esc_url( $link( 'never' ) ); ?>"><?php esc_html_e( 'Do not ask again', 'botshido' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Save the user's choice, then continue to the review page or back to the admin.
	 *
	 * @return void
	 */
	public function handle_choice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'botshido' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'ninjaibot_review_notice' );

		$choice = isset( $_GET['choice'] ) ? sanitize_key( wp_unslash( $_GET['choice'] ) ) : '';
		if ( ! in_array( $choice, array( 'reviewed', 'later', 'never' ), true ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=botshido' ) );
			exit;
		}

		$state = array( 'status' => $choice );
		if ( 'later' === $choice ) {
			$state['until'] = time() + self::SNOOZE_DAYS * DAY_IN_SECONDS;
		}
		update_user_meta( get_current_user_id(), self::USER_META, $state );

		if ( 'reviewed' === $choice ) {
			// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- fixed wordpress.org URL, opened by an administrator's click.
			wp_redirect( self::REVIEW_URL );
			exit;
		}
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'admin.php?page=botshido' ) );
		exit;
	}
}
