<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}
?>
<div class="ninjaibot-settings-content">
  <form method="post" action="options.php">
    <?php
    settings_fields( 'custom_ai_chatbot_settings_group_display' );
    echo '<input type="hidden" name="chatbot_id" value="' . esc_attr( (string) ( isset( $this ) && method_exists( $this, 'get_current_chatbot_id' ) ? $this->get_current_chatbot_id() : 0 ) ) . '" />';

    $chatbot_enabled       = get_option( 'custom_ai_chatbot_enabled', 0 );
    $selected_pages        = (array) get_option( 'custom_ai_chatbot_display_pages', array() );
    $selected_pages_norm   = array_map( 'strval', $selected_pages );
    $display_mode_selected = ! empty( $selected_pages_norm );
    $display_on_archives   = get_option( 'custom_ai_chatbot_display_archives', 0 );
    $display_on_all_posts  = get_option( 'custom_ai_chatbot_display_all_posts', 0 );
    $max_chars             = get_option( 'custom_ai_chatbot_max_chars', 500 );

    $pages = get_pages(
      array(
        'sort_order'   => 'asc',
        'sort_column'  => 'menu_order, post_title',
        'post_type'    => 'page',
        'post_status'  => 'publish',
        'hierarchical' => 1,
      )
    );

    // Closures (not named functions) so a double include cannot fatal on redeclare.
    $ninjaibot_build_page_tree = function ( $pages, $parent_id = 0 ) use ( &$ninjaibot_build_page_tree ) {
      $branch = array();
      foreach ( $pages as $page ) {
        if ( (int) $page->post_parent === (int) $parent_id ) {
          $page->children = $ninjaibot_build_page_tree( $pages, $page->ID );
          $branch[]       = $page;
        }
      }
      return $branch;
    };

    $ninjaibot_render_page_checkboxes = function ( $nodes, $selected_norm, $disabled ) use ( &$ninjaibot_render_page_checkboxes ) {
      echo '<ul>';
      foreach ( $nodes as $node ) {
        $value   = (string) $node->ID;
        $checked = in_array( $value, $selected_norm, true );
        echo '<li>';
        echo '<label><input type="checkbox" name="custom_ai_chatbot_display_pages[]" value="' . esc_attr( $value ) . '" ' . checked( $checked, true, false ) . disabled( $disabled, true, false ) . ' /> ' . esc_html( $node->post_title ) . '</label>';
        if ( ! empty( $node->children ) ) {
          $ninjaibot_render_page_checkboxes( $node->children, $selected_norm, $disabled );
        }
        echo '</li>';
      }
      echo '</ul>';
    };

    $page_tree = $ninjaibot_build_page_tree( $pages );

    // "Homepage" pseudo-page (stored as the literal value 'home').
    $home_option             = new stdClass();
    $home_option->ID         = 'home';
    $home_option->post_title = __( 'Homepage', 'botshido' );
    $home_option->children   = array();
    array_unshift( $page_tree, $home_option );
    ?>
    <table class="form-table ninjaibot-api-table">
      <tr class="ninjaibot-section-title"><td colspan="2"><?php esc_html_e( 'Display & Placement', 'botshido' ); ?></td></tr>
      <tr valign="top" class="ninjaibot-section-row">
        <th scope="row"><?php esc_html_e( 'Enable Botshido', 'botshido' ); ?></th>
        <td>
          <label class="ninjaibot-inline-control">
            <input type="hidden" name="custom_ai_chatbot_enabled" value="0" />
            <input type="checkbox" name="custom_ai_chatbot_enabled" value="1" <?php checked( 1, $chatbot_enabled ); ?> />
            <span><?php esc_html_e( 'Show this chatbot on your site, including shortcodes and the chatbot switcher. When disabled, it remains available on the admin test page.', 'botshido' ); ?></span>
          </label>
          <?php if ( $chatbot_enabled ) : ?>
            <p class="ninjaibot-status ninjaibot-status-on"><?php esc_html_e( 'Chatbot enabled', 'botshido' ); ?></p>
          <?php else : ?>
            <p class="ninjaibot-status ninjaibot-status-off"><?php esc_html_e( 'Chatbot disabled', 'botshido' ); ?></p>
          <?php endif; ?>
        </td>
      </tr>

      <tr valign="top" class="ninjaibot-section-row">
        <th scope="row"><?php esc_html_e( 'Where to Display', 'botshido' ); ?></th>
        <td>
          <p style="margin-top:0;">
            <label>
              <input type="radio" name="ninjaibot_display_pages_mode" value="all" <?php checked( ! $display_mode_selected ); ?> />
              <?php esc_html_e( 'Show on all pages', 'botshido' ); ?>
            </label>
          </p>
          <p>
            <label>
              <input type="radio" name="ninjaibot_display_pages_mode" value="selected" <?php checked( $display_mode_selected ); ?> />
              <?php esc_html_e( 'Only on selected pages', 'botshido' ); ?>
            </label>
          </p>
          <div id="ninjaibot-display-pages-box" <?php if ( ! $display_mode_selected ) : ?>style="display:none;"<?php endif; ?>>
            <input type="search" id="ninjaibot-page-filter" placeholder="<?php esc_attr_e( 'Filter pages…', 'botshido' ); ?>" autocomplete="off" />
            <div class="ninjaibot-page-picker-list" id="ninjaibot-page-picker-list">
              <?php $ninjaibot_render_page_checkboxes( $page_tree, $selected_pages_norm, ! $display_mode_selected ); ?>
            </div>
            <p>
              <button type="button" id="select-all-pages" class="button"><?php esc_html_e( 'Select All', 'botshido' ); ?></button>
              <button type="button" id="deselect-all-pages" class="button"><?php esc_html_e( 'Deselect All', 'botshido' ); ?></button>
            </p>
            <p class="description"><?php esc_html_e( 'Select at least one page, or choose Show on all pages. To hide the chatbot everywhere, turn off Enable Botshido.', 'botshido' ); ?></p>
          </div>
        </td>
      </tr>

      <tr valign="top">
        <th scope="row"><?php esc_html_e( 'Display Chatbot on Archives', 'botshido' ); ?></th>
        <td>
          <input type="checkbox" name="custom_ai_chatbot_display_archives" value="1" <?php checked( 1, $display_on_archives, true ); ?> />
          <p><?php esc_html_e( 'If enabled, the chatbot will appear on category, tag, and other archive pages.', 'botshido' ); ?></p>
        </td>
      </tr>

      <tr valign="top">
        <th scope="row"><?php esc_html_e( 'Display Chatbot on All Posts', 'botshido' ); ?></th>
        <td>
          <input type="checkbox" name="custom_ai_chatbot_display_all_posts" value="1" <?php checked( 1, $display_on_all_posts, true ); ?> />
          <p><?php esc_html_e( 'If enabled, the chatbot will automatically appear on all single blog posts.', 'botshido' ); ?></p>
        </td>
      </tr>

      <tr valign="top">
        <th scope="row"><?php esc_html_e( 'Max Characters per Message', 'botshido' ); ?></th>
        <td>
          <input type="number" name="custom_ai_chatbot_max_chars" value="<?php echo esc_attr( $max_chars ); ?>" min="50" max="2000" step="1" />
          <p><?php esc_html_e( 'Set the maximum number of characters allowed in a single user message.', 'botshido' ); ?></p>
        </td>
      </tr>

      <tr>
        <th scope="row"><?php esc_html_e( 'Show the chatbot on specific pages', 'botshido' ); ?></th>
        <td>
          <h2><?php esc_html_e( 'Shortcode Usage Guide', 'botshido' ); ?></h2>
          <p><?php esc_html_e( 'Add this shortcode to a page or post to show the chatbot there, even if the rules above do not include that page. It appears as the usual floating chat button, not embedded in the page text:', 'botshido' ); ?></p>
          <pre>[botshido]</pre>
          <p class="description"><?php esc_html_e( 'To display a specific chatbot, add its ID (shown in the Chatbots list): [botshido id="2"].', 'botshido' ); ?></p>
          <p><?php esc_html_e( 'To show the frontend switcher only on selected pages, use:', 'botshido' ); ?></p>
          <pre>[botshido_switcher]</pre>
          <p class="description"><?php esc_html_e( 'The switcher appears only when at least two active chatbots are enabled for the Public Switcher. It is not shown by default in the automatic footer chatbot.', 'botshido' ); ?></p>
          <pre>[botshido switcher="1"]</pre>
          <p class="description"><?php esc_html_e( 'You can also enable the switcher on the standard chatbot shortcode with the switcher="1" parameter.', 'botshido' ); ?></p>
          <p><?php esc_html_e( 'Paste the shortcode into the content of the page or post where the chatbot should appear.', 'botshido' ); ?></p>
        </td>
      </tr>
    </table>
    <?php submit_button(); ?>
  </form>

  <?php botshido_inline_open(); ?>
  (function () {
    var box       = document.getElementById('ninjaibot-display-pages-box');
    var list      = document.getElementById('ninjaibot-page-picker-list');
    var filter    = document.getElementById('ninjaibot-page-filter');
    var radios    = document.querySelectorAll('input[name="ninjaibot_display_pages_mode"]');
    var selectAll = document.getElementById('select-all-pages');
    var deselect  = document.getElementById('deselect-all-pages');

    function checkboxes() {
      return list ? list.querySelectorAll('input[type="checkbox"]') : [];
    }

    // "All pages" disables the checkboxes so nothing is submitted and the
    // saved selection becomes empty (empty selection = show everywhere).
    function applyMode() {
      var selected = document.querySelector('input[name="ninjaibot_display_pages_mode"]:checked');
      var isSelectedMode = selected && selected.value === 'selected';
      if (box) { box.style.display = isSelectedMode ? '' : 'none'; }
      checkboxes().forEach(function (cb) { cb.disabled = !isSelectedMode; });
      var hasPage = Array.prototype.some.call(checkboxes(), function (cb) { return cb.checked; });
      radios.forEach(function (radio) {
        radio.setCustomValidity(radio.checked && isSelectedMode && !hasPage ? <?php echo wp_json_encode( __( 'Select at least one page or choose Show on all pages.', 'botshido' ) ); ?> : '');
      });
    }

    if (list) { list.addEventListener('change', applyMode); }
    radios.forEach(function (radio) {
      radio.addEventListener('change', applyMode);
    });

    if (filter) {
      filter.addEventListener('input', function () {
        var term = filter.value.toLowerCase();
        checkboxes().forEach(function (cb) {
          var label = cb.closest('label');
          var li    = cb.closest('li');
          if (!label || !li) { return; }
          li.style.display = label.textContent.toLowerCase().indexOf(term) !== -1 ? '' : 'none';
        });
      });
    }

    function setAll(state) {
      checkboxes().forEach(function (cb) {
        var li = cb.closest('li');
        if (li && li.style.display !== 'none') { cb.checked = state; }
      });
      applyMode();
    }
    if (selectAll) { selectAll.addEventListener('click', function () { setAll(true); }); }
    if (deselect)  { deselect.addEventListener('click', function () { setAll(false); }); }
    applyMode();
  }());
  <?php botshido_inline_js_close( 'botshido-placement-js-1' ); ?>
</div>
