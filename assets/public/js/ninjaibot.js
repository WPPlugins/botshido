(function ($) {
  'use strict';

  // Strict profile for AI replies and user-derived markup: no embeds, no
  // form controls (blocks prompt-injection phishing primitives).
  var SANITIZE_STRICT = {
    FORBID_TAGS: [ 'iframe', 'form', 'input', 'button', 'select', 'option', 'textarea', 'style' ],
    FORBID_ATTR: [ 'action', 'method', 'formaction', 'style' ]
  };

  // Permissive profile reserved for admin-authored content blocks, which may
  // legitimately embed iframes and lead-capture forms.
  var SANITIZE_BLOCK = {
    ADD_TAGS: [ 'iframe' ],
    ADD_ATTR: [ 'frameborder', 'allow', 'allowfullscreen' ]
  };

  var runtime = window.ninjaibot_runtime && window.ninjaibot_runtime.instances ? window.ninjaibot_runtime.instances : {};
  var fallbackConfig = window.ninjaibot_vars || {};
  var strings = window.ninjaibot_strings || {
    error_occurred: 'An error occurred.',
    reset_confirm: 'Reset the current conversation?',
    close_label: 'Close',
    disclaimer_title: 'AI Disclaimer',
    disclaimer_text: 'You are interacting with an AI system, not a human. It can make mistakes: verify important information independently.'
  };

  // --- Nonce recovery -------------------------------------------------------
  // Page caches serve logged-out visitors HTML that can be days old, while a
  // WordPress nonce lives at most 24 hours. check_ajax_referer() then answers
  // "-1" with HTTP 403 and every chat request fails. On that exact answer the
  // widget asks the server for a fresh nonce (uncached endpoint) and repeats
  // the request once. The fresh nonce is shared by all instances on the page.
  var latestNonce = '';
  var nonceRefreshRequest = null;

  function isNonceFailure(xhr) {
    return !!xhr && xhr.status === 403 && $.trim(String(xhr.responseText || '')) === '-1';
  }

  function withNonce(data, nonce) {
    if ($.isArray(data)) {
      var list = $.grep(data, function (field) { return !field || field.name !== 'nonce'; });
      list.push({ name: 'nonce', value: nonce });
      return list;
    }
    return $.extend({}, data, { nonce: nonce });
  }

  function refreshNonce(ajaxUrl) {
    // Concurrent failures share one refresh request.
    var request = nonceRefreshRequest;
    if (!request) {
      request = nonceRefreshRequest = $.ajax({
        url: ajaxUrl,
        method: 'POST',
        dataType: 'json',
        data: { action: 'ninjaibot_refresh_nonce' }
      }).then(function (response) {
        if (response && response.success && response.data && response.data.nonce) {
          latestNonce = String(response.data.nonce);
          return latestNonce;
        }
        return $.Deferred().reject().promise();
      });
      request.always(function () {
        nonceRefreshRequest = null;
      });
    }
    return request;
  }

  // Drop-in for $.ajax() on the plugin's own endpoints. Callers keep using
  // .done/.fail/.always; a nonce failure reaches .fail only when the refresh
  // itself fails, and then with the original xhr.
  function nonceAjax(config, settings) {
    var deferred = $.Deferred();
    var request = $.extend({ url: config.ajax_url, method: 'POST' }, settings);
    if (latestNonce) {
      config.nonce = latestNonce;
      request.data = withNonce(request.data, latestNonce);
    }

    $.ajax(request).done(function () {
      deferred.resolveWith(this, arguments);
    }).fail(function (xhr) {
      var failArgs = arguments;
      var failContext = this;
      if (!isNonceFailure(xhr)) {
        deferred.rejectWith(failContext, failArgs);
        return;
      }
      refreshNonce(request.url).done(function (nonce) {
        config.nonce = nonce;
        request.data = withNonce(request.data, nonce);
        $.ajax(request).done(function () {
          deferred.resolveWith(this, arguments);
        }).fail(function () {
          deferred.rejectWith(this, arguments);
        });
      }).fail(function () {
        deferred.rejectWith(failContext, failArgs);
      });
    });

    return deferred.promise();
  }

  function escapeMarkup(value) {
    return String(value || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  function safeUrlAttribute(value) {
    try {
      var parsed = new URL(String(value || ''), window.location.href);
      if (parsed.protocol !== 'https:' && parsed.protocol !== 'http:') {
        return '';
      }
      return escapeMarkup(parsed.href);
    } catch (e) {
      return '';
    }
  }

  function storageAvailable(type) {
    try {
      var storage = window[type];
      var x = '__ninjaibot_test__';
      storage.setItem(x, x);
      storage.removeItem(x);
      return true;
    } catch (e) {
      return false;
    }
  }

  function sanitizeHtml(html) {
    if (typeof DOMPurify === 'undefined') {
      return escapeMarkup(html);
    }
    return DOMPurify.sanitize(html || '', SANITIZE_STRICT);
  }

  function sanitizeBlockHtml(html) {
    if (typeof DOMPurify === 'undefined') {
      return escapeMarkup(html);
    }
    return DOMPurify.sanitize(html || '', SANITIZE_BLOCK);
  }

  function markdownToHtml(text) {
    if (typeof marked !== 'undefined' && marked.parse) {
      return marked.parse(text || '');
    }
    return $('<div>').text(text || '').html();
  }

  function generateSessionId() {
    if (window.crypto && window.crypto.getRandomValues) {
      var bytes = new Uint8Array(16);
      window.crypto.getRandomValues(bytes);
      return 'nib-' + Array.prototype.map.call(bytes, function (byte) {
        return ('0' + byte.toString(16)).slice(-2);
      }).join('');
    }

    return 'nib-' + Math.random().toString(36).slice(2) + Date.now().toString(36);
  }

  function createInstance($root, config) {
    var instanceId = config.instance_id || $root.data('instance-id') || ('ninjaibot-' + (config.chatbot_id || '0'));
    var storagePrefix = 'ninjaibot_chatbot_' + (config.chatbot_id || '0') + '_';
    var conversation = [];
    var isChatbotOpen = false;
    var teaserVisible = false;
    var chatOpenedOnPage = false;
    var firstUserMessageTracked = false;
    var switcher = config.switcher || {};
    var blockSwitchTargets = $.isArray(config.block_switch_targets) ? config.block_switch_targets.slice() : [];
    var switcherItems = $.isArray(switcher.chatbots) ? switcher.chatbots.slice() : [];
    var sessionId;
    switcher.count = parseInt(switcher.count || switcherItems.length || 0, 10);
    switcher.includes_current = parseInt(switcher.includes_current || 0, 10);
    switcher.available_count = parseInt(
      typeof switcher.available_count !== 'undefined'
        ? switcher.available_count
        : Math.max(0, switcherItems.length - (switcher.includes_current ? 1 : 0)),
      10
    );
    if (isNaN(switcher.available_count) || switcher.available_count < 0) {
      switcher.available_count = Math.max(0, switcherItems.length - (switcher.includes_current ? 1 : 0));
    }
    switcher.enabled = switcher.includes_current && switcher.count >= 2 && switcher.available_count > 0 ? 1 : 0;
    switcher.mode = switcher.enabled ? 'multi' : 'single';
    var gdprNoticeTemplate = '';
    var openingMessages = [];
    var openingMode = 'random';
    var notificationSound = null;
    var typingIndicatorEnabled = 0;
    var soundNotificationsEnabled = 0;
    var gdprEnabled = 0;
    var requireLogin = 0;
    var userLoggedIn = 0;
    var autoOpenEnabled = 0;
    var autoOpenDelay = 10;
    var pendingChatRequestId = 0;
    var pendingHistoryRequestId = 0;
    var activeDialog = null;
    var pendingBlockTimers = [];

    function key(name) {
      return storagePrefix + 'bot_' + (config.chatbot_id || 0) + '_' + name;
    }

    function getStore(type) {
      return storageAvailable(type) ? window[type] : null;
    }

    function getEl(id) {
      return $root.find('#' + id);
    }

    function closeDialog(result) {
      var dialog = activeDialog;

      if (!dialog) {
        return;
      }

      activeDialog = null;
      dialog.$backdrop.removeClass('is-visible').attr('aria-hidden', 'true').prop('hidden', true);
      $(document).off('keydown.ninjaibotDialog.' + instanceId);
      dialog.$confirm.off('.ninjaibotDialog');
      dialog.$cancel.off('.ninjaibotDialog');
      dialog.$backdrop.off('.ninjaibotDialog');

      if (dialog.restoreFocus && dialog.restoreFocus.length) {
        dialog.restoreFocus.trigger('focus');
      }

      if (typeof dialog.resolve === 'function') {
        dialog.resolve(!!result);
      }
    }

    function openConfirmDialog(message, options) {
      options = options || {};

      return new Promise(function (resolve) {
        var $backdrop = getEl('ninjaibot-dialog-backdrop');
        var $dialog = getEl('ninjaibot-dialog');
        var $title = getEl('ninjaibot-dialog-title');
        var $message = getEl('ninjaibot-dialog-message');
        var $confirm = getEl('ninjaibot-dialog-confirm');
        var $cancel = getEl('ninjaibot-dialog-cancel');

        if (!$backdrop.length || !$dialog.length) {
          resolve(window.confirm(message || strings.reset_confirm));
          return;
        }

        if (activeDialog) {
          closeDialog(false);
        }

        $title.text(options.title || strings.dialog_title || 'Confirm Action');
        $message.text(message || '');
        $confirm.text(options.confirmText || strings.confirm_label || 'Confirm');
        $cancel.text(options.cancelText || strings.cancel_label || 'Cancel');
        $confirm.show().prop('disabled', false);
        $backdrop.prop('hidden', false).attr('aria-hidden', 'false').addClass('is-visible');

        activeDialog = {
          $backdrop: $backdrop,
          $confirm: $confirm,
          $cancel: $cancel,
          restoreFocus: $(document.activeElement),
          resolve: resolve
        };

        $confirm.on('click.ninjaibotDialog', function () {
          closeDialog(true);
        });

        $cancel.on('click.ninjaibotDialog', function () {
          closeDialog(false);
        });

        $backdrop.on('click.ninjaibotDialog', function (event) {
          if (event.target === $backdrop.get(0)) {
            closeDialog(false);
          }
        });

        $(document).on('keydown.ninjaibotDialog.' + instanceId, function (event) {
          if (!activeDialog) {
            return;
          }

          if (event.key === 'Escape') {
            event.preventDefault();
            closeDialog(false);
          }
        });

        $confirm.trigger('focus');
      });
    }

    function openInfoDialog(message, options) {
      options = options || {};

      return new Promise(function (resolve) {
        var $backdrop = getEl('ninjaibot-dialog-backdrop');
        var $dialog = getEl('ninjaibot-dialog');
        var $title = getEl('ninjaibot-dialog-title');
        var $message = getEl('ninjaibot-dialog-message');
        var $confirm = getEl('ninjaibot-dialog-confirm');
        var $cancel = getEl('ninjaibot-dialog-cancel');

        if (!$backdrop.length || !$dialog.length) {
          window.alert(message || '');
          resolve(true);
          return;
        }

        if (activeDialog) {
          closeDialog(false);
        }

        $title.text(options.title || strings.disclaimer_title || 'AI Disclaimer');
        $message.text(message || '');
        $cancel.text(options.closeText || strings.close_label || 'Close');
        $confirm.hide().prop('disabled', true);
        $backdrop.prop('hidden', false).attr('aria-hidden', 'false').addClass('is-visible');

        activeDialog = {
          $backdrop: $backdrop,
          $confirm: $confirm,
          $cancel: $cancel,
          restoreFocus: $(document.activeElement),
          resolve: resolve
        };

        $cancel.on('click.ninjaibotDialog', function () {
          closeDialog(true);
        });

        $backdrop.on('click.ninjaibotDialog', function (event) {
          if (event.target === $backdrop.get(0)) {
            closeDialog(true);
          }
        });

        $(document).on('keydown.ninjaibotDialog.' + instanceId, function (event) {
          if (!activeDialog) {
            return;
          }

          if (event.key === 'Escape') {
            event.preventDefault();
            closeDialog(true);
          }
        });

        $cancel.trigger('focus');
      });
    }

    function getOrCreateSessionId() {
      var store = getStore('sessionStorage');
      if (!store) {
        return generateSessionId();
      }
      var value = store.getItem(key('session_id'));
      if (!value) {
        value = generateSessionId();
        store.setItem(key('session_id'), value);
      }
      return value;
    }

    function setSessionValue(name, value) {
      var store = getStore('sessionStorage');
      if (store) {
        store.setItem(key(name), value);
      }
    }

    function getSessionValue(name) {
      var store = getStore('sessionStorage');
      return store ? store.getItem(key(name)) : null;
    }

    function removeSessionValue(name) {
      var store = getStore('sessionStorage');
      if (store) {
        store.removeItem(key(name));
      }
    }

    function getTriggeredBlockIds() {
      var raw = getSessionValue('triggered_block_ids');
      if (!raw) { return []; }
      try { return JSON.parse(raw) || []; } catch (e) { return []; }
    }

    function addTriggeredBlockId(id) {
      var ids = getTriggeredBlockIds();
      if (id && ids.indexOf(id) === -1) {
        ids.push(id);
        setSessionValue('triggered_block_ids', JSON.stringify(ids));
      }
    }

    function getLocalValue(name) {
      var store = getStore('localStorage');
      return store ? store.getItem(key(name)) : null;
    }

    function setLocalValue(name, value) {
      var store = getStore('localStorage');
      if (store) {
        store.setItem(key(name), value);
      }
    }

    function hashOpeningMessage(text) {
      var s = String(text || '');
      var h = 5381;
      for (var i = 0; i < s.length; i++) {
        h = ((h << 5) + h) + s.charCodeAt(i);
        h = h & 0x7fffffff;
      }
      return h.toString(16);
    }

    function getOpeningVariant() {
      var existingVariant = getSessionValue('opening_variant');
      var existingMessage = getSessionValue('opening_message');
      var existingSlot = getSessionValue('opening_slot');
      var existingHash = getSessionValue('opening_hash');

      if (existingVariant && existingMessage !== null) {
        // Invalidate stale state: a stored message no longer in the list, or
        // an empty 'none' state saved before any opener was configured.
        var storedMessageMissing = existingMessage && openingMessages.length && openingMessages.indexOf(existingMessage) === -1;
        var storedEmptyButConfigured = !existingMessage && openingMessages.length > 0;
        if (storedMessageMissing || storedEmptyButConfigured) {
          removeSessionValue('opening_variant');
          removeSessionValue('opening_message');
          removeSessionValue('opening_slot');
          removeSessionValue('opening_hash');
        } else {
          return {
            variant: existingVariant,
            message: existingMessage,
            slot: existingSlot || '',
            hash: existingHash || ''
          };
        }
      }

      if (!openingMessages.length) {
        setSessionValue('opening_variant', 'none');
        setSessionValue('opening_message', '');
        setSessionValue('opening_slot', '');
        setSessionValue('opening_hash', '');
        return { variant: 'none', message: '', slot: '', hash: '' };
      }

      var idx = 0;
      if (openingMode === 'rotate') {
        var rotate = parseInt(getLocalValue('opening_rotate_idx') || '0', 10);
        idx = isNaN(rotate) ? 0 : Math.abs(rotate % openingMessages.length);
        setLocalValue('opening_rotate_idx', String((idx + 1) % openingMessages.length));
      } else {
        idx = Math.floor(Math.random() * openingMessages.length);
      }

      var slot = String(idx + 1);
      var selected = String(openingMessages[idx] || '');
      var hash = hashOpeningMessage(selected).slice(0, 8);
      var variant = 'msg_' + slot + '_h' + hash;

      setSessionValue('opening_variant', variant);
      setSessionValue('opening_message', selected);
      setSessionValue('opening_slot', slot);
      setSessionValue('opening_hash', hash);

      return { variant: variant, message: selected, slot: slot, hash: hash };
    }

    function getOpeningMessage() {
      var selectedMessage = getSessionValue('opening_message');
      if (selectedMessage !== null) {
        return selectedMessage;
      }
      return getOpeningVariant().message;
    }

    function getGdprConsentValue() {
      return getSessionValue('gdpr_consent') === 'true' ? '1' : '0';
    }

    // Returns true when the event is actually sent, false when it is
    // dropped (admin test page, or GDPR consent not yet given).
    function trackEvent(eventName, extra) {
      if (parseInt(config.is_admin_test || 0, 10) === 1) {
        return false;
      }
      if (gdprEnabled && getSessionValue('gdpr_consent') !== 'true') {
        return false;
      }

      var data = {
        action: 'ninjaibot_track_event',
        nonce: config.nonce,
        event_name: eventName,
        session_id: sessionId,
        variant: getSessionValue('opening_variant') || '',
        opener_slot: getSessionValue('opening_slot') || '',
        opener_hash: getSessionValue('opening_hash') || '',
        opener_text: getSessionValue('opening_message') || '',
        page_url: window.location.href,
        chatbot_id: config.chatbot_id || 0,
        gdpr_consent: getGdprConsentValue()
      };

      if (extra) {
        $.extend(data, extra);
      }

      nonceAjax(config, { data: data });
      return true;
    }

    function getSwitcherItem(chatbotId) {
      chatbotId = parseInt(chatbotId || 0, 10);
      for (var i = 0; i < switcherItems.length; i++) {
        if (parseInt(switcherItems[i].id || 0, 10) === chatbotId) {
          return switcherItems[i];
        }
      }
      for (var j = 0; j < blockSwitchTargets.length; j++) {
        if (parseInt(blockSwitchTargets[j].id || 0, 10) === chatbotId) { return blockSwitchTargets[j]; }
      }
      return null;
    }

    function getOrderedSwitcherItems() {
      if (!switcherItems.length) {
        return [];
      }
      return switcherItems.slice().sort(function (a, b) {
        return (parseInt(a.switcher_order || 100, 10) - parseInt(b.switcher_order || 100, 10));
      });
    }

    function getCurrentSwitcherIndex(ordered, currentId) {
      for (var i = 0; i < ordered.length; i++) {
        if (parseInt(ordered[i].id || 0, 10) === currentId) {
          return i;
        }
      }
      return -1;
    }

    function buildCurrentSwitcherItem() {
      return {
        id: config.chatbot_id || 0,
        name: config.name || config.bot_name || config.title || 'Chatbot',
        title: config.title || config.name || config.bot_name || 'Chatbot',
        bot_name: config.bot_name || config.name || 'Chatbot',
        bot_avatar: config.bot_avatar || '',
        fab_icon: config.fab_icon || '',
        default_fab_icon: config.default_fab_icon || '',
        switcher_order: config.switcher_order || 100,
        switcher_role: config.switcher_role || ''
      };
    }

    function setImageWithFallback($img, src, fallbackSrc, alt) {
      if (!$img || !$img.length) {
        return;
      }

      $img.off('error.ninjaibotFallback');
      if (fallbackSrc) {
        $img.on('error.ninjaibotFallback', function () {
          var $self = $(this);
          $self.off('error.ninjaibotFallback');
          if (fallbackSrc && $self.attr('src') !== fallbackSrc) {
            $self.attr('src', fallbackSrc);
          }
        });
      }

      $img.attr('src', src || fallbackSrc || '').attr('alt', alt);
    }

    function getSwitcherDisplayState(ordered, currentId) {
      var currentIndex = getCurrentSwitcherIndex(ordered, currentId);
      var state = {
        currentIndex: currentIndex,
        currentItem: null,
        prevItem: null,
        nextItem: null
      };

      if (!ordered.length) {
        state.currentItem = buildCurrentSwitcherItem();
        return state;
      }

      if (currentIndex >= 0) {
        state.currentItem = ordered[currentIndex];
        if (ordered.length > 2) {
          state.prevItem = ordered[(currentIndex - 1 + ordered.length) % ordered.length];
        }
        if (ordered.length > 1) {
          state.nextItem = ordered[(currentIndex + 1) % ordered.length];
        }
        return state;
      }

      state.currentItem = ordered[0];
      if (ordered.length > 2) {
        state.prevItem = ordered[ordered.length - 1];
      }
      if (ordered.length > 1) {
        state.nextItem = ordered[1];
      }

      return state;
    }

    function setFabCurrentBubble(item, showRole) {
      var $currentBubble = getEl('ninjaibot-fab').find('.ninjaibot-fab-bubble-current');
      var $currentIcon = getEl('ninjaibot-fab-icon');
      var label = item ? (item.name || item.bot_name || item.title || 'Chatbot') : 'Chatbot';
      var image = item ? (item.fab_icon || item.bot_avatar || item.default_fab_icon || config.default_fab_icon || '') : (config.default_fab_icon || '');
      var fallbackImage = item ? (item.default_fab_icon || config.default_fab_icon || '') : (config.default_fab_icon || '');
      var role = item ? (item.switcher_role || '') : '';

      $currentBubble.attr('title', label);
      if ($currentIcon.length) {
        setImageWithFallback($currentIcon, image, fallbackImage, label);
      }
      $currentBubble.find('.ninjaibot-fab-role-label').remove();
      if (showRole && role) {
        $('<span class="ninjaibot-fab-role-label"></span>').text(role).appendTo($currentBubble);
      }
    }

    function setFabBubble($bubble, item) {
      $bubble.empty()
        .toggleClass('is-visible', !!item)
        .removeAttr('data-chatbot-id')
        .removeAttr('title');

      if (!item) {
        return;
      }

      var role = item.switcher_role || '';
      $bubble.attr('data-chatbot-id', item.id || '').attr('title', item.name || item.bot_name || item.title || 'Chatbot');

      setImageWithFallback(
        $('<img class="ninjaibot-fab-bubble-image">').appendTo($bubble),
        item.fab_icon || item.bot_avatar || item.default_fab_icon || config.default_fab_icon || '',
        item.default_fab_icon || config.default_fab_icon || '',
        item.name || item.bot_name || item.title || 'Chatbot'
      );

      if (role) {
        $('<span class="ninjaibot-fab-role-label"></span>').text(role).appendTo($bubble);
      }
    }

    function updateFabSwitcherVisual() {
      var $fab = getEl('ninjaibot-fab');
      var ordered = getOrderedSwitcherItems();
      var $prevBubble = $fab.find('.ninjaibot-fab-bubble-prev');
      var $nextBubble = $fab.find('.ninjaibot-fab-bubble-next');
      var $switchButtons = $fab.find('.ninjaibot-fab-switch');
      var currentId = parseInt(config.chatbot_id || 0, 10);
      var availableCount = parseInt(switcher.available_count || 0, 10);
      var displayState = getSwitcherDisplayState(ordered, currentId);

      if (!$fab.length) {
        return;
      }

      if (!switcher.enabled || availableCount < 1 || !ordered.length) {
        $root.removeClass('has-multi-switcher');
        $fab.removeClass('fab-mode-multi').addClass('fab-mode-single');
        setFabCurrentBubble(buildCurrentSwitcherItem(), false);
        setFabBubble($prevBubble, null);
        setFabBubble($nextBubble, null);
        $switchButtons.attr('aria-hidden', 'true');
        return;
      }

      $root.addClass('has-multi-switcher');
      $fab.removeClass('fab-mode-single').addClass('fab-mode-multi');
      setFabCurrentBubble(displayState.currentItem || buildCurrentSwitcherItem(), true);
      setFabBubble($prevBubble, displayState.prevItem);
      setFabBubble($nextBubble, displayState.nextItem);
      $switchButtons.attr('aria-hidden', 'false');
    }

    function buildLoginNoticeHtml() {
      if (!requireLogin || userLoggedIn) {
        return '';
      }
      var message = $('<div>').text(config.login_message || '').html();
      var btnText = $('<div>').text(config.login_button_text || 'Log in').html();
      var loginUrl = config.login_url || '';
      return '<div id="ninjaibot-login-notice"><p>' + message + '</p>'
        + '<div id="ninjaibot-login-actions">'
        + '<a href="' + safeUrlAttribute(loginUrl) + '" class="ninjaibot-login-btn">' + btnText + '</a>'
        + '</div></div>';
    }

    function buildGdprNoticeHtml() {
      if (!gdprEnabled) {
        return '';
      }

      var message = $('<div>').text(config.gdpr_message || '').html().replace(/\n/g, '<br>');
      var html = '<div id="ninjaibot-gdpr-notice"><p>' + message + '</p><div id="ninjaibot-gdpr-actions">';
      if (config.gdpr_privacy_url) {
        html += '<a href="' + safeUrlAttribute(config.gdpr_privacy_url) + '" target="_blank" rel="noopener noreferrer">Privacy Policy</a>';
      }
      html += '<button id="ninjaibot-gdpr-decline-button">' + $('<div>').text(config.gdpr_decline_button_text || 'Decline').html() + '</button>';
      html += '<button id="ninjaibot-gdpr-consent-button">' + $('<div>').text(config.gdpr_consent_button_text || 'Accept').html() + '</button>';
      html += '</div></div>';
      return html;
    }

    function updateStaticUi() {
      $root.attr('data-chatbot-id', config.chatbot_id || 0);
      getEl('ninjaibot-fab').attr('data-chatbot-id', config.chatbot_id || 0).css('background-color', config.topbar_bg_color || '');
      setImageWithFallback(getEl('ninjaibot-fab-icon'), config.fab_icon || '', config.default_fab_icon || '', config.title || config.bot_name || 'Chatbot');
      getEl('ninjaibot-title').text(config.title || config.bot_name || 'Chatbot');
      getEl('ninjaibot-user-input').attr('placeholder', config.input_placeholder || 'Type a message...');
      getEl('ninjaibot-header').css('background-color', config.topbar_bg_color || '');
      getEl('ninjaibot-typing-indicator').find('.ninjaibot-avatar').attr('src', config.bot_avatar || '');
      getEl('ninjaibot-typing-indicator').find('.ninjaibot-message-name').text(config.bot_name || 'Bot');

      if (getEl('ninjaibot-topbar-icon').length && config.topbar_icon) {
        getEl('ninjaibot-topbar-icon').attr('src', config.topbar_icon);
      }
      if (getEl('ninjaibot-side-avatar').length && config.side_avatar) {
        getEl('ninjaibot-side-avatar').attr('src', config.side_avatar);
      }

      updateFabSwitcherVisual();
    }

    function rebuildQuickQuestions() {
      var $bar = getEl('ninjaibot-quick-questions-bar');
      if (!$bar.length) {
        return;
      }

      var questions = getAvailableQuickQuestions();
      var $label = getEl('ninjaibot-quick-questions-label');
      var $list = getEl('ninjaibot-quick-questions-list');

      $label.text(config.quick_questions_label || 'Quick Questions');
      $bar.css({
        backgroundColor: config.quick_questions_bar_bg_color || '',
        color: config.quick_questions_bar_text_color || ''
      });
      $list.empty();

      $.each(questions, function (_, question) {
        var text = (question && typeof question === 'object') ? (question.text || '') : String(question);
        var blockId = (question && typeof question === 'object') ? (question.block_id || '') : '';
        if (!text) { return; }
        var $item = $('<div class="ninjaibot-quick-question" role="menuitem" tabindex="-1"></div>')
          .text(text)
          .css({
            backgroundColor: config.quick_questions_item_bg_color || '',
            color: config.quick_questions_item_text_color || ''
          });
        if (blockId) {
          $item.attr('data-block-id', blockId);
        }
        $item.appendTo($list);
      });

      // Re-append handoff button if handoff is enabled and not yet active.
      var hcfg = getHandoffConfig();
      if (hcfg && !handoffActive) {
        var $existingHandoff = $list.find('#ninjaibot-handoff-btn');
        if (!$existingHandoff.length) {
          var handoffLabel = hcfg.button_label || 'Talk to a human';
          $('<div class="ninjaibot-quick-question ninjaibot-quick-question-handoff" id="ninjaibot-handoff-btn" role="menuitem" tabindex="-1"></div>')
            .html('<span class="ninjaibot-handoff-icon" aria-hidden="true">👤</span> ' + escapeHtml(handoffLabel))
            .appendTo($list);
        }
      }

      if (questions.length || hcfg) {
        $bar.show();
      } else {
        $bar.hide();
      }
    }

    function applyActiveChatbot(chatbotSettings) {
      if (!chatbotSettings) {
        return;
      }

      $.extend(config, chatbotSettings);
      openingMessages = $.isArray(config.opening_messages) ? config.opening_messages : [];
      openingMode = config.opening_message_mode || 'random';
      gdprEnabled = parseInt(config.gdpr_enabled || 0, 10);
      requireLogin = parseInt(config.require_login || 0, 10);
      userLoggedIn = parseInt(config.user_logged_in || 0, 10);
      typingIndicatorEnabled = parseInt(config.typing_indicator_enabled || 0, 10);
      soundNotificationsEnabled = parseInt(config.sound_notifications_enabled || 0, 10);
      autoOpenEnabled = parseInt(config.auto_open_enabled || 0, 10);
      autoOpenDelay = parseInt(config.auto_open_delay || 10, 10);
      notificationSound = config.notification_sound ? new Audio(config.notification_sound) : null;
      // Stop typing at the configured limit instead of silently cutting the
      // message at send time (the server applies the same cap).
      getEl('ninjaibot-user-input').attr('maxlength', parseInt(config.max_message_length || 500, 10));
      gdprNoticeTemplate = buildGdprNoticeHtml();
      updateStaticUi();
      sessionId = getOrCreateSessionId();
      // Restore any persisted handoff state for this chatbot before the quick
      // questions are rebuilt, so the handoff button reflects the real state.
      restoreHandoffState();
      rebuildQuickQuestions();
    }

    function renderSwitcher() {
      updateFabSwitcherVisual();
    }

    function renderSwitcherStack() {
      var $track = $root.find('.ninjaibot-switcher-track');
      var ordered;
      var currentId;
      var displayState;
      var availableCount = parseInt(switcher.available_count || 0, 10);

      if (!$track.length) {
        return;
      }

      ordered = getOrderedSwitcherItems();
      currentId = parseInt(config.chatbot_id || 0, 10);
      displayState = getSwitcherDisplayState(ordered, currentId);

      if (!switcher.enabled || availableCount < 1 || !ordered.length) {
        $track.empty();
        appendSwitcherBubble($track, null, 'is-prev');
        appendSwitcherBubble($track, buildCurrentSwitcherItem(), 'is-current');
        appendSwitcherBubble($track, null, 'is-next');
        return;
      }

      $track.empty();
      appendSwitcherBubble($track, displayState.prevItem, 'is-prev');
      appendSwitcherBubble($track, displayState.currentItem, 'is-current');
      appendSwitcherBubble($track, displayState.nextItem, 'is-next');
      $root.find('.ninjaibot-switcher').removeClass('is-rotating-left is-rotating-right');
    }
    function appendSwitcherBubble($track, item, positionClass) {
      if (!item) {
        $('<span class="ninjaibot-switcher-bubble is-empty ' + positionClass + '" aria-hidden="true"></span>').appendTo($track);
        return;
      }

      $('<button type="button" class="ninjaibot-switcher-bubble ' + positionClass + '"></button>')
        .attr('data-chatbot-id', item.id)
        .attr('title', item.name || item.bot_name || item.title || 'Chatbot')
        .toggleClass('is-active', positionClass === 'is-current')
        .append($('<img>', { src: item.bot_avatar || item.fab_icon || '', alt: item.name || 'Chatbot' }))
        .appendTo($track);
    }

    function switchChatbot(targetChatbotId, direction) {
      var target = getSwitcherItem(targetChatbotId);
      if (!target || parseInt(target.id || 0, 10) === parseInt(config.chatbot_id || 0, 10)) {
        return;
      }

      // Infer direction from switcher order when not explicitly provided.
      if (!direction) {
        var orderedForDir = getOrderedSwitcherItems();
        var currentIdxDir = getCurrentSwitcherIndex(orderedForDir, parseInt(config.chatbot_id || 0, 10));
        var targetIdxDir  = getCurrentSwitcherIndex(orderedForDir, parseInt(targetChatbotId, 10));
        if (currentIdxDir >= 0 && targetIdxDir >= 0) {
          direction = targetIdxDir > currentIdxDir ? 'next' : 'prev';
        }
      }

      // Animate the FAB bubbles.
      var $fab = getEl('ninjaibot-fab');
      if (direction) {
        var animClass = direction === 'next' ? 'is-switching-next' : 'is-switching-prev';
        $fab.removeClass('is-switching-next is-switching-prev').addClass(animClass);
        var animCleanupTimer = window.setTimeout(function () {
          $fab.removeClass('is-switching-next is-switching-prev');
        }, 400);
        $fab.one('animationend.ninjaibotSwitch', function () {
          window.clearTimeout(animCleanupTimer);
          $fab.removeClass('is-switching-next is-switching-prev').off('animationend.ninjaibotSwitch');
        });
      }

      hideTeaserBubble();
      cancelPendingBlockTimers();
      pendingChatRequestId += 1;
      pendingHistoryRequestId += 1;
      getEl('ninjaibot-typing-indicator').hide();
      conversation = [];
      firstUserMessageTracked = false;
      applyActiveChatbot(target);
      renderSwitcherStack();
      getEl('ninjaibot-chat-window').html((buildLoginNoticeHtml() || '') + (gdprNoticeTemplate || ''));
      loadChatHistory();

      if (isChatbotOpen) {
        if (gdprEnabled) {
          if (getSessionValue('gdpr_consent') === 'true') {
            getEl('ninjaibot-gdpr-notice').remove();
            enableChatbot();
          } else {
            getEl('ninjaibot-gdpr-notice').show();
            getEl('ninjaibot-user-input').prop('disabled', true);
            getEl('ninjaibot-send-button').prop('disabled', true);
            getEl('ninjaibot-quick-questions-bar').hide();
          }
        } else {
          enableChatbot();
        }
      } else if (autoOpenEnabled) {
        window.setTimeout(showTeaserBubble, 300);
      }
    }

    function cycleChatbot(direction) {
      var ordered = getOrderedSwitcherItems();
      var currentId;
      var index;

      if (!switcher.enabled || !ordered.length || parseInt(switcher.available_count || 0, 10) < 1) {
        return;
      }

      currentId = parseInt(config.chatbot_id || 0, 10);
      index = getCurrentSwitcherIndex(ordered, currentId);

      if (index < 0) {
        if (direction === 'prev') {
          switchChatbot((ordered.length > 1 ? ordered[ordered.length - 1] : ordered[0]).id, 'prev');
        } else {
          switchChatbot(ordered[0].id, 'next');
        }
        return;
      }

      if (ordered.length < 2) {
        return;
      }

      if (direction === 'prev') {
        switchChatbot(ordered[(index - 1 + ordered.length) % ordered.length].id, 'prev');
      } else {
        switchChatbot(ordered[(index + 1) % ordered.length].id, 'next');
      }
    }
    function hideTeaserBubble() {
      $root.find('.ninjaibot-teaser').remove();
      teaserVisible = false;
    }

    // Closed by the visitor: stays closed for the rest of the session.
    function dismissTeaserBubble() {
      setSessionValue('teaser_dismissed', 'true');
      hideTeaserBubble();
    }

    function hasUserMessages() {
      return ($.isArray(conversation) && conversation.some(function (entry) {
        return entry && entry.role === 'user';
      })) || getEl('ninjaibot-chat-window').find('.ninjaibot-user-message').length > 0;
    }

    function showTeaserBubble() {
      if (isChatbotOpen || teaserVisible || !autoOpenEnabled) {
        return;
      }
      // The teaser invites visitors who have not talked to the bot yet: not
      // after they wrote, dismissed it, or opened the chat on this page.
      if (chatOpenedOnPage || getSessionValue('teaser_dismissed') === 'true' || hasUserMessages()) {
        return;
      }

      var opening = getOpeningVariant();
      if (!opening.message) {
        return;
      }

      var teaserHtml = '<div class="ninjaibot-teaser" role="button" tabindex="0"><span class="ninjaibot-teaser-text"></span><button type="button" class="ninjaibot-teaser-close" aria-label="' + escapeHtml(strings.close_label || 'Close') + '">&times;</button></div>';
      $root.append(teaserHtml);
      $root.find('.ninjaibot-teaser-text').text(opening.message);
      teaserVisible = true;
      setSessionValue('teaser_shown', 'true');
      // Track one impression per browser session, not one per pageview:
      // with auto-open enabled every single pageview would otherwise fire
      // an uncacheable admin-ajax POST (full WP boot + rate-limiter queries
      // + INSERT), effectively doubling PHP traffic on busy sites. The
      // funnel (impression -> click/open) stays meaningful per session.
      // The flag is set only when the event was actually sent, otherwise a
      // drop (e.g. missing GDPR consent or admin preview) would lose the
      // impression for the whole session.
      if (getSessionValue('teaser_impression_tracked') !== 'true' && trackEvent('teaser_impression')) {
        setSessionValue('teaser_impression_tracked', 'true');
      }
    }

    function playNotification() {
      if (notificationSound && soundNotificationsEnabled === 1) {
        try {
          notificationSound.currentTime = 0;
          notificationSound.play();
        } catch (e) {
        }
      }
    }

    function addMessage(role, name, avatar, content, isHtml, skipPersist) {
      var cssClass = role === 'user' ? 'ninjaibot-user-message' : 'ninjaibot-bot-message';
      var body = isHtml ? sanitizeHtml(content) : sanitizeHtml(markdownToHtml(content));
      var html = '<div class="ninjaibot-chat-message ' + cssClass + '"><div class="ninjaibot-message-header"><img src="' + safeUrlAttribute(avatar) + '" class="ninjaibot-avatar"><strong class="ninjaibot-message-name">' + escapeHtml(name || '') + '</strong></div><div class="ninjaibot-message-content">' + body + '</div></div>';
      getEl('ninjaibot-chat-window').append(html);
      scrollChatToBottom();
      if (!skipPersist) {
        saveChatHistory();
      }
      if (role === 'assistant' && !skipPersist) {
        playNotification();
      }
    }

    function showFlowButtons(options) {
      removeFlowButtons();
      var $bar = $('<div class="ninjaibot-flow-buttons" role="group"></div>');
      $.each(options, function (_, label) {
        $('<button type="button" class="ninjaibot-flow-btn"></button>')
          .text(label)
          .on('click', function () {
            var chosen = $(this).text();
            removeFlowButtons();
            getEl('ninjaibot-user-input').val(chosen);
            sendMessage();
          })
          .appendTo($bar);
      });
      getEl('ninjaibot-chat-window').append($bar);
      scrollChatToBottom();
    }

    function removeFlowButtons() {
      getEl('ninjaibot-chat-window').find('.ninjaibot-flow-buttons').remove();
    }

    function addBlockMessage(blockHtml, historyText) {
      if (historyText) {
        conversation.push({ role: 'assistant', content: historyText });
      }
      var html = '<div class="ninjaibot-chat-message ninjaibot-bot-message"><div class="ninjaibot-message-header"><img src="' + safeUrlAttribute(config.bot_avatar) + '" class="ninjaibot-avatar"><strong class="ninjaibot-message-name">' + escapeHtml(config.bot_name || '') + '</strong></div><div class="ninjaibot-content-block">' + sanitizeBlockHtml(blockHtml) + '</div></div>';
      getEl('ninjaibot-chat-window').append(html);
      scrollChatToBottom();
      injectSessionIdIntoLeadForms(getEl('ninjaibot-chat-window'));
      saveChatHistory();
    }

    function scrollChatToBottom() {
      var $window = getEl('ninjaibot-chat-window');
      if ($window.length) {
        $window.scrollTop($window[0].scrollHeight);
      }
    }

    function enableChatbot() {
      getEl('ninjaibot-user-input').prop('disabled', false);
      getEl('ninjaibot-send-button').prop('disabled', false);
      if (getEl('ninjaibot-quick-questions-bar').length && (($.isArray(config.quick_questions) ? config.quick_questions.length : 0) || getHandoffConfig())) {
        getEl('ninjaibot-quick-questions-bar').show().attr('aria-expanded', 'false');
        getEl('ninjaibot-quick-questions-list').hide();
      }
      if (!getSessionValue('chat_initialized')) {
        displayInitialBotMessageIfNeeded();
        setSessionValue('chat_initialized', 'true');
      }
      getEl('ninjaibot-user-input').trigger('focus');
    }

    function hasOpeningMessageInConversation(openingMessage) {
      if (!openingMessage || !$.isArray(conversation)) {
        return false;
      }

      return conversation.some(function (entry) {
        return entry && entry.role === 'assistant' && entry.content === openingMessage;
      });
    }

    function ensureOpeningMessageInConversation() {
      var openingMessage = getOpeningMessage();
      if (!openingMessage || hasOpeningMessageInConversation(openingMessage)) {
        return;
      }

      conversation.unshift({ role: 'assistant', content: openingMessage });
    }

    function syncConversationTrackingState() {
      firstUserMessageTracked = $.isArray(conversation) && conversation.some(function (entry) {
        return entry && entry.role === 'user' && entry.content;
      });
    }

    function renderConversationFromState() {
      getEl('ninjaibot-chat-window').html((buildLoginNoticeHtml() || '') + (gdprNoticeTemplate || ''));

      $.each(conversation, function (_, entry) {
        if (!entry || !entry.role || !entry.content) {
          return;
        }

        if (entry.role === 'user') {
          addMessage('user', config.user_name, config.user_avatar, entry.content, false, true);
        } else if (entry.role === 'assistant') {
          addMessage('assistant', config.bot_name, config.bot_avatar, entry.content, false, true);
        } else if (entry.role === 'operator') {
          addOperatorMessage(entry.content, entry.operator_name || '');
        }
      });

      if (gdprEnabled && getSessionValue('gdpr_consent') !== 'true') {
        getEl('ninjaibot-gdpr-notice').show();
      } else {
        getEl('ninjaibot-chat-window').find('#ninjaibot-gdpr-notice').remove();
      }

      injectSessionIdIntoLeadForms(getEl('ninjaibot-chat-window'));
      scrollChatToBottom();
    }

    function fetchConversationHistory() {
      var requestChatbotId;
      var requestToken;

      if (!sessionId) {
        return;
      }

      if (gdprEnabled && getSessionValue('gdpr_consent') !== 'true') {
        return;
      }

      requestChatbotId = parseInt(config.chatbot_id || 0, 10);
      pendingHistoryRequestId += 1;
      requestToken = pendingHistoryRequestId;

      nonceAjax(config, {
        url: config.ajax_url,
        method: 'POST',
        dataType: 'json',
        data: {
          action: 'ninjaibot_get_conversation_history',
          nonce: config.nonce,
          session_id: sessionId,
          chatbot_id: requestChatbotId,
          gdpr_consent: getGdprConsentValue()
        }
      }).done(function (response) {
        if (requestToken !== pendingHistoryRequestId || requestChatbotId !== parseInt(config.chatbot_id || 0, 10)) {
          return;
        }

        if (!response || !response.success || !response.data || !$.isArray(response.data.conversation) || !response.data.conversation.length) {
          return;
        }

        conversation = response.data.conversation;
        ensureOpeningMessageInConversation();
        syncConversationTrackingState();
        renderConversationFromState();
        setSessionValue('initial_message_displayed', 'true');
        saveChatHistory();

        // The server is authoritative on open handoffs: resume operator mode
        // when the fetched conversation belongs to a pending/active handoff.
        if (response.data.handoff_status === 'pending' || response.data.handoff_status === 'active') {
          handoffActive    = true;
          handoffStartedAt = handoffStartedAt || Date.now();
          handoffOpCount   = 0;
          $.each(conversation, function (_, entry) {
            if (entry && entry.role === 'operator') { handoffOpCount += 1; }
          });
          saveHandoffState();
          rebuildQuickQuestions();
          startHandoffPolling();
        }
      });
    }
    function displayInitialBotMessageIfNeeded() {
      var openingMessage = getOpeningMessage();
      var alreadyDisplayed = getSessionValue('initial_message_displayed');
      var hasConversationEntries = $.isArray(conversation) && conversation.length > 0;
      var hasRenderedMessages = getEl('ninjaibot-chat-window').find('.ninjaibot-chat-message').length > 0;

      if (alreadyDisplayed && !getSessionValue('chat_history_v2')) {
        removeSessionValue('initial_message_displayed');
        alreadyDisplayed = null;
      }

      if (alreadyDisplayed && !hasConversationEntries && !hasRenderedMessages) {
        removeSessionValue('initial_message_displayed');
        alreadyDisplayed = null;
      }

      if (alreadyDisplayed || !openingMessage) {
        return;
      }

      ensureOpeningMessageInConversation();

      var initialMsgHtml = '<div class="ninjaibot-chat-message ninjaibot-bot-message"><div class="ninjaibot-message-header"><img src="' + safeUrlAttribute(config.bot_avatar) + '" class="ninjaibot-avatar"><strong class="ninjaibot-message-name">' + escapeHtml(config.bot_name || '') + '</strong></div><div class="ninjaibot-message-content">' + sanitizeHtml(markdownToHtml(openingMessage)) + '</div></div>';
      if (getEl('ninjaibot-gdpr-notice').length) {
        getEl('ninjaibot-gdpr-notice').before(initialMsgHtml);
      } else {
        getEl('ninjaibot-chat-window').append(initialMsgHtml);
      }

      setSessionValue('initial_message_displayed', 'true');
      scrollChatToBottom();
      saveChatHistory();
    }

    function openChatbot() {
      hideTeaserBubble();
      getOpeningVariant();
      getEl('ninjaibot-modal').show();
      getEl('ninjaibot-fab').removeClass('fab-animated fab-animation-continuous fab-animation-intermittent fab-animation-move').hide();
      isChatbotOpen = true;
      chatOpenedOnPage = true;
      trackEvent('chat_open');
      displayInitialBotMessageIfNeeded();

      if (requireLogin && !userLoggedIn) {
        getEl('ninjaibot-login-notice').show();
        getEl('ninjaibot-user-input').prop('disabled', true);
        getEl('ninjaibot-send-button').prop('disabled', true);
        getEl('ninjaibot-quick-questions-bar').hide();
      } else if (gdprEnabled) {
        if (getSessionValue('gdpr_consent') === 'true') {
          getEl('ninjaibot-gdpr-notice').remove();
          enableChatbot();
        } else {
          getEl('ninjaibot-gdpr-notice').show();
          getEl('ninjaibot-user-input').prop('disabled', true);
          getEl('ninjaibot-send-button').prop('disabled', true);
          getEl('ninjaibot-quick-questions-bar').hide();
        }
      } else {
        enableChatbot();
      }
      // History is restored while the window is hidden, where scrolling has no
      // effect: show the latest message now that it has a height. Without
      // consent stay at the top, where the restored privacy notice is.
      if ((!gdprEnabled || getSessionValue('gdpr_consent') === 'true') && getEl('ninjaibot-chat-window').find('.ninjaibot-user-message').length) {
        scrollChatToBottom();
      }
      $root.trigger('ninjaibot:opened');
    }

    function closeChatbot() {
      getEl('ninjaibot-modal').hide();
      getEl('ninjaibot-fab').show();
      if (parseInt(config.fab_animation_enabled || 0, 10) === 1) {
        getEl('ninjaibot-fab').addClass('fab-animated');
        if (config.fab_animation_type === 'continuous') {
          getEl('ninjaibot-fab').addClass('fab-animation-continuous');
        } else if (config.fab_animation_type === 'intermittent') {
          getEl('ninjaibot-fab').addClass('fab-animation-intermittent');
        } else if (config.fab_animation_type === 'move') {
          getEl('ninjaibot-fab').addClass('fab-animation-move');
        }
      }
      isChatbotOpen = false;
      getEl('ninjaibot-fab').trigger('focus');
      $root.trigger('ninjaibot:closed');
    }

    function resetConversation() {
      cancelPendingBlockTimers();
      clearHandoffState();
      pendingChatRequestId += 1;
      pendingHistoryRequestId += 1;
      conversation = [];
      removeSessionValue('chat_history_v2');
      removeSessionValue('conversation');
      removeSessionValue('chat_initialized');
      removeSessionValue('initial_message_displayed');
      removeSessionValue('session_id');
      // Reset conversation data only; the chatbot-scoped privacy choice remains valid.
      removeSessionValue('opening_variant');
      removeSessionValue('opening_message');
      removeSessionValue('opening_slot');
      removeSessionValue('opening_hash');
      removeSessionValue('triggered_block_ids');
      firstUserMessageTracked = false;
      hideTeaserBubble();
      sessionId = getOrCreateSessionId();
      getEl('ninjaibot-typing-indicator').hide();
      getEl('ninjaibot-chat-window').html((buildLoginNoticeHtml() || '') + (gdprNoticeTemplate || ''));

      if (gdprEnabled && getSessionValue('gdpr_consent') !== 'true') {
        getEl('ninjaibot-gdpr-notice').show();
        getEl('ninjaibot-user-input').prop('disabled', true);
        getEl('ninjaibot-send-button').prop('disabled', true);
        getEl('ninjaibot-quick-questions-bar').hide();
        displayInitialBotMessageIfNeeded();
        saveChatHistory();
        return;
      }

      getEl('ninjaibot-gdpr-notice').remove();
      displayInitialBotMessageIfNeeded();
      enableChatbot();
    }

    function openDisclaimerDialog() {
      var $link = getEl('ninjaibot-disclaimer-link');
      var title = $link.data('disclaimer-title') || strings.disclaimer_title || 'AI Disclaimer';
      var message = $link.data('disclaimer-message') || strings.disclaimer_text || '';

      openInfoDialog(message, {
        title: title,
        closeText: strings.close_label || 'Close'
      });
    }

    function saveChatHistory() {
      var store = getStore('sessionStorage');
      if (!store) {
        return;
      }
      store.setItem(key('chat_history_v2'), getEl('ninjaibot-chat-window').html());
      store.setItem(key('conversation'), JSON.stringify(conversation));
    }

    function loadChatHistory() {
      var history = getSessionValue('chat_history_v2');
      var conv = getSessionValue('conversation');
      var restoredConversation = false;

      if (conv) {
        try {
          conversation = JSON.parse(conv) || [];
          restoredConversation = $.isArray(conversation) && conversation.length > 0;
        } catch (e) {
          conversation = [];
        }
      }

      if (history) {
        // Re-sanitize through DOMPurify before restoring from sessionStorage.
        // The block profile is used because the saved window snapshot can
        // contain admin-authored blocks (iframes, lead forms); AI replies in
        // the snapshot were already strict-sanitized before being persisted.
        getEl('ninjaibot-chat-window').html(sanitizeBlockHtml(history));
        injectSessionIdIntoLeadForms(getEl('ninjaibot-chat-window'));
        if (getSessionValue('gdpr_consent') === 'true') {
          getEl('ninjaibot-chat-window').find('#ninjaibot-gdpr-notice').remove();
        } else if (gdprEnabled && gdprNoticeTemplate && !getEl('ninjaibot-chat-window').find('#ninjaibot-gdpr-notice').length) {
          // The saved snapshot may predate the GDPR notice (or its consent was
          // lost): without the notice the input would stay disabled with no way
          // to give consent.
          getEl('ninjaibot-chat-window').prepend(gdprNoticeTemplate);
        }
        if (restoredConversation) {
          ensureOpeningMessageInConversation();
          syncConversationTrackingState();
          saveChatHistory();
        } else {
          firstUserMessageTracked = getEl('ninjaibot-chat-window').find('.ninjaibot-user-message').length > 0;
        }
        scrollChatToBottom();
      } else if (restoredConversation) {
        ensureOpeningMessageInConversation();
        syncConversationTrackingState();
        renderConversationFromState();
        setSessionValue('initial_message_displayed', 'true');
        saveChatHistory();
      } else {
        removeSessionValue('initial_message_displayed');
        firstUserMessageTracked = false;
        fetchConversationHistory();
      }
    }

    function injectSessionIdIntoLeadForms($scope) {
      $scope.find('form').each(function () {
        var $form = $(this);
        var $legacyInput = $form.find('input[name="session_id"]');
        var $leadInput = $form.find('input[name="ninjaibot_session_id"]');

        if ($legacyInput.length) {
          $legacyInput.val(sessionId);
        } else {
          $('<input>', { type: 'hidden', name: 'session_id', value: sessionId }).appendTo($form);
        }

        if ($leadInput.length) {
          $leadInput.val(sessionId);
        } else {
          $('<input>', { type: 'hidden', name: 'ninjaibot_session_id', value: sessionId }).appendTo($form);
        }
      });
    }

    function renderLeadFormFeedback($form, message, type) {
      var cssClass = type === 'error' ? 'error' : 'success';
      var safeMessage = $.trim(message || '');
      var $container = $form.closest('.ninjaibot-lead-collector, .ninjaibot-lead-collect');
      var html;

      $container.find('.ninjaibot-lead-feedback').remove();

      if (!safeMessage) {
        return;
      }

      html = '<div class="ninjaibot-lead-feedback ' + cssClass + '">' + $('<div>').text(safeMessage).html() + '</div>';

      if (type === 'success') {
        $form.hide();
        $container.append(html);
      } else {
        $form.before(html);
      }
    }

    function cancelPendingBlockTimers() {
      while (pendingBlockTimers.length) {
        window.clearTimeout(pendingBlockTimers.pop());
      }
    }

    function fetchBlockHtml(blockId, delayMs) {
      var requestChatbotId = parseInt(config.chatbot_id || 0, 10);
      nonceAjax(config, {
        url: config.ajax_url,
        method: 'POST',
        dataType: 'json',
        data: {
          action: 'ninjaibot_get_block_html',
          nonce: config.nonce,
          block_id: blockId,
          session_id: sessionId,
          chatbot_id: requestChatbotId,
          gdpr_consent: getGdprConsentValue(),
        }
      }).done(function (response) {
        if (parseInt(config.chatbot_id || 0, 10) !== requestChatbotId) {
          return;
        }
        if (response && response.success && response.data && response.data.flow_reply) {
          var flowReply = response.data.flow_reply;
          var flowOptions = response.data.flow_step_options || [];
          var flowBlockId = response.data.flow_block_id || blockId;
          conversation.push({ role: 'assistant', content: flowReply });
          addMessage('assistant', config.bot_name, config.bot_avatar, flowReply, false);
          if (flowOptions.length) {
            showFlowButtons(flowOptions);
          }
          if (parseInt(response.data.display_once || 0, 10) && flowBlockId) {
            addTriggeredBlockId(flowBlockId);
          }
          return;
        }
        if (response && response.success && response.data && response.data.html) {
          var delay = parseInt(delayMs || (response.data.display_delay_ms || 0), 10);
          if (delay > 0) {
            var timerId = window.setTimeout(function () {
              if (parseInt(config.chatbot_id || 0, 10) === requestChatbotId) {
                addBlockMessage(response.data.html, response.data.history_text);
              }
            }, delay);
            pendingBlockTimers.push(timerId);
          } else {
            addBlockMessage(response.data.html, response.data.history_text);
          }
        }
      });
    }

    // Re-show the (collapsed) bar after a request completes, when it has quick
    // questions or the handoff button. Shared by typed messages and by quick
    // questions linked to a block/flow, which hide the bar while loading.
    function restoreQuickQuestionsBar() {
      var hasQuickQuestions = getAvailableQuickQuestions().length;
      var hasHandoffButton  = !!getHandoffConfig() && !handoffActive;
      if (getEl('ninjaibot-quick-questions-bar').length && (hasQuickQuestions || hasHandoffButton)) {
        // Reduced mode: open the list, it is what the visitor can still use.
        if (aiPaused) {
          getEl('ninjaibot-quick-questions-bar').show().attr('aria-expanded', 'true');
          getEl('ninjaibot-quick-questions-list').show();
          return;
        }
        getEl('ninjaibot-quick-questions-bar').show().attr('aria-expanded', 'false');
        getEl('ninjaibot-quick-questions-list').hide();
      }
    }

    // Quick questions the visitor can use now. In reduced mode (daily AI
    // budget used up) only those answered by a content block remain: the
    // others would be sent to the AI.
    function getAvailableQuickQuestions() {
      var questions = $.isArray(config.quick_questions) ? config.quick_questions : [];
      if (!aiPaused) {
        return questions;
      }
      return $.grep(questions, function (question) {
        return !!(question && typeof question === 'object' && question.block_id);
      });
    }

    function triggerBlockFromQuickQuestion(blockId, questionText) {
      var requestChatbotId = parseInt(config.chatbot_id || 0, 10);
      ensureOpeningMessageInConversation();
      conversation.push({ role: 'user', content: questionText });
      addMessage('user', config.user_name, config.user_avatar, questionText, false);
      getEl('ninjaibot-quick-questions-bar').hide();
      nonceAjax(config, {
        url: config.ajax_url,
        method: 'POST',
        dataType: 'json',
        data: {
          action: 'ninjaibot_get_block_html',
          nonce: config.nonce,
          block_id: blockId,
          chatbot_id: requestChatbotId,
          gdpr_consent: getGdprConsentValue(),
          session_id: sessionId,
          quick_question_text: questionText,
        }
      }).done(function (response) {
        if (parseInt(config.chatbot_id || 0, 10) !== requestChatbotId) {
          return;
        }
        if (response && response.success && response.data && response.data.flow_reply) {
          var flowReply = response.data.flow_reply;
          var flowOptions = response.data.flow_step_options || [];
          var flowBlockId = response.data.flow_block_id || blockId;
          conversation.push({ role: 'assistant', content: flowReply });
          addMessage('assistant', config.bot_name, config.bot_avatar, flowReply, false);
          if (flowOptions.length) {
            showFlowButtons(flowOptions);
          }
          if (parseInt(response.data.display_once || 0, 10) && flowBlockId) {
            addTriggeredBlockId(flowBlockId);
          }
          return;
        }
        if (response && response.success && response.data && response.data.html) {
          var delay = parseInt(response.data.display_delay_ms || 0, 10);
          if (delay > 0) {
            var timerId = window.setTimeout(function () {
              if (parseInt(config.chatbot_id || 0, 10) === requestChatbotId) {
                addBlockMessage(response.data.html, response.data.history_text);
              }
            }, delay);
            pendingBlockTimers.push(timerId);
          } else {
            addBlockMessage(response.data.html, response.data.history_text);
          }
        }
      }).always(function () {
        // The bar was hidden while the block/flow loaded: bring it back,
        // as typed messages do, unless the user switched chatbot meanwhile.
        if (parseInt(config.chatbot_id || 0, 10) === requestChatbotId) {
          restoreQuickQuestionsBar();
        }
      });
    }

    function sendMessage() {
      if (requireLogin && !userLoggedIn) {
        return;
      }
      if (gdprEnabled && getSessionValue('gdpr_consent') !== 'true') {
        return;
      }

      var userInput = $.trim(getEl('ninjaibot-user-input').val());
      var maxChars = parseInt(config.max_message_length || 500, 10);
      var requestChatbotId = parseInt(config.chatbot_id || 0, 10);
      var requestToken;
      if (!userInput) {
        return;
      }
      if (userInput.length > maxChars) {
        userInput = userInput.substring(0, maxChars);
      }

      removeFlowButtons();
      getEl('ninjaibot-user-input').prop('disabled', true);
      getEl('ninjaibot-send-button').prop('disabled', true);
      getEl('ninjaibot-quick-questions-bar').hide();

      ensureOpeningMessageInConversation();
      syncConversationTrackingState();
      conversation.push({ role: 'user', content: userInput });
      addMessage('user', config.user_name, config.user_avatar, userInput, false);
      getEl('ninjaibot-user-input').val('');

      // If an operator handoff is active, store the message for the operator
      // and skip the AI entirely.
      if (handoffActive) {
        nonceAjax(config, { data: {
          action:     'ninjaibot_user_handoff_message',
          nonce:      config.nonce,
          session_id: sessionId,
          chatbot_id: config.chatbot_id,
          message:    userInput,
          gdpr_consent: getGdprConsentValue()
        } });
        getEl('ninjaibot-user-input').prop('disabled', false);
        getEl('ninjaibot-send-button').prop('disabled', false);
        getEl('ninjaibot-user-input').trigger('focus');
        saveChatHistory();
        return;
      }

      if (!firstUserMessageTracked) {
        firstUserMessageTracked = true;
        trackEvent('first_user_message');
      }

      if (typingIndicatorEnabled === 1) {
        getEl('ninjaibot-typing-indicator').show();
        scrollChatToBottom();
      }

      dispatchChatRequest(false);

      // isRetry: second attempt after the server refused the session (403).
      function dispatchChatRequest(isRetry) {
      var requestToken;
      pendingChatRequestId += 1;
      requestToken = pendingChatRequestId;

      nonceAjax(config, {
        url: config.ajax_url,
        method: 'POST',
        dataType: 'json',
        // Allow the 120-second server HTTP budget plus processing overhead.
        timeout: 150000,
        data: {
          action: 'ninjaibot_get_response',
          nonce: config.nonce,
          session_id: sessionId,
          conversation: conversation,
          chatbot_id: requestChatbotId,
          gdpr_consent: getGdprConsentValue(),
          triggered_block_ids: getTriggeredBlockIds(),
        }
      }).done(function (response) {
        if (requestToken !== pendingChatRequestId || requestChatbotId !== parseInt(config.chatbot_id || 0, 10)) {
          return;
        }

        getEl('ninjaibot-typing-indicator').hide();
        if (!response || !response.success || !response.data) {
          addMessage('assistant', config.bot_name, config.bot_avatar, strings.error_occurred, false);
        } else if (response.data.handoff_active) {
          // The server routed the message to the operator: a handoff is open
          // but this tab lost its local state (e.g. after a page navigation).
          // Resync so the next messages skip the AI and polling resumes.
          handoffActive = true;
          if (!handoffStartedAt) { handoffStartedAt = Date.now(); }
          saveHandoffState();
          rebuildQuickQuestions();
          startHandoffPolling();
        } else {
          var reply = response.data.reply || '';
          var blockId = response.data.block_id || '';
          var flowBlockId = response.data.flow_block_id || '';
          var displayOnce = parseInt(response.data.display_once || 0, 10);
          var displayDelayMs = parseInt(response.data.display_delay_ms || 0, 10);
          var flowStepOptions = response.data.flow_step_options || [];
          conversation.push({ role: 'assistant', content: reply });
          syncConversationTrackingState();
          addMessage('assistant', config.bot_name, config.bot_avatar, reply, false);
          if (flowStepOptions && flowStepOptions.length > 0) {
            showFlowButtons(flowStepOptions);
          }
          if (blockId) {
            if (displayOnce) { addTriggeredBlockId(blockId); }
            fetchBlockHtml(blockId, displayDelayMs);
          }
          // Flow blocks render as chat messages (no HTML fetch), but still need
          // display_once tracking so a completed flow does not restart.
          if (flowBlockId && displayOnce) {
            addTriggeredBlockId(flowBlockId);
          }
          // A completed flow that collected an email counts as a lead.
          if (parseInt(response.data.lead_captured || 0, 10)) {
            trackEvent('lead_submit');
          }
        }
      }).fail(function (xhr, textStatus) {
        if (requestToken !== pendingChatRequestId || requestChatbotId !== parseInt(config.chatbot_id || 0, 10)) {
          return;
        }

        // 403 = the server no longer recognises this browser as the owner of
        // the session (cookies blocked or cleared, cookie not delivered).
        // Instead of leaving the visitor stuck, continue in a fresh session:
        // the visible chat stays, the message is sent again once. The old
        // conversation is not exposed; the assistant just loses its context.
        if (!isRetry && xhr && xhr.status === 403) {
          startFreshSessionKeepingChat();
          dispatchChatRequest(true);
          return;
        }

        getEl('ninjaibot-typing-indicator').hide();

        // The backend sends specific, localized error messages (429 rate
        // limit, 503 provider down): surface them instead of the generic
        // fallback. wp_send_json_error() puts either a plain string or a
        // {message: ...} object in responseJSON.data depending on call site.
        var data = xhr && xhr.responseJSON ? xhr.responseJSON.data : null;
        var message = typeof data === 'string' && data
          ? data
          : (data && data.message ? data.message : strings.error_occurred);
        if (textStatus === 'timeout') {
          message = strings.request_timeout || strings.error_occurred;
        }
        // Daily AI budget used up: switch to reduced mode (block-backed quick
        // questions and contacts only) until the page is reloaded.
        if (data && data.budget_exhausted) {
          aiPaused = true;
          rebuildQuickQuestions();
        }
        addMessage('assistant', config.bot_name, config.bot_avatar, message, false);
      }).always(function () {
        if (requestToken !== pendingChatRequestId || requestChatbotId !== parseInt(config.chatbot_id || 0, 10)) {
          return;
        }

        getEl('ninjaibot-user-input').prop('disabled', false);
        getEl('ninjaibot-send-button').prop('disabled', false);
        restoreQuickQuestionsBar();
        getEl('ninjaibot-user-input').trigger('focus');
        saveChatHistory();
      });
      }
    }

    // New session ID for this tab without clearing the chat on screen.
    function startFreshSessionKeepingChat() {
      removeSessionValue('session_id');
      sessionId = getOrCreateSessionId();
      injectSessionIdIntoLeadForms(getEl('ninjaibot-chat-window'));
    }
    function submitLeadForm($form) {
      var payload = $form.serializeArray();
      var $submitButton = $form.find('button[type="submit"], input[type="submit"]').first();
      payload.push({ name: 'action', value: 'ninjaibot_lead_collector_submit_ajax' });
      payload.push({ name: 'nonce', value: config.nonce });
      payload.push({ name: 'opening_variant', value: getSessionValue('opening_variant') || '' });
      payload.push({ name: 'chatbot_id', value: config.chatbot_id || 0 });
      payload.push({ name: 'gdpr_consent', value: getGdprConsentValue() });

      $form.find('.ninjaibot-lead-feedback').remove();
      $submitButton.prop('disabled', true);

      nonceAjax(config, {
        url: config.ajax_url,
        method: 'POST',
        dataType: 'json',
        data: payload
      }).done(function (response) {
        if (response && response.success) {
          trackEvent('lead_submit');
          renderLeadFormFeedback($form, response.data && response.data.message ? response.data.message : '', 'success');
        } else {
          renderLeadFormFeedback($form, response && response.data && response.data.message ? response.data.message : strings.error_occurred, 'error');
        }
      }).fail(function (xhr) {
        var message = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message
          ? xhr.responseJSON.data.message
          : strings.error_occurred;
        renderLeadFormFeedback($form, message, 'error');
      }).always(function () {
        $submitButton.prop('disabled', false);
      });
    }

    function bindEvents() {
      getEl('ninjaibot-fab').on('click', function (e) {
        if ($(e.target).closest('.ninjaibot-fab-switch, .ninjaibot-fab-bubble-prev, .ninjaibot-fab-bubble-next').length) {
          return;
        }

        if (!isChatbotOpen && teaserVisible) {
          trackEvent('teaser_click');
        }
        isChatbotOpen ? closeChatbot() : openChatbot();
      });

      // The FAB and the teaser are divs with role="button": Enter/Space do
      // not produce a native click, so keyboard users need this bridge.
      getEl('ninjaibot-fab').on('keydown', function (e) {
        if (e.which === 13 || e.which === 32) {
          e.preventDefault();
          $(this).trigger('click');
        }
      });

      $root.on('keydown', '.ninjaibot-teaser', function (e) {
        if (e.which === 13 || e.which === 32) {
          e.preventDefault();
          $(this).trigger('click');
        }
      });

      $root.on('keydown', function (e) {
        if (e.which === 27 && isChatbotOpen && getEl('ninjaibot-dialog-backdrop').prop('hidden')) {
          closeChatbot();
        }
      });

      $root.on('click', '.ninjaibot-fab-switch-prev', function (e) {
        e.preventDefault();
        e.stopPropagation();
        cycleChatbot('prev');
      });

      $root.on('click', '.ninjaibot-fab-switch-next', function (e) {
        e.preventDefault();
        e.stopPropagation();
        cycleChatbot('next');
      });

      $root.on('click', '.ninjaibot-fab-bubble-prev, .ninjaibot-fab-bubble-next', function (e) {
        var targetId  = $(this).data('chatbot-id');
        var direction = $(this).hasClass('ninjaibot-fab-bubble-prev') ? 'prev' : 'next';
        if (targetId) {
          e.preventDefault();
          e.stopPropagation();
          switchChatbot(targetId, direction);
        }
      });

      $root.on('click', '[data-ninjaibot-switch-to]', function (e) {
        e.preventDefault();
        var targetId = parseInt($(this).data('ninjaibot-switch-to') || 0, 10);
        e.stopPropagation();
        var current = targetId === parseInt(config.chatbot_id || 0, 10);
        if (targetId > 0 && getSwitcherItem(targetId) && !current) {
          switchChatbot(targetId);
          getEl('ninjaibot-user-input').trigger('focus');
        } else {
          var label = current ? strings.switch_current : strings.switch_unavailable;
          var $notice = $(this).siblings('.ninjaibot-switch-feedback');
          if (!$notice.length) { $notice = $('<p class="ninjaibot-switch-feedback" role="status"></p>').insertAfter(this); }
          $notice.text(label || (current ? 'You are already chatting with this assistant.' : 'This chatbot is currently unavailable.'));
        }
      });

      $root.on('click', '.ninjaibot-teaser', function (e) {
        if ($(e.target).hasClass('ninjaibot-teaser-close')) {
          dismissTeaserBubble();
          return;
        }
        trackEvent('teaser_click');
        openChatbot();
      });

      $root.on('click', '.ninjaibot-teaser-close', function (e) {
        e.preventDefault();
        e.stopPropagation();
        dismissTeaserBubble();
      });

      getEl('ninjaibot-close').on('click', closeChatbot);
      getEl('ninjaibot-disclaimer-link').on('click', function (e) {
        e.preventDefault();
        openDisclaimerDialog();
      });
      getEl('ninjaibot-reset').on('click', function () {
        openConfirmDialog(strings.reset_confirm).then(function (confirmed) {
          if (confirmed) {
            resetConversation();
          }
        });
      });

      $root.on('click', '#ninjaibot-gdpr-consent-button', function () {
        var hadConsent = getSessionValue('gdpr_consent') === 'true';
        setSessionValue('gdpr_consent', 'true');
        // Recover funnel events that were intentionally not sent before
        // consent. The tracked flag prevents duplicate impressions.
        if (!hadConsent && getSessionValue('teaser_shown') === 'true' && getSessionValue('teaser_impression_tracked') !== 'true' && trackEvent('teaser_impression')) {
          setSessionValue('teaser_impression_tracked', 'true');
        }
        if (!hadConsent && isChatbotOpen) {
          trackEvent('chat_open');
        }
        // Unlock the input now: browsers can pause animations, and waiting for
        // the fade would leave the field disabled and lose what is typed.
        enableChatbot();
        getEl('ninjaibot-gdpr-notice').fadeOut(300, function () {
          $(this).remove();
        });
      });

      $root.on('click', '#ninjaibot-gdpr-decline-button', function () {
        closeChatbot();
      });

      getEl('ninjaibot-send-button').on('click', sendMessage);
      getEl('ninjaibot-user-input').on('keypress', function (e) {
        if (e.which === 13) {
          e.preventDefault();
          sendMessage();
        }
      });

      getEl('ninjaibot-quick-questions-bar').on('click keypress', function (e) {
        if (e.type === 'click' || e.which === 13 || e.which === 32) {
          e.preventDefault();
          var expanded = getEl('ninjaibot-quick-questions-bar').attr('aria-expanded') === 'true';
          getEl('ninjaibot-quick-questions-bar').attr('aria-expanded', expanded ? 'false' : 'true');
          getEl('ninjaibot-quick-questions-list').slideToggle();
        }
      });

      $root.on('click keydown', '.ninjaibot-quick-question:not(.ninjaibot-quick-question-handoff)', function (e) {
        if (e.type === 'keydown' && e.which !== 13 && e.which !== 32) {
          return;
        }
        if (e.type === 'keydown') {
          e.preventDefault();
        }
        var blockId = $(this).data('blockId') || '';
        var questionText = $(this).text();
        getEl('ninjaibot-quick-questions-bar').attr('aria-expanded', 'false');
        getEl('ninjaibot-quick-questions-list').slideUp();
        if (blockId) {
          triggerBlockFromQuickQuestion(blockId, questionText);
        } else {
          getEl('ninjaibot-user-input').val(questionText);
          sendMessage();
        }
      });

      $root.on('submit', '.ninjaibot-content-block form, .ninjaibot-lead-collector form, #ninjaibot-lead-collector-form', function (e) {
        e.preventDefault();
        submitLeadForm($(this));
      });
    }

    function initFabAnimation() {
      if (parseInt(config.fab_animation_enabled || 0, 10) !== 1) {
        return;
      }
      getEl('ninjaibot-fab').addClass('fab-animated');
      if (config.fab_animation_type === 'continuous') {
        getEl('ninjaibot-fab').addClass('fab-animation-continuous');
      } else if (config.fab_animation_type === 'intermittent') {
        getEl('ninjaibot-fab').addClass('fab-animation-intermittent');
      } else if (config.fab_animation_type === 'move') {
        getEl('ninjaibot-fab').addClass('fab-animation-move');
      }
    }

    /* ================================================================
     * HUMAN HANDOFF
     * ============================================================== */

    var handoffActive            = false; // True after user has clicked the button.
    var aiPaused                 = false; // True once the server reports the daily AI budget is used up.
    var handoffOpCount           = 0;     // Number of operator messages already shown.
    var handoffPollTimer         = null;
    var handoffStartedAt         = 0;     // Timestamp (ms) when handoff was activated.
    var handoffTimeoutBlockShown = false; // True once the timeout block has been injected.

    function getHandoffConfig() {
      return (config.handoff && config.handoff.enabled) ? config.handoff : null;
    }

    /* The handoff state must survive page navigations: the chat history is
     * restored from sessionStorage, so the handoff routing state is persisted
     * alongside it (same lifetime, same per-chatbot key namespace). */
    function saveHandoffState() {
      if (!handoffActive) {
        removeSessionValue('handoff_state');
        return;
      }
      setSessionValue('handoff_state', JSON.stringify({
        active: 1,
        opCount: handoffOpCount,
        startedAt: handoffStartedAt,
        timeoutShown: handoffTimeoutBlockShown ? 1 : 0
      }));
    }

    function clearHandoffState() {
      handoffActive            = false;
      handoffOpCount           = 0;
      handoffStartedAt         = 0;
      handoffTimeoutBlockShown = false;
      removeSessionValue('handoff_state');
      stopHandoffPolling();
    }

    function restoreHandoffState() {
      var raw = getSessionValue('handoff_state');
      var state = null;
      if (raw) {
        try { state = JSON.parse(raw); } catch (e) { state = null; }
      }
      if (state && state.active && getHandoffConfig()) {
        handoffActive            = true;
        handoffOpCount           = parseInt(state.opCount || 0, 10) || 0;
        handoffStartedAt         = parseInt(state.startedAt || 0, 10) || Date.now();
        handoffTimeoutBlockShown = !!state.timeoutShown;
        startHandoffPolling();
        // Verify with the server right away: if the handoff was resolved (or
        // this state is stale) the poll clears it and restores the button.
        window.setTimeout(pollHandoffReplies, 0);
      } else {
        handoffActive            = false;
        handoffOpCount           = 0;
        handoffStartedAt         = 0;
        handoffTimeoutBlockShown = false;
        stopHandoffPolling();
      }
    }

    function initHandoff() {
      var hcfg = getHandoffConfig();
      if (!hcfg) { return; }

      // Delegate click on the handoff button inside the ninjaibot-quick-questions-list.
      $root.on('click', '#ninjaibot-handoff-btn', function (e) {
        e.stopPropagation();
        if (handoffActive) { return; }
        requestHandoff();
      });
    }

    function requestHandoff() {
      var hcfg = getHandoffConfig();
      if (!hcfg) { return; }

      // Close the ninjaibot-quick-questions dropdown.
      getEl('ninjaibot-quick-questions-bar').attr('aria-expanded', 'false');
      getEl('ninjaibot-quick-questions-list').slideUp();

      // Disable the handoff button to prevent double-clicks.
      var $btn = $root.find('#ninjaibot-handoff-btn');
      $btn.addClass('is-requested');

      // Show a configurable connecting message in the chat window.
      var connectingMsg = (hcfg.connecting_message && hcfg.connecting_message.trim())
        ? hcfg.connecting_message
        : (strings.handoff_connecting || "One moment, I'm checking whether an operator is available…");
      addMessage('assistant', config.bot_name, config.bot_avatar, connectingMsg, false);
      scrollToBottom();
      saveChatHistory();

      nonceAjax(config, { data: {
        action:     'ninjaibot_request_handoff',
        nonce:      config.nonce,
        session_id: sessionId,
        chatbot_id: config.chatbot_id,
        gdpr_consent: getGdprConsentValue()
      } }).done(function (resp) {
        if (!resp || !resp.success) {
          // Re-enable button on error.
          $btn.removeClass('is-requested');
          var errMsg = (resp && resp.data) ? (typeof resp.data === 'string' ? resp.data : (resp.data.message || '')) : '';
          addMessage('assistant', config.bot_name, config.bot_avatar, errMsg || 'Error. Please try again.', false);
          scrollToBottom();
          saveChatHistory();
          return;
        }
        handoffActive            = true;
        handoffStartedAt         = Date.now();
        handoffOpCount           = 0;
        handoffTimeoutBlockShown = false;
        // Hide the handoff button from the dropdown permanently.
        $btn.hide();
        saveHandoffState();
        if (resp.data && resp.data.message) {
          addMessage('assistant', config.bot_name, config.bot_avatar, resp.data.message, false);
          scrollToBottom();
        }
        saveChatHistory();
        // Always poll: the operator can reply from the admin (and the
        // no-response timeout block must fire) even when the schedule says
        // "unavailable" at request time.
        startHandoffPolling();
      }).fail(function () {
        $btn.removeClass('is-requested');
        addMessage('assistant', config.bot_name, config.bot_avatar, 'Error. Please try again.', false);
        scrollToBottom();
        saveChatHistory();
      });
    }

    function startHandoffPolling() {
      if (handoffPollTimer) { return; }
      handoffPollTimer = window.setInterval(pollHandoffReplies, 15000);
    }

    function stopHandoffPolling() {
      if (handoffPollTimer) {
        window.clearInterval(handoffPollTimer);
        handoffPollTimer = null;
      }
    }

    function pollHandoffReplies() {
      if (!handoffActive) { stopHandoffPolling(); return; }
      nonceAjax(config, { data: {
        action:      'ninjaibot_check_human_reply',
        nonce:       config.nonce,
        session_id:  sessionId,
        chatbot_id:  config.chatbot_id,
        known_count: handoffOpCount,
        gdpr_consent: getGdprConsentValue()
      } }).done(function (resp) {
        if (!resp || !resp.success) { return; }
        var data = resp.data;

        // Append new operator messages to the chat window.
        if (data.new_messages && data.new_messages.length) {
          $.each(data.new_messages, function (i, msg) {
            addOperatorMessage(msg.content, msg.operator || 'Operator');
          });
          handoffOpCount = parseInt(data.total_op_count || 0, 10);
          scrollToBottom();
          saveHandoffState();
          saveChatHistory();
        }

        // Show timeout content block if operator hasn't replied within the configured time.
        if (!handoffTimeoutBlockShown && handoffOpCount === 0 && data.handoff_status === 'pending') {
          var hcfg = getHandoffConfig();
          var timeoutMs = hcfg && parseInt(hcfg.timeout_ms || 0, 10);
          var timeoutBlockId = hcfg && (hcfg.timeout_block_id || '');
          if (timeoutMs > 0 && timeoutBlockId && (Date.now() - handoffStartedAt) >= timeoutMs) {
            handoffTimeoutBlockShown = true;
            saveHandoffState();
            fetchBlockHtml(timeoutBlockId, 0);
          }
        }

        // Stop polling and re-enable AI when conversation is resolved.
        if (data.handoff_status === 'resolved' || data.handoff_status === null || data.handoff_status === '') {
          clearHandoffState();

          if (data.handoff_status === 'resolved') {
            var resolvedMsg = strings.handoff_resolved
              || 'The operator has closed the session. You can continue chatting with the assistant.';
            addMessage('assistant', config.bot_name, config.bot_avatar, resolvedMsg, false);
            scrollToBottom();
          }
          saveChatHistory();

          // Restore the handoff button in the dropdown.
          rebuildQuickQuestions();
        }
      }).fail(function (xhr) {
        // 403 = this browser does not own the session (stale persisted state,
        // e.g. cookies were cleared): drop the state and restore the button.
        if (xhr && xhr.status === 403) {
          clearHandoffState();
          rebuildQuickQuestions();
        }
      });
    }

    function addOperatorMessage(content, operatorName) {
      var hcfg = getHandoffConfig();
      var displayName = operatorName
        || (hcfg && hcfg.operator_name ? hcfg.operator_name : '')
        || 'Operator';
      var avatar = (hcfg && hcfg.operator_avatar) ? hcfg.operator_avatar : (config.bot_avatar || '');
      var safeContent = escapeHtml(content).replace(/\n/g, '<br>');
      var html = '<div class="ninjaibot-chat-message ninjaibot-operator-message">' +
        '<div class="ninjaibot-message-header">' +
        (avatar ? '<img src="' + escapeHtml(avatar) + '" class="ninjaibot-avatar">' : '') +
        '<strong class="ninjaibot-message-name">' + escapeHtml(displayName) + '</strong>' +
        '</div>' +
        '<div class="ninjaibot-message-content">' + safeContent + '</div>' +
        '</div>';
      $root.find('#ninjaibot-chat-window').append(html);
    }

    function escapeHtml(str) {
      return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    function scrollToBottom() {
      var $win = $root.find('#ninjaibot-chat-window');
      $win.scrollTop($win[0].scrollHeight);
    }

    /* Stop polling when chat is closed; resume when reopened */
    $root.on('ninjaibot:closed', function () { stopHandoffPolling(); });
    $root.on('ninjaibot:opened', function () {
      if (handoffActive) {
        // Fetch replies that arrived while the chat was closed, then resume.
        pollHandoffReplies();
        startHandoffPolling();
      }
    });

    function init() {
      applyActiveChatbot(getSwitcherItem(config.chatbot_id) || config);
      loadChatHistory();
      injectSessionIdIntoLeadForms($root);
      bindEvents();
      renderSwitcher();
      initFabAnimation();
      initHandoff();
      if (autoOpenEnabled) {
        window.setTimeout(showTeaserBubble, autoOpenDelay * 1000);
      }
    }

    init();

    return function () {
      if (!isChatbotOpen) {
        openChatbot();
      }
    };
  }

  $(function () {
    var openCurrentChatbot = null;
    $('.ninjaibot-instance').each(function (index) {
      var $root = $(this);
      var instanceId = $root.data('instance-id');
      var config = runtime[instanceId] || (index === 0 ? fallbackConfig : null);
      if (!config) {
        return;
      }
      var openInstance = createInstance($root, config);
      if (!openCurrentChatbot) {
        openCurrentChatbot = openInstance;
      }
    });

    // Delegation also supports links added later by page builders.
    $(document).on('click.ninjaibotOpen', 'a[href="#ninjaibot-open"]', function (event) {
      if (!openCurrentChatbot) {
        return;
      }
      event.preventDefault();
      openCurrentChatbot();
    });
  });
}(jQuery));
