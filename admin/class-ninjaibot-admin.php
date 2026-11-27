<?php
/**
 * Admin module.
 *
 * @package Botshido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles wp-admin integration.
 */
class NinjaiBot_Admin {

	/**
	 * Plugin slug.
	 *
	 * @var string
	 */
	protected $plugin_name;

	/**
	 * Plugin version.
	 *
	 * @var string
	 */
	protected $version;

	/**
	 * Chatbot manager.
	 *
	 * @var NinjaiBot_Chatbot_Manager
	 */
	protected $chatbot_manager;

	/**
	 * Admin chatbot context helper.
	 *
	 * @var NinjaiBot_Admin_Chatbot_Context
	 */
	protected $chatbot_context;

	/**
	 * Constructor.
	 *
	 * @param string                    $plugin_name     Plugin slug.
	 * @param string                    $version         Plugin version.
	 * @param NinjaiBot_Chatbot_Manager $chatbot_manager Chatbot manager.
	 */
	public function __construct( $plugin_name, $version, NinjaiBot_Chatbot_Manager $chatbot_manager ) {
		$this->plugin_name     = $plugin_name;
		$this->version         = $version;
		$this->chatbot_manager = $chatbot_manager;
		$this->chatbot_context = new NinjaiBot_Admin_Chatbot_Context( $chatbot_manager );
	}

	/**
	 * Register base admin menus.
	 *
	 * @return void
	 */
	public function register_menus() {
		add_submenu_page(
			'botshido',
			__( 'Chatbots', 'botshido' ),
			__( 'Chatbots', 'botshido' ),
			'manage_options',
			'botshido-chatbots',
			array( $this, 'render_chatbots_page' )
		);
	}

	/**
	 * Context accessors expected by templates/admin/header.php (the shared
	 * branded header probes them with method_exists on $this). They mirror
	 * the same delegates NinjaiBot_Legacy_Admin exposes, so the Chatbots
	 * page renders inside the same layout as every other plugin page.
	 */

	/**
	 * Return all available chatbots for admin selection.
	 *
	 * @return array<int, NinjaiBot_Chatbot_Model>
	 */
	public function get_admin_chatbots() {
		return $this->chatbot_manager->get_chatbots();
	}

	/**
	 * Return the current admin chatbot ID.
	 *
	 * @return int
	 */
	public function get_current_chatbot_id() {
		return $this->chatbot_context->get_current_chatbot_id();
	}

	/**
	 * Return the current admin chatbot model.
	 *
	 * @return NinjaiBot_Chatbot_Model|null
	 */
	public function get_current_chatbot() {
		return $this->chatbot_context->get_current_chatbot();
	}

	/**
	 * Whether the given admin page should preserve chatbot context.
	 *
	 * @param string $page_slug Admin page slug.
	 * @return bool
	 */
	public function is_chatbot_scoped_page( $page_slug ) {
		return $this->chatbot_context->is_chatbot_scoped_page( $page_slug );
	}

	/**
	 * Build an admin URL and preserve chatbot context when needed.
	 *
	 * @param string $page_slug Admin page slug.
	 * @param array  $args      Extra query args.
	 * @return string
	 */
	public function get_admin_page_url( $page_slug, $args = array() ) {
		return $this->chatbot_context->get_admin_page_url( $page_slug, $args );
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( false === strpos( $hook_suffix, 'botshido' ) ) {
			return;
		}

		wp_register_style(
			'ninjaibot-admin',
			NINJAIBOT_PLUGIN_URL . 'assets/admin/css/ninjaibot-admin.css',
			array(),
			ninjaibot_asset_version( 'assets/admin/css/ninjaibot-admin.css' )
		);

		wp_register_script(
			'ninjaibot-admin',
			NINJAIBOT_PLUGIN_URL . 'assets/admin/js/ninjaibot-admin.js',
			array( 'jquery' ),
			ninjaibot_asset_version( 'assets/admin/js/ninjaibot-admin.js' ),
			true
		);

		wp_enqueue_style( 'ninjaibot-admin' );
		wp_enqueue_script( 'ninjaibot-admin' );

		wp_localize_script(
			'ninjaibot-admin',
			'ninjaibotAdmin',
			array(
				'ajaxurl'       => admin_url( 'admin-ajax.php' ),
				'templateNonce' => wp_create_nonce( 'ninjaibot_template' ),
				'testKeyNonce'  => wp_create_nonce( 'ninjaibot_test_api_key' ),
				'toggleNonce'   => wp_create_nonce( 'ninjaibot_toggle_chatbot' ),
				'i18n'          => array(
					'exporting'       => __( 'Exporting…', 'botshido' ),
					'export_failed'   => __( 'Export failed.', 'botshido' ),
					'importing'       => __( 'Importing…', 'botshido' ),
					'import_failed'   => __( 'Import failed.', 'botshido' ),
					'invalid_file'    => __( 'Invalid template file.', 'botshido' ),
					'template_confirm' => __( 'Apply this template? Appearance, opening messages and instructions will change for this chatbot. ZIP packages also replace their included avatars and icons. Unsaved form edits will be discarded. You can undo the last application.', 'botshido' ),
                'template_undo_confirm' => __( 'Restore the appearance, avatars, opening messages and instructions from before the last template application? Unsaved form edits will be discarded.', 'botshido' ),
                'template_apply' => __( 'Apply template', 'botshido' ),
                'template_newer' => __( 'Requires a newer plugin version', 'botshido' ),
                'template_empty' => __( 'No online templates are available yet.', 'botshido' ),
                'template_stale' => __( 'The server is unavailable. Showing the last saved catalog.', 'botshido' ),
                'template_catalog_loaded' => __( 'Catalog loaded.', 'botshido' ),
                'template_busy' => __( 'Please wait…', 'botshido' ),
                'template_applied' => __( 'Template applied. Open the Preview to see the result.', 'botshido' ),
                'template_restored' => __( 'Previous settings restored.', 'botshido' ),
                'unsaved_changes' => __( 'You have unsaved changes. Leave this page and discard them?', 'botshido' ),
					'testing_key'     => __( 'Testing…', 'botshido' ),
					'test_failed'     => __( 'Connection test failed.', 'botshido' ),
					'toggle_failed'   => __( 'The change was not saved. Please try again.', 'botshido' ),
				),
			)
		);
	}

