jQuery(document).ready(function ($) {
  // Initialize the color picker
  $('.my-color-field').wpColorPicker({
    change: function (event, ui) {
      updatePreview();
    },
    clear: function () {
      updatePreview();
    }
  });

  // Update the preview when input fields change
  $('input, select, textarea').on('input change', function () {
    updatePreview();
  });

  function updatePreview() {
    // Check if the preview exists on the page
    if ($('#chatbot-preview').length) {
      // Retrieve field values

      var fontFamily = $('select[name="custom_ai_chatbot_font_family"]').val();
      var fontSize = $('input[name="custom_ai_chatbot_font_size"]').val();
      var topbarBgColor = $('input[name="custom_ai_chatbot_topbar_bg_color"]').val();
      var topbarTextColor = $('input[name="custom_ai_chatbot_topbar_text_color"]').val();
      var botMessageBgColor = $('input[name="custom_ai_chatbot_bot_message_bg_color"]').val();
      var userMessageBgColor = $('input[name="custom_ai_chatbot_user_message_bg_color"]').val();
      var botTextColor = $('input[name="custom_ai_chatbot_bot_text_color"]').val();
      var userTextColor = $('input[name="custom_ai_chatbot_user_text_color"]').val();
      var botNameColor = $('input[name="custom_ai_chatbot_bot_name_color"]').val();
      var userNameColor = $('input[name="custom_ai_chatbot_user_name_color"]').val();
      var chatWindowBgColor = $('input[name="custom_ai_chatbot_chat_window_bg_color"]').val();
      var chatTitle = $('input[name="custom_ai_chatbot_title"]').val();
      var botName = $('input[name="custom_ai_chatbot_bot_name"]').val();
      var userName = $('input[name="custom_ai_chatbot_user_name"]').val();
      var inputPlaceholder = $('input[name="custom_ai_chatbot_input_placeholder"]').val();

      // Update preview styles
      var preview = $('#chatbot-preview');
      preview.find('#ninjaibot-modal, #ninjaibot-modal *').css({
        'font-family': fontFamily,
        'font-size': fontSize
      });
      preview.find('#ninjaibot-header').css('background-color', topbarBgColor);
      preview.find('#ninjaibot-header, #ninjaibot-header h2, #ninjaibot-title, #ninjaibot-close').css('color', topbarTextColor);
      preview.find('#ninjaibot-chat-window').css('background-color', chatWindowBgColor);
      preview.find('.ninjaibot-bot-message .ninjaibot-message-name').css('color', botNameColor);
      preview.find('.ninjaibot-bot-message p').css({
        'background-color': botMessageBgColor,
        'color': botTextColor
      });
      preview.find('.ninjaibot-user-message .ninjaibot-message-name').css('color', userNameColor);
      preview.find('.ninjaibot-user-message p').css({
        'background-color': userMessageBgColor,
        'color': userTextColor
      });

      // Update texts
      preview.find('#ninjaibot-title').text(chatTitle);
      preview.find('.ninjaibot-bot-message .ninjaibot-message-name').text(botName);
      preview.find('.ninjaibot-user-message .ninjaibot-message-name').text(userName);
      preview.find('#ninjaibot-user-input').attr('placeholder', inputPlaceholder);
      // Greeting bubble: first non-empty opening message, else the sample line.
      var $greeting = preview.find('.ninjaibot-preview-greeting');
      if ($greeting.length) {
        var greetingText = '';
        $.each([1, 2, 3], function (_, slot) {
          var value = $.trim($('[name="custom_ai_chatbot_opening_message_' + slot + '"]').val() || '');
          if (value && !greetingText) {
            greetingText = value;
          }
        });
        $greeting.text(greetingText || $greeting.data('sample') || '');
      }

      // Update images
      var botAvatar = $('input[name="custom_ai_chatbot_bot_avatar"]').val();
      var userAvatar = $('input[name="custom_ai_chatbot_user_avatar"]').val();
      var topbarIcon = $('input[name="custom_ai_chatbot_topbar_icon"]').val();
      var sideAvatar = $('input[name="custom_ai_chatbot_side_avatar"]').val();
      var sideAvatarEnabled = $('input[name="custom_ai_chatbot_side_avatar_enabled"]').is(':checked');
      var fabIcon = $('input[name="custom_ai_chatbot_fab_icon"]').val();

      // Bot Avatar
      if (botAvatar) {
        $('#chatbot-preview').find('.ninjaibot-bot-message .ninjaibot-avatar').attr('src', botAvatar);
      } else {
        $('#chatbot-preview').find('.ninjaibot-bot-message .ninjaibot-avatar')
          .attr('src', ninjaibot_admin_vars.default_bot_avatar);
      }

      // User Avatar
      if (userAvatar) {
        $('#chatbot-preview').find('.ninjaibot-user-message .ninjaibot-avatar').attr('src', userAvatar);
      } else {
        $('#chatbot-preview').find('.ninjaibot-user-message .ninjaibot-avatar')
          .attr('src', ninjaibot_admin_vars.default_user_avatar);
      }

      // Icona della topbar
      if (topbarIcon) {
        $('#ninjaibot-topbar-icon').attr('src', topbarIcon).show();
      } else {
        $('#ninjaibot-topbar-icon').attr('src', ninjaibot_admin_vars.default_topbar_icon).show();
      }

      // Side Avatar: the checkbox decides whether it is shown at all, the URL
      // only decides which image (empty falls back to the bundled default).
      $('#custom_ai_chatbot_side_avatar')
        .closest('.ninjaibot-media-field')
        .toggleClass('is-disabled', !sideAvatarEnabled);

      if (sideAvatarEnabled) {
        $('#ninjaibot-side-avatar')
          .attr('src', sideAvatar || ninjaibot_admin_vars.default_side_avatar)
          .show();
        $('#ninjaibot-modal').addClass('with-avatar');
      } else {
        $('#ninjaibot-side-avatar').hide();
        $('#ninjaibot-modal').removeClass('with-avatar');
      }
      // FAB icon
      if (fabIcon) {
        // Se esiste un valore, usalo
        $('#ninjaibot-fab-icon').attr('src', fabIcon).show();
      } else {
        // Altrimenti usa quello di default
        $('#ninjaibot-fab-icon').attr('src', ninjaibot_admin_vars.default_fab_icon).show();
      }
    }
  }

  // Initialize the preview on page load
  updatePreview();

  // Thumbnails shown next to each media field. The markup carries its own
  // wiring (data-thumb-for = input id, data-thumb-default = fallback asset),
  // so any field using templates/admin/partials/media-field.php works without
  // adding code here.
  function updateMediaThumb($thumb, $input) {
    var value = $.trim($input.val() || '');
    var src = value || $thumb.data('thumb-default') || '';

    if (!src) {
      $thumb.hide();
      return;
    }

    $thumb.show();
    if ($thumb.attr('src') !== src) {
      $thumb.attr('src', src);
    }
  }

  $('.ninjaibot-media-thumb').each(function () {
    var $thumb = $(this);
    var $input = $('#' + $thumb.data('thumb-for'));

    if (!$input.length) {
      return;
    }

    // A broken URL falls back to the bundled asset; if that fails too, hide the
    // thumbnail rather than leaving a broken-image icon in the form.
    $thumb.on('error', function () {
      var fallback = $thumb.data('thumb-default');
      if (fallback && $thumb.attr('src') !== fallback) {
        $thumb.attr('src', fallback);
      } else {
        $thumb.hide();
      }
    });

    $input.on('input change', function () {
      updateMediaThumb($thumb, $input);
    });

    updateMediaThumb($thumb, $input);
  });

  // Script for the media uploader
  var mediaUploader;

  // Function to handle media uploads
  function initMediaUploader(buttonSelector, inputSelector, title, buttonText) {
    $(buttonSelector).click(function (e) {
      e.preventDefault();
      mediaUploader = wp.media.frames.file_frame = wp.media({
        title: title,
        button: {
          text: buttonText
        },
        multiple: false
      });
      mediaUploader.on('select', function () {
        var attachment = mediaUploader.state().get('selection').first().toJSON();
        // .val() alone fires no event, so the thumbnail handler above would not
        // see the new URL: trigger change explicitly.
        $(inputSelector).val(attachment.url).trigger('change');
        updatePreview();
      });
      mediaUploader.open();
    });
  }

  // Initialize media uploaders if elements exist
  if ($('#upload_fab_icon_button').length) {
    initMediaUploader(
      '#upload_fab_icon_button',
      '#custom_ai_chatbot_fab_icon',
      ninjaibot_admin_strings.choose_or_upload_fab_icon,
      ninjaibot_admin_strings.use_this_image
    );
  }

  if ($('#upload_bot_avatar_button').length) {
    initMediaUploader(
      '#upload_bot_avatar_button',
      '#custom_ai_chatbot_bot_avatar',
      ninjaibot_admin_strings.choose_or_upload_bot_avatar,
      ninjaibot_admin_strings.use_this_image
    );
  }

  if ($('#upload_user_avatar_button').length) {
    initMediaUploader(
      '#upload_user_avatar_button',
      '#custom_ai_chatbot_user_avatar',
      ninjaibot_admin_strings.choose_or_upload_user_avatar,
      ninjaibot_admin_strings.use_this_image
    );
  }

  if ($('#upload_side_avatar_button').length) {
    initMediaUploader(
      '#upload_side_avatar_button',
      '#custom_ai_chatbot_side_avatar',
      ninjaibot_admin_strings.choose_or_upload_side_avatar,
      ninjaibot_admin_strings.use_this_image
    );
  }

  if ($('#upload_topbar_icon_button').length) {
    initMediaUploader(
      '#upload_topbar_icon_button',
      '#custom_ai_chatbot_topbar_icon',
      ninjaibot_admin_strings.choose_or_upload_topbar_icon,
      ninjaibot_admin_strings.use_this_image
    );
  }

  if ($('#upload_operator_avatar_button').length) {
    initMediaUploader(
      '#upload_operator_avatar_button',
      '#ninjaibot-operator-avatar',
      ninjaibot_admin_strings.choose_or_upload_operator_avatar,
      ninjaibot_admin_strings.use_this_image
    );
  }

  // Notifications: uploading the audio file
  if ($('#upload_notification_sound_button').length) {
    $('#upload_notification_sound_button').click(function (e) {
      e.preventDefault();
      mediaUploader = wp.media.frames.file_frame = wp.media({
        title: ninjaibot_admin_strings.choose_or_upload_notification_sound,
        button: {
          text: ninjaibot_admin_strings.use_this_audio_file
        },
        multiple: false
      });
      mediaUploader.on('select', function () {
        var attachment = mediaUploader.state().get('selection').first().toJSON();
        $('#custom_ai_chatbot_notification_sound').val(attachment.url);
      });
      mediaUploader.open();
    });
  }
  // Provider-aware API settings UI.
  function updateRuntimeModelField() {
    var provider = $('#custom_ai_chatbot_provider').val() || 'openai';
    var runtimeModel;
    if (provider === 'mistral') {
      runtimeModel = $('select[name="custom_ai_chatbot_model_mistral"]').val();
    } else if (provider === 'anthropic') {
      runtimeModel = $('select[name="custom_ai_chatbot_model_anthropic"]').val();
    } else if (provider === 'grok') {
      runtimeModel = $('select[name="custom_ai_chatbot_model_grok"]').val();
    } else {
      runtimeModel = $('select[name="custom_ai_chatbot_model_openai"]').val();
    }
    $('#custom_ai_chatbot_model_runtime').val(runtimeModel || '');
  }

  function syncProviderRows() {
    var selectedProvider = $('#custom_ai_chatbot_provider').val() || 'openai';
    $('.ninjaibot-provider-row').each(function () {
      var rowProvider = $(this).data('provider');
      if (!rowProvider || rowProvider === selectedProvider) {
        $(this).show();
      } else {
        $(this).hide();
      }
    });

    // Embedding credentials can differ from the chat provider.
    $('#ninjaibot-embedding-key-row').show();

    updateRuntimeModelField();
  }

  if ($('#custom_ai_chatbot_provider').length) {
    syncProviderRows();
    $('#custom_ai_chatbot_provider').on('change', syncProviderRows);
    $('select[name="custom_ai_chatbot_model_openai"]').on('change', updateRuntimeModelField);
    $('select[name="custom_ai_chatbot_model_mistral"]').on('change', updateRuntimeModelField);
    $('select[name="custom_ai_chatbot_model_anthropic"]').on('change', updateRuntimeModelField);
    $('select[name="custom_ai_chatbot_model_grok"]').on('change', updateRuntimeModelField);
  }
  function normalizeToneValue(rawValue) {
    var n = parseInt(rawValue, 10);
    if (isNaN(n)) {
      return 0;
    }
    if (n < 0) {
      return -1;
    }
    if (n > 0) {
      return 1;
    }
    return 0;
  }

  // Labels come from data-negative/data-positive/data-neutral on the preview
  // element (set in base-prompt.php) so they are translatable via gettext.
  function applyTonePreview(previewSelector, rawValue) {
    var $el = $(previewSelector);
    if (!$el.length) {
      return;
    }
    var v = normalizeToneValue(rawValue);
    var label = v === -1 ? $el.data('negative') : (v === 1 ? $el.data('positive') : $el.data('neutral'));
    $el.text(label || 'neutral');
  }

  function updateTonePreview() {
    if (!$("#ninjaibot-tone-preview").length) {
      return;
    }

    applyTonePreview("#tone-preview-funny-serious", $("input[name=\"custom_ai_chatbot_tone_funny_serious\"]").val());
    applyTonePreview("#tone-preview-formal-casual", $("input[name=\"custom_ai_chatbot_tone_formal_casual\"]").val());
    applyTonePreview("#tone-preview-respectful-irreverent", $("input[name=\"custom_ai_chatbot_tone_respectful_irreverent\"]").val());
    applyTonePreview("#tone-preview-enthusiastic-matteroffact", $("input[name=\"custom_ai_chatbot_tone_enthusiastic_matteroffact\"]").val());
  }
  // Function to update character count (Base Prompt, Training Data)
  function updateCharCount(textareaId, counterId, maxLength) {
    var textLength = $(textareaId).val().length;
    // Over the limit the server refuses the text: block the save here, so
    // what was typed stays on the page instead of being lost.
    $(textareaId)[0].setCustomValidity(textLength > maxLength ? ($(textareaId).attr('data-limit-message') || ' ') : '');
    $(counterId).text(textLength + '/' + maxLength);
    if (textLength > maxLength) {
      $(counterId).css('color', 'red');
    } else {
      $(counterId).css('color', '');
    }
  }

  // Debounce on input event to prevent excessive calls during fast typing
  var debounceTimer;
  $('#custom_ai_chatbot_base_prompt').on('input', function () {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(function () {
      updateCharCount('#custom_ai_chatbot_base_prompt', '#base_prompt_char_count', basePromptMaxLength);
    }, 300);
  });

  // Counter for Base Prompt
  var basePromptMaxLength = 8000;
  if ($('#custom_ai_chatbot_base_prompt').length) {
    $('#custom_ai_chatbot_base_prompt').on('input', function () {
      updateCharCount('#custom_ai_chatbot_base_prompt', '#base_prompt_char_count', basePromptMaxLength);
    });
    // Initial update
    updateCharCount('#custom_ai_chatbot_base_prompt', '#base_prompt_char_count', basePromptMaxLength);
  }

  // Counter for Training Data
  var trainingDataMaxLength = 100000;
  if ($('#custom_ai_chatbot_training_data').length) {
    $('#custom_ai_chatbot_training_data').on('input', function () {
      updateCharCount('#custom_ai_chatbot_training_data', '#training_data_char_count', trainingDataMaxLength);
    });
    // Initial update
    updateCharCount('#custom_ai_chatbot_training_data', '#training_data_char_count', trainingDataMaxLength);
  }

  $("input[name=\"custom_ai_chatbot_tone_funny_serious\"], input[name=\"custom_ai_chatbot_tone_formal_casual\"], input[name=\"custom_ai_chatbot_tone_respectful_irreverent\"], input[name=\"custom_ai_chatbot_tone_enthusiastic_matteroffact\"]").on('input change', updateTonePreview);
  updateTonePreview();

  // "Restore default text" buttons: refill a field with the default value
  // carried in data-default-text. Used by the GDPR privacy notice, whose
  // textarea has no placeholder (a long grey default reads as real content).
  $(document).on('click', '.ninjaibot-restore-default', function () {
    var $button = $(this);
    var $target = $($button.attr('data-target'));
    if (!$target.length) {
      return;
    }

    // attr() rather than data(): data() coerces values that look like numbers
    // or JSON, and these carry arbitrary user-facing text.
    var defaultText = $button.attr('data-default-text') || '';
    var confirmText = $button.attr('data-confirm');
    if ($.trim($target.val()) !== '' && $target.val() !== defaultText && confirmText && !window.confirm(confirmText)) {
      return;
    }

    $target.val(defaultText).trigger('input').trigger('change').focus();
  });

  // Select All / Deselect All for the page picker are handled inline in
  // templates/admin/tabs/display-placement.php (checkbox list, not a select).

});