	/**
	 * Handle chatbot save.
	 *
	 * @return void
	 */
	public function handle_save_chatbot() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'botshido' ) );
		}

		check_admin_referer( 'ninjaibot_save_chatbot', 'ninjaibot_chatbot_nonce' );

		$chatbot_id       = isset( $_POST['chatbot_id'] ) ? absint( wp_unslash( $_POST['chatbot_id'] ) ) : 0;
		$name             = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$status           = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'inactive';
		$existing_chatbot = $chatbot_id > 0 ? $this->chatbot_manager->get_chatbot( $chatbot_id ) : null;

		$configuration = $this->get_submitted_or_default_settings(
			'configuration_json',
			$existing_chatbot instanceof NinjaiBot_Chatbot_Model ? $existing_chatbot->get_configuration() : $this->get_default_configuration()
		);
		$api_settings  = $this->get_submitted_or_default_settings(
			'api_settings_json',
			$existing_chatbot instanceof NinjaiBot_Chatbot_Model ? $existing_chatbot->get_api_settings() : $this->get_default_api_settings()
		);
		$ui_settings   = $this->get_submitted_or_default_settings(
			'ui_settings_json',
			$existing_chatbot instanceof NinjaiBot_Chatbot_Model ? $existing_chatbot->get_ui_settings() : $this->get_default_ui_settings()
		);

		if ( '' === $name ) {
			$this->redirect_to_chatbots_page( array( 'msg' => 'invalid_name' ) );
		}

		// Resolve credentials only on creation, after the capability and nonce checks.
		$source_id = isset( $_POST['api_keys_source_chatbot_id'] ) ? absint( wp_unslash( $_POST['api_keys_source_chatbot_id'] ) ) : 0;
		if ( 0 === $chatbot_id && $source_id > 0 ) {
			$source = $this->chatbot_manager->get_chatbot( $source_id );
			if ( ! $source instanceof NinjaiBot_Chatbot_Model ) {
				$this->redirect_to_chatbots_page( array( 'action' => 'new', 'msg' => 'invalid_api_source' ) );
				return;
			}
			$api_settings = $this->copy_chatbot_api_keys( $api_settings, $source->get_api_settings() );
		}

		$data = array(
			'name'          => $name,
			'status'        => $status,
			'configuration' => $configuration,
			'api_settings'  => $api_settings,
			'ui_settings'   => $ui_settings,
		);


		// Use hidden-field-before-checkbox pattern: the owning form always submits the field
		// (hidden=0 is overridden by checked checkbox=1). When saving from a different form the
		// field is absent → fall back to the existing $configuration value so the other form's
		// settings are not wiped.
		$data['configuration']['show_in_switcher'] = isset( $_POST['show_in_switcher'] ) ? absint( wp_unslash( $_POST['show_in_switcher'] ) ) : ( $configuration['show_in_switcher'] ?? 0 );
		$data['configuration']['switcher_order']   = isset( $_POST['switcher_order'] ) ? max( 1, absint( wp_unslash( $_POST['switcher_order'] ) ) ) : ( $configuration['switcher_order'] ?? 100 );
		$data['configuration']['switcher_role']    = isset( $_POST['switcher_role'] ) ? substr( sanitize_text_field( wp_unslash( $_POST['switcher_role'] ) ), 0, 40 ) : ( $configuration['switcher_role'] ?? '' );

		// Handoff settings.
		// The handoff form always submits handoff_enabled (hidden 0 overridden by
		// the checked checkbox 1), so read the value — a bare isset() would make
		// it impossible to ever disable the handoff.
		$data['configuration']['handoff_enabled']             = isset( $_POST['handoff_enabled'] ) ? ( intval( wp_unslash( $_POST['handoff_enabled'] ) ) ? 1 : 0 ) : ( $configuration['handoff_enabled'] ?? 0 );
		$data['configuration']['handoff_availability_mode']   = isset( $_POST['handoff_availability_mode'] ) ? sanitize_key( wp_unslash( $_POST['handoff_availability_mode'] ) ) : ( $configuration['handoff_availability_mode'] ?? 'schedule' );
		$data['configuration']['handoff_timezone']            = isset( $_POST['handoff_timezone'] ) ? sanitize_text_field( wp_unslash( $_POST['handoff_timezone'] ) ) : ( $configuration['handoff_timezone'] ?? '' );
		$data['configuration']['handoff_notify_email']        = isset( $_POST['handoff_notify_email'] ) ? sanitize_email( wp_unslash( $_POST['handoff_notify_email'] ) ) : ( $configuration['handoff_notify_email'] ?? '' );
		$data['configuration']['handoff_button_label']        = isset( $_POST['handoff_button_label'] ) ? sanitize_text_field( wp_unslash( $_POST['handoff_button_label'] ) ) : ( $configuration['handoff_button_label'] ?? '' );
		$data['configuration']['handoff_available_message']   = isset( $_POST['handoff_available_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['handoff_available_message'] ) ) : ( $configuration['handoff_available_message'] ?? '' );
		$data['configuration']['handoff_unavailable_message'] = isset( $_POST['handoff_unavailable_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['handoff_unavailable_message'] ) ) : ( $configuration['handoff_unavailable_message'] ?? '' );
		$data['configuration']['handoff_connecting_message']  = isset( $_POST['handoff_connecting_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['handoff_connecting_message'] ) ) : ( $configuration['handoff_connecting_message'] ?? '' );
		$data['configuration']['handoff_operator_name']       = isset( $_POST['handoff_operator_name'] ) ? sanitize_text_field( wp_unslash( $_POST['handoff_operator_name'] ) ) : ( $configuration['handoff_operator_name'] ?? '' );
		$data['configuration']['handoff_operator_avatar_url'] = isset( $_POST['handoff_operator_avatar_url'] ) ? esc_url_raw( wp_unslash( $_POST['handoff_operator_avatar_url'] ) ) : ( $configuration['handoff_operator_avatar_url'] ?? '' );
		$data['configuration']['handoff_timeout_minutes']     = isset( $_POST['handoff_timeout_minutes'] ) ? max( 0, absint( wp_unslash( $_POST['handoff_timeout_minutes'] ) ) ) : ( $configuration['handoff_timeout_minutes'] ?? 0 );
		$data['configuration']['handoff_timeout_block_id']    = isset( $_POST['handoff_timeout_block_id'] ) ? sanitize_key( wp_unslash( $_POST['handoff_timeout_block_id'] ) ) : ( $configuration['handoff_timeout_block_id'] ?? '' );
		$data['configuration']['handoff_webhook_url']         = isset( $_POST['handoff_webhook_url'] ) ? esc_url_raw( wp_unslash( $_POST['handoff_webhook_url'] ) ) : ( $configuration['handoff_webhook_url'] ?? '' );
		// Schedule: array of {day, start, end} objects submitted as JSON.
		if ( isset( $_POST['handoff_schedule'] ) ) {
			$schedule_raw = sanitize_text_field( wp_unslash( $_POST['handoff_schedule'] ) );
			$schedule     = json_decode( $schedule_raw, true );
			if ( ! is_array( $schedule ) ) {
				$schedule = array();
			}
			$data['configuration']['handoff_schedule'] = array_values( array_filter( array_map( static function ( $slot ) {
				if ( ! is_array( $slot ) ) { return null; }
				$day   = isset( $slot['day'] )   ? (int) $slot['day']                    : 0;
				$start = isset( $slot['start'] ) ? sanitize_text_field( $slot['start'] ) : '09:00';
				$end   = isset( $slot['end'] )   ? sanitize_text_field( $slot['end'] )   : '18:00';
				if ( $day < 1 || $day > 7 ) { return null; }
				return array( 'day' => $day, 'start' => $start, 'end' => $end );
			}, $schedule ) ) );
		} else {
			$data['configuration']['handoff_schedule'] = $configuration['handoff_schedule'] ?? array();
		}
		// Manual override: null = no override, true/false = force.
		if ( isset( $_POST['handoff_manual_available'] ) ) {
			if ( '' === $_POST['handoff_manual_available'] ) {
				$data['configuration']['handoff_manual_available'] = null;
			} else {
				$data['configuration']['handoff_manual_available'] = (bool) intval( wp_unslash( $_POST['handoff_manual_available'] ) );
			}
		} else {
			$data['configuration']['handoff_manual_available'] = $configuration['handoff_manual_available'] ?? null;
		}
		if ( 0 === $chatbot_id && ! $this->chatbot_manager->can_create_chatbot() ) {
			$this->redirect_to_chatbots_page( array( 'msg' => 'chatbot_limit' ) );
		}
		$result = $chatbot_id > 0
			? $this->chatbot_manager->update_chatbot( $chatbot_id, $data )
			: $this->chatbot_manager->create_chatbot( $data );

		if ( ! $result instanceof NinjaiBot_Chatbot_Model ) {
			$this->redirect_to_chatbots_page( array( 'msg' => 'save_failed' ) );
		}

		$this->remember_current_chatbot( $result->get_id() );

		// If the save came from the handoff tab, redirect back there (Settings page).
		$referer_tab = isset( $_POST['_redirect_tab'] ) ? sanitize_key( wp_unslash( $_POST['_redirect_tab'] ) ) : '';
		if ( 'handoff' === $referer_tab ) {
			wp_safe_redirect( $this->get_admin_page_url( 'botshido', array( 'tab' => 'handoff', 'msg' => 'handoff_saved' ) ) );
			exit;
		}

		$this->redirect_to_chatbots_page( array( 'msg' => 'saved' ) );
	}

	/**
	 * Handle chatbot deletion.
	 *
	 * @return void
	 */
	public function handle_delete_chatbot() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'botshido' ) );
		}

		$chatbot_id = isset( $_GET['chatbot_id'] ) ? absint( wp_unslash( $_GET['chatbot_id'] ) ) : 0;
		check_admin_referer( 'ninjaibot_delete_chatbot_' . $chatbot_id );

		if ( $chatbot_id <= 0 ) {
			$this->redirect_to_chatbots_page( array( 'msg' => 'delete_failed' ) );
		}

		$deleted = $this->chatbot_manager->delete_chatbot( $chatbot_id );

		$this->redirect_to_chatbots_page(
			array(
				'msg' => $deleted ? 'deleted' : 'delete_failed',
			)
		);
	}

	/**
	 * AJAX: show or hide a chatbot on the site from the Chatbots list.
	 *
	 * Changes only configuration.enabled, the same flag as Display & Placement →
	 * "Enable chatbot". Inactive or archived chatbots are refused: there the
	 * status decides, and the flag would have no visible effect.
	 *
	 * @return void
	 */
	public function ajax_toggle_chatbot_enabled() {
		check_ajax_referer( 'ninjaibot_toggle_chatbot', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'botshido' ) ), 403 );
		}

		$chatbot_id = isset( $_POST['chatbot_id'] ) ? absint( wp_unslash( $_POST['chatbot_id'] ) ) : 0;
		$enabled    = isset( $_POST['enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) );
		$chatbot    = $chatbot_id > 0 ? $this->chatbot_manager->get_chatbot( $chatbot_id ) : null;
		if ( ! $chatbot instanceof NinjaiBot_Chatbot_Model ) {
			wp_send_json_error( array( 'message' => __( 'Chatbot not found.', 'botshido' ) ), 404 );
		}
		if ( 'active' !== (string) $chatbot->get_status() ) {
			wp_send_json_error( array( 'message' => __( 'Only active chatbots can be shown on the site.', 'botshido' ) ), 400 );
		}

		$data                             = $chatbot->to_array();
		$data['configuration']['enabled'] = $enabled ? 1 : 0;
		$updated                          = $this->chatbot_manager->update_chatbot( $chatbot_id, $data );
		if ( ! $updated instanceof NinjaiBot_Chatbot_Model ) {
			wp_send_json_error( array( 'message' => __( 'Unable to save chatbot.', 'botshido' ) ), 500 );
		}

		$now_enabled = (bool) $updated->get_configuration_setting( 'enabled', true );
		wp_send_json_success(
			array(
				'enabled' => $now_enabled,
				'label'   => $now_enabled ? __( 'Enabled for site display', 'botshido' ) : __( 'Hidden from site', 'botshido' ),
			)
		);
	}

	/**
	 * Render chatbot admin page.
	 *
	 * @return void
	 */
	public function render_chatbots_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'botshido' ) );
		}

		$action     = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : 'list';
		$chatbot_id = isset( $_GET['chatbot_id'] ) ? absint( wp_unslash( $_GET['chatbot_id'] ) ) : 0;

		// Shared branded layout (logo + section nav), same as every other
		// plugin admin page. The footer closes the wrapper the header opens.
		include NINJAIBOT_PLUGIN_DIR . 'templates/admin/header.php';
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Chatbots', 'botshido' ); ?></h1>
            <a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=botshido-setup' ) ); ?>"><?php esc_html_e( 'Setup wizard', 'botshido' ); ?></a>
			<?php if ( 'list' === $action && $this->chatbot_manager->can_create_chatbot() ) : ?>
				<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'botshido-chatbots', 'action' => 'new' ), admin_url( 'admin.php' ) ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add New', 'botshido' ); ?></a>
			<?php elseif ( 'list' === $action ) : ?>
				<a href="<?php echo esc_url( ninjaibot_pro_upgrade_url() ); ?>" class="page-title-action" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Add New', 'botshido' ); ?><?php echo ninjaibot_pro_badge(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
			<?php endif; ?>
			<?php // The wp-header-end anchor lives in templates/admin/header.php (a second one would duplicate notices). ?>
			<?php $this->render_admin_notice(); ?>
			<?php
			if ( 'new' === $action && ! $this->chatbot_manager->can_create_chatbot() ) {
				ninjaibot_render_pro_upsell( __( 'More chatbots', 'botshido' ), __( 'Create a chatbot for each area of your site, such as sales, support or a product line, and let visitors switch between them.', 'botshido' ) );
			} elseif ( 'new' === $action ) {
				$this->render_chatbot_form();
			} elseif ( 'edit' === $action ) {
				$this->render_chatbot_form( $chatbot_id );
			} else {
				$this->render_chatbots_list();
			}
			?>
		</div>
		<?php
		include NINJAIBOT_PLUGIN_DIR . 'templates/admin/footer.php';
	}

	/**
	 * Render settings page.
	 *
	 * @return void
	 */
	public function render_settings_page() {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Settings', 'botshido' ); ?></h1>
			<p><?php esc_html_e( 'Global plugin settings will live here.', 'botshido' ); ?></p>
		</div>
		<?php
	}


	/**
	 * Build a chatbot edit URL.
	 *
	 * @param int $chatbot_id Chatbot ID.
	 * @return string
	 */
	protected function get_chatbot_edit_url( $chatbot_id ) {
		return add_query_arg(
			array(
				'page'       => 'botshido-chatbots',
				'action'     => 'edit',
				'chatbot_id' => absint( $chatbot_id ),
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Return admin workspace links for a chatbot.
	 *
	 * @param int $chatbot_id Chatbot ID.
	 * @return array<string, string>
	 */
	protected function get_chatbot_workspace_links( $chatbot_id ) {
		$chatbot_id = absint( $chatbot_id );

		return array(
			'settings'       => $this->chatbot_context->get_admin_page_url( 'botshido', array( 'chatbot_id' => $chatbot_id ) ),
			'sources'        => $this->chatbot_context->get_admin_page_url( 'botshido-sources', array( 'chatbot_id' => $chatbot_id ) ),
			'appearance'     => $this->chatbot_context->get_admin_page_url( 'botshido-appearance', array( 'chatbot_id' => $chatbot_id ) ),
			'content_blocks' => $this->chatbot_context->get_admin_page_url( 'botshido-content-blocks', array( 'chatbot_id' => $chatbot_id ) ),
			'preview'        => $this->chatbot_context->get_admin_page_url( 'botshido-chatbot-test', array( 'chatbot_id' => $chatbot_id ) ),
			'conversations'  => $this->chatbot_context->get_admin_page_url( 'botshido-conversation', array( 'chatbot_id' => $chatbot_id ) ),
			'analytics'      => $this->chatbot_context->get_admin_page_url( 'botshido-analytics', array( 'chatbot_id' => $chatbot_id ) ),
		);
	}
	/**
	 * Render chatbot list table.
	 *
	 * @return void
	 */
	protected function render_chatbots_list() {
		$chatbots = $this->chatbot_manager->get_chatbots();
		?>
		<table class="wp-list-table widefat fixed striped ninjaibot-chatbots-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'ID', 'botshido' ); ?></th>
					<th scope="col" class="ninjaibot-avatar-column"><?php esc_html_e( 'Avatar', 'botshido' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Name', 'botshido' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'botshido' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Switcher', 'botshido' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Shortcode', 'botshido' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $chatbots ) ) : ?>
					<tr>
						<td colspan="6"><?php esc_html_e( 'No chatbots found.', 'botshido' ); ?></td>
					</tr>
				<?php else : ?>
					<?php foreach ( $chatbots as $chatbot ) : ?>
						<?php $workspace_links = $this->get_chatbot_workspace_links( $chatbot->get_id() ); ?>
						<tr>
							<td><?php echo esc_html( (string) $chatbot->get_id() ); ?></td>
                            <td class="ninjaibot-avatar-column">
                                <?php
                                $bubble_avatar = $chatbot->get_ui_setting( 'fab_icon', '' );
                                $bubble_avatar = is_string( $bubble_avatar ) ? esc_url( $bubble_avatar, array( 'http', 'https' ) ) : '';
                                if ( '' === $bubble_avatar ) {
                                    $bubble_avatar = NINJAIBOT_PLUGIN_URL . 'assets/public/images/bot-bubble.webp';
                                }
                                ?>
                                <img class="ninjaibot-list-avatar" src="<?php echo esc_url( $bubble_avatar ); ?>" alt="" width="44" height="44" loading="lazy" decoding="async">
                            </td>
							<td>
								<strong><a href="<?php echo esc_url( $this->get_chatbot_edit_url( $chatbot->get_id() ) ); ?>"><?php echo esc_html( $chatbot->get_name() ); ?></a></strong>
								<div class="row-actions visible">
									<span class="edit"><a href="<?php echo esc_url( $this->get_chatbot_edit_url( $chatbot->get_id() ) ); ?>"><?php esc_html_e( 'Edit', 'botshido' ); ?></a> | </span>
									<span class="settings"><a href="<?php echo esc_url( $workspace_links['settings'] ); ?>"><?php esc_html_e( 'Settings', 'botshido' ); ?></a> | </span>
									<span class="sources"><a href="<?php echo esc_url( $workspace_links['sources'] ); ?>"><?php esc_html_e( 'Sources', 'botshido' ); ?></a> | </span>
									<span class="appearance"><a href="<?php echo esc_url( $workspace_links['appearance'] ); ?>"><?php esc_html_e( 'Appearance', 'botshido' ); ?></a> | </span>
									<span class="content-blocks"><a href="<?php echo esc_url( $workspace_links['content_blocks'] ); ?>"><?php esc_html_e( 'Content Blocks', 'botshido' ); ?></a> | </span>
									<span class="preview"><a href="<?php echo esc_url( $workspace_links['preview'] ); ?>"><?php esc_html_e( 'Preview', 'botshido' ); ?></a> | </span>
									<span class="analytics"><a href="<?php echo esc_url( $workspace_links['analytics'] ); ?>"><?php esc_html_e( 'Analytics', 'botshido' ); ?></a> | </span>
									<span class="trash"><a class="submitdelete" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ninjaibot_delete_chatbot&chatbot_id=' . $chatbot->get_id() ), 'ninjaibot_delete_chatbot_' . $chatbot->get_id() ) ); ?>" data-botshido-confirm="<?php echo esc_attr__( 'Delete this chatbot?', 'botshido' ); ?>"><?php esc_html_e( 'Delete', 'botshido' ); ?></a></span>
								</div>
							</td>
							<td>
								<?php
								$list_status = (string) $chatbot->get_status();
								if ( 'active' === $list_status ) {
									$list_enabled = (bool) $chatbot->get_configuration_setting( 'enabled', true );
									?>
									<label class="ninjaibot-enable-switch">
										<input type="checkbox" role="switch" class="ninjaibot-enable-toggle" data-chatbot-id="<?php echo esc_attr( (string) $chatbot->get_id() ); ?>" <?php checked( $list_enabled ); ?> aria-label="<?php echo esc_attr( sprintf( /* translators: %s: chatbot name. */ __( 'Show %s on the site', 'botshido' ), $chatbot->get_name() ) ); ?>">
										<span class="ninjaibot-enable-switch-track" aria-hidden="true"></span>
										<span class="ninjaibot-enable-switch-label"><?php echo esc_html( $list_enabled ? __( 'Enabled for site display', 'botshido' ) : __( 'Hidden from site', 'botshido' ) ); ?></span>
									</label>
									<?php
								} elseif ( 'inactive' === $list_status ) {
									esc_html_e( 'Inactive', 'botshido' );
								} else {
									esc_html_e( 'Archived', 'botshido' );
								}
								?>
							</td>
							<td>
								<?php if ( $chatbot->show_in_switcher() ) : ?>
									<?php echo esc_html( sprintf( /* translators: %d: position in the chatbot switcher. */ __( 'Visible (#%d)', 'botshido' ), $chatbot->get_switcher_order() ) ); ?>
								<?php else : ?>
									<?php esc_html_e( 'Hidden', 'botshido' ); ?>
								<?php endif; ?>
							</td>
							<td><code>[botshido id="<?php echo esc_attr( (string) $chatbot->get_id() ); ?>"]</code></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Render chatbot create/edit form.
	 *
	 * @param int $chatbot_id Chatbot ID.
	 * @return void
	 */
	protected function render_chatbot_form( $chatbot_id = 0 ) {
		$chatbot = $chatbot_id > 0 ? $this->chatbot_manager->get_chatbot( $chatbot_id ) : null;

		if ( $chatbot_id > 0 && ! $chatbot instanceof NinjaiBot_Chatbot_Model ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Chatbot not found.', 'botshido' ) . '</p></div>';
			return;
		}

		$name   = $chatbot ? $chatbot->get_name() : '';
		$status = $chatbot ? $chatbot->get_status() : 'active';
		if ( $chatbot instanceof NinjaiBot_Chatbot_Model ) {
			$this->remember_current_chatbot( $chatbot->get_id() );
		}
		$api_key_sources = $chatbot_id === 0 ? $this->chatbot_manager->get_chatbots() : array();
		$show_in_switcher  = $chatbot ? (int) $chatbot->get_configuration_setting( 'show_in_switcher', 0 ) : 0;
		$switcher_role     = $chatbot ? (string) $chatbot->get_configuration_setting( 'switcher_role', '' ) : '';
		$workspace_links   = $chatbot instanceof NinjaiBot_Chatbot_Model ? $this->get_chatbot_workspace_links( $chatbot->get_id() ) : array();

		// Build switcher context: other active chatbots already in the switcher, sorted by order.
		$switchable_others = array();
		$max_order         = 0;
		foreach ( $this->chatbot_manager->get_switchable_chatbots() as $sw_bot ) {
			if ( ! $sw_bot instanceof NinjaiBot_Chatbot_Model ) {
				continue;
			}
			if ( $chatbot_id > 0 && $sw_bot->get_id() === $chatbot_id ) {
				continue; // exclude self
			}
			$switchable_others[] = $sw_bot;
			if ( $sw_bot->get_switcher_order() > $max_order ) {
				$max_order = $sw_bot->get_switcher_order();
			}
		}
		usort(
			$switchable_others,
			static function( $a, $b ) {
				return $a->get_switcher_order() - $b->get_switcher_order();
			}
		);

		// Suggest the next order slot: max of existing orders + 10 (or 10 for first).
		$suggested_order = $max_order > 0 ? $max_order + 10 : 10;
		$switcher_order  = $chatbot ? (int) $chatbot->get_configuration_setting( 'switcher_order', $suggested_order ) : $suggested_order;
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ninjaibot_save_chatbot">
			<input type="hidden" name="chatbot_id" value="<?php echo esc_attr( (string) $chatbot_id ); ?>">
			<?php wp_nonce_field( 'ninjaibot_save_chatbot', 'ninjaibot_chatbot_nonce' ); ?>
			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><label for="ninjaibot-chatbot-name"><?php esc_html_e( 'Name', 'botshido' ); ?></label></th>
						<td>
							<input name="name" type="text" id="ninjaibot-chatbot-name" value="<?php echo esc_attr( $name ); ?>" class="regular-text" required>
							<p class="description"><?php esc_html_e( 'Internal name used in the admin selector and chatbot list.', 'botshido' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ninjaibot-chatbot-status"><?php esc_html_e( 'Status', 'botshido' ); ?></label></th>
						<td>
							<select name="status" id="ninjaibot-chatbot-status">
								<option value="active" <?php selected( $status, 'active' ); ?>><?php esc_html_e( 'Active', 'botshido' ); ?></option>
								<option value="inactive" <?php selected( $status, 'inactive' ); ?>><?php esc_html_e( 'Inactive', 'botshido' ); ?></option>
								<option value="archived" <?php selected( $status, 'archived' ); ?>><?php esc_html_e( 'Archived', 'botshido' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Use the admin tabs to configure prompt, appearance, sources, quick questions, and content blocks after saving.', 'botshido' ); ?></p>
						</td>
					</tr>
					<?php if ( ! empty( $api_key_sources ) ) : ?>
					<tr>
						<th scope="row"><label for="ninjaibot-api-keys-source"><?php esc_html_e( 'Copy API keys from', 'botshido' ); ?></label></th>
						<td>
							<select name="api_keys_source_chatbot_id" id="ninjaibot-api-keys-source">
								<option value="0"><?php esc_html_e( 'Do not copy', 'botshido' ); ?></option>
								<?php foreach ( $api_key_sources as $source_chatbot ) : ?>
									<option value="<?php echo esc_attr( (string) $source_chatbot->get_id() ); ?>"><?php echo esc_html( $source_chatbot->get_name() . ' (#' . $source_chatbot->get_id() . ')' ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Copy saved OpenAI, Mistral, Anthropic and Grok keys when creating this chatbot. Keys are copied privately and remain independent. Choose the provider and model in Settings after saving.', 'botshido' ); ?></p>
						</td>
					</tr>
					<?php endif; ?>
					<?php if ( file_exists( NINJAIBOT_PLUGIN_DIR . 'templates/admin/partials/chatbot-switcher-settings__premium_only.php' ) ) { include NINJAIBOT_PLUGIN_DIR . 'templates/admin/partials/chatbot-switcher-settings__premium_only.php'; } ?>
				</tbody>
			</table>
			<?php submit_button( $chatbot ? __( 'Update Chatbot', 'botshido' ) : __( 'Create Chatbot', 'botshido' ) ); ?>
		</form>
		<?php if ( $chatbot_id > 0 ) : ?>
		<?php include NINJAIBOT_PLUGIN_DIR . 'templates/admin/template-library.php'; ?>
		<?php endif; ?>
		<?php if ( $chatbot ) : ?>
			<div class="notice notice-info inline" style="margin-top:16px;">
				<p><?php esc_html_e( 'Use Settings, Sources, Appearance, Content Blocks, and Preview to customize this chatbot.', 'botshido' ); ?></p>
				<p>
					<a href="<?php echo esc_url( $workspace_links['settings'] ); ?>"><?php esc_html_e( 'Open Settings', 'botshido' ); ?></a>
					 |
					<a href="<?php echo esc_url( $workspace_links['sources'] ); ?>"><?php esc_html_e( 'Open Sources', 'botshido' ); ?></a>
					 |
					<a href="<?php echo esc_url( $workspace_links['appearance'] ); ?>"><?php esc_html_e( 'Open Appearance', 'botshido' ); ?></a>
					 |
					<a href="<?php echo esc_url( $workspace_links['content_blocks'] ); ?>"><?php esc_html_e( 'Open Content Blocks', 'botshido' ); ?></a>
					 |
					<a href="<?php echo esc_url( $workspace_links['preview'] ); ?>"><?php esc_html_e( 'Open Preview', 'botshido' ); ?></a>
				</p>
			</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * Render a notice from the query string.
	 *
	 * @return void
	 */
	protected function render_admin_notice() {
		$message = NinjaiBot_Admin_Chatbot_Context::get_request_notice( 'msg' );
		if ( '' === $message ) {
			return;
		}

		$map = array(
			'saved'        => array( 'success', __( 'Chatbot saved.', 'botshido' ) ),
			'deleted'      => array( 'success', __( 'Chatbot deleted.', 'botshido' ) ),
			'invalid_name' => array( 'error', __( 'Chatbot name is required.', 'botshido' ) ),
			'invalid_api_source' => array( 'error', __( 'The chatbot selected for copying API keys no longer exists. Choose another chatbot.', 'botshido' ) ),
			'save_failed'  => array( 'error', __( 'Unable to save chatbot.', 'botshido' ) ),
			'chatbot_limit' => array( 'error', __( 'The free version includes one chatbot. Upgrade to Botshido Pro to create more.', 'botshido' ) ),
			'delete_failed'=> array( 'error', __( 'Unable to delete chatbot.', 'botshido' ) ),
		);

		if ( ! isset( $map[ $message ] ) ) {
			return;
		}

		list( $type, $text ) = $map[ $message ];
		echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * Return submitted JSON settings or fallback defaults.
	 *
	 * @param string               $field_name Field name.
	 * @param array<string, mixed> $fallback   Fallback data.
	 * @return array<string, mixed>
	 */
	protected function get_submitted_or_default_settings( $field_name, array $fallback ) {
		if ( ! isset( $_POST[ $field_name ] ) ) {
			return $fallback;
		}

		$decoded = $this->decode_json_input( wp_unslash( $_POST[ $field_name ] ) );

		return is_array( $decoded ) ? $decoded : $fallback;
	}

	/**
	 * Return default chatbot configuration.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_default_configuration() {
		return array(
			'enabled'            => true,
			'max_chars'          => 500,
			'max_message_length' => 500,
			'show_in_switcher'   => 0,
			'switcher_order'     => 100,
			'switcher_role'      => '',
			'display_pages'      => array(),
			'display_archives'   => 0,
			'display_all_posts'  => 0,
			'base_prompt'                 => '',
			'training_data'               => '',
			'temperature'                 => 0.7,
			'handoff_enabled'             => 0,
			'handoff_availability_mode'   => 'schedule',
			'handoff_schedule'            => array(),
			'handoff_timezone'            => '',
			'handoff_manual_available'    => null,
			'handoff_notify_email'        => '',
			'handoff_button_label'        => '',
			'handoff_available_message'   => '',
			'handoff_unavailable_message' => '',
		);
	}

	/**
	 * Copy stored provider credentials without changing models or exposing secrets.
	 *
	 * @param array $target New chatbot settings.
	 * @param array $source Source chatbot settings.
	 * @return array
	 */
	protected function copy_chatbot_api_keys( array $target, array $source ) {
		foreach ( array( 'openai', 'mistral', 'anthropic', 'grok' ) as $provider ) {
			$field = $provider . '_api_key';
			$key   = isset( $source[ $field ] ) && is_string( $source[ $field ] ) ? trim( $source[ $field ] ) : '';
			// Older chatbots can store the active provider's key in the generic field.
			if ( '' === $key && $provider === ( $source['provider'] ?? 'openai' ) && isset( $source['api_key'] ) && is_string( $source['api_key'] ) ) {
				$key = trim( $source['api_key'] );
			}
			if ( '' !== $key ) {
				$target[ $field ] = $key;
			}
		}
		return $target;
	}

	/**
	 * Return default API settings.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_default_api_settings() {
		return array(
			'provider'      => 'openai',
			'model'         => 'gpt-6-luna',
			'model_openai'  => 'gpt-6-luna',
			'model_mistral' => 'mistral-small-latest',
		);
	}

	/**
	 * Return default UI settings.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_default_ui_settings() {
		return array(
			'title'                       => __( 'Chatbot', 'botshido' ),
			'bot_name'                    => __( 'Bot', 'botshido' ),
			'user_name'                   => __( 'You', 'botshido' ),
			'input_placeholder'           => __( 'Type a message...', 'botshido' ),
			'fab_icon'                    => NINJAIBOT_PLUGIN_URL . 'assets/public/images/bot-bubble.webp',
			'bot_avatar'                  => NINJAIBOT_PLUGIN_URL . 'assets/public/images/bot-avatar.webp',
			'user_avatar'                 => NINJAIBOT_PLUGIN_URL . 'assets/public/images/user-avatar.webp',
			'side_avatar'                 => NINJAIBOT_PLUGIN_URL . 'assets/public/images/side-avatar.webp',
			'topbar_icon'                 => NINJAIBOT_PLUGIN_URL . 'assets/public/images/chat-icon.webp',
			'notification_sound'          => NINJAIBOT_PLUGIN_URL . 'assets/public/sounds/notification.mp3',
			'show_logo'                   => 0,
			'typing_indicator_enabled'    => 1,
			'sound_notifications_enabled' => 1,
			'side_avatar_enabled'         => 1,
		);
	}

	/**
	 * Remember the current chatbot selection for the current admin user.
	 *
	 * @param int $chatbot_id Chatbot ID.
	 * @return void
	 */
	protected function remember_current_chatbot( $chatbot_id ) {
		$this->chatbot_context->remember_current_chatbot( $chatbot_id );
	}

	/**
	 * Decode JSON from a textarea field.
	 *
	 * @param string $json JSON input.
	 * @return array<string, mixed>|null
	 */
	protected function decode_json_input( $json ) {
		$json = trim( (string) $json );
		if ( '' === $json ) {
			return array();
		}

		$decoded = json_decode( $json, true );

		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * Redirect back to the chatbot screen.
	 *
	 * @param array<string, scalar> $args Query args.
	 * @return void
	 */
	protected function redirect_to_chatbots_page( array $args ) {
		$args = array_merge(
			array(
				'page' => 'botshido-chatbots',
			),
			$args
		);

		// The notice shown after the redirect is only trusted with this nonce.
		if ( isset( $args['msg'] ) ) {
			$args['_ninjaibot_notice'] = wp_create_nonce( 'ninjaibot_notice' );
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}
}
