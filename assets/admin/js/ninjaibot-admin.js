(function ($) {
	'use strict';

	$(document).ready(function () {
		var i18nGlobal = (typeof ninjaibotAdmin !== 'undefined') ? ninjaibotAdmin.i18n : {};

		// Keep translated confirmation text in HTML data, never in executable attributes.
		$(document).on('click', '[data-botshido-confirm]', function (event) {
			if (!window.confirm($(this).attr('data-botshido-confirm'))) {
				event.preventDefault();
				event.stopImmediatePropagation();
			}
		});

		// Chatbots list: show/hide a chatbot on the site without opening its settings.
		$(document).on('change', '.ninjaibot-enable-toggle', function () {
			var $input = $(this), $label = $input.closest('.ninjaibot-enable-switch'), wanted = $input.prop('checked');
			$input.prop('disabled', true);
			$label.addClass('is-busy');
			$.post(ninjaibotAdmin.ajaxurl, {
				action: 'ninjaibot_toggle_chatbot_enabled',
				nonce: ninjaibotAdmin.toggleNonce,
				chatbot_id: $input.data('chatbot-id'),
				enabled: wanted ? '1' : '0'
			}).done(function (res) {
				if (res && res.success) {
					$input.prop('checked', !!res.data.enabled);
					$label.find('.ninjaibot-enable-switch-label').text(res.data.label);
				} else {
					$input.prop('checked', !wanted);
					window.alert((res && res.data && res.data.message) || i18nGlobal.toggle_failed);
				}
			}).fail(function (xhr) {
				$input.prop('checked', !wanted);
				var msg = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
				window.alert(msg || i18nGlobal.toggle_failed);
			}).always(function () {
				$input.prop('disabled', false);
				$label.removeClass('is-busy');
			});
		});

		// Track unsaved changes on any settings form so the header selectors
		// can warn before navigating away (the selectors navigate immediately,
		// which would silently discard edits).
		var formDirty = false;
		$(document).on('input change', 'form :input', function () {
			if ($(this).closest('.ninjaibot-header-right').length) {
				return; // the header selectors themselves are not form edits
			}
			formDirty = true;
		});
		$(document).on('submit', 'form', function () {
			formDirty = false;
		});

		// Header chatbot selector: navigate on change.
		$('#ninjaibot-chatbot-selector').each(function () {
			$(this).data('ninjaibot-prev', $(this).val());
		}).on('change', function () {
			var $select = $(this);
			var url     = $select.val();
			if (!url) {
				return;
			}
			if (formDirty && !window.confirm(i18nGlobal.unsaved_changes || 'You have unsaved changes. Leave this page and discard them?')) {
				$select.val($select.data('ninjaibot-prev'));
				return;
			}
			window.location.href = url;
		});

		// Section nav links: same unsaved-changes guard.
		$(document).on('click', '.ninjaibot-admin-nav a', function (e) {
			if (formDirty && !window.confirm(i18nGlobal.unsaved_changes || 'You have unsaved changes. Leave this page and discard them?')) {
				e.preventDefault();
			}
		});

		// API key connection test.
		$('.ninjaibot-test-key').on('click', function () {
			var $btn      = $(this);
			var $status   = $btn.siblings('.ninjaibot-test-key-status').first();
			var $keyField = $('#' + $btn.data('key-field'));
			var chatbotId = $btn.closest('form').find('input[name="chatbot_id"]').val() || 0;

			$btn.prop('disabled', true);
			$status.text(i18nGlobal.testing_key || 'Testing…').css('color', '');

			$.ajax({
				url: ninjaibotAdmin.ajaxurl, method: 'POST', dataType: 'json', timeout: 150000,
				data: {
				action:     'ninjaibot_test_api_key',
				nonce:      ninjaibotAdmin.testKeyNonce,
				provider:   $btn.data('provider'),
				api_key:    $keyField.length ? $keyField.val() : '',
				test_mode:  $btn.data('test-mode') || 'key',
				model:      $btn.closest('form').find('select[name="custom_ai_chatbot_model_' + $btn.data('provider') + '"]').val(),
				chatbot_id: chatbotId
				}
			}).done(function (res) {
				var message = (res.data && res.data.message) ? res.data.message : (i18nGlobal.test_failed || 'Connection test failed.');
				$status.text((res.success ? '✓ ' : '✗ ') + message).css('color', res.success ? '#00a32a' : '#d63638');
			}).fail(function () {
				$status.text('✗ ' + (i18nGlobal.test_failed || 'Connection test failed.')).css('color', '#d63638');
			}).always(function () {
				$btn.prop('disabled', false);
			});
		});

        // One request at a time; all remote labels are inserted as text.
        var $library = $('#ninjaibot-template-library');
        var $templateStatus = $('#ninjaibot-template-status');
        var templateBusy = false;
        function templateRequest(action, data, onSuccess) {
            if (templateBusy) { return; }
            templateBusy = true;
            var $enabled = $library.find('button, input').filter(':enabled');
            $enabled.prop('disabled', true);
            $templateStatus.text(i18nGlobal.template_busy);
            function errorMessage(res) {
                return res && res.data && res.data.message ? res.data.message : i18nGlobal.import_failed;
            }
            var multipart = data instanceof FormData;
            var common = {action:action,nonce:ninjaibotAdmin.templateNonce,chatbot_id:$library.data('chatbot-id')};
            if(multipart){Object.keys(common).forEach(function(k){data.append(k,common[k]);});}
            $.ajax({url:ninjaibotAdmin.ajaxurl,method:'POST',dataType:'json',timeout:120000,
                processData:!multipart,contentType:multipart?false:'application/x-www-form-urlencoded; charset=UTF-8',
                data:multipart?data:$.extend({},data,common)
            }).done(function(res){
                if (!res.success) { $templateStatus.text(errorMessage(res)); return; }
                onSuccess(res.data);
            }).fail(function(xhr){$templateStatus.text(errorMessage(xhr.responseJSON));})
              .always(function(){templateBusy=false;$enabled.prop('disabled',false);});
        }
        // The page reloads after a template change: carry the confirmation across it.
        var templateNoticeKey = 'ninjaibot_template_notice';
        function saved(message) {
            return function () {
                formDirty = false;
                try { window.sessionStorage.setItem(templateNoticeKey, message || ''); } catch (e) {}
                window.location.reload();
            };
        }
        try {
            var templateNotice = window.sessionStorage.getItem(templateNoticeKey);
            if (templateNotice) {
                window.sessionStorage.removeItem(templateNoticeKey);
                $templateStatus.text(templateNotice);
                // After load: the browser's scroll restoration on reload would undo an earlier scroll.
                $(window).on('load', function () {
                    window.setTimeout(function () {
                        if ($templateStatus.length && $templateStatus[0].scrollIntoView) { $templateStatus[0].scrollIntoView({block: 'center'}); }
                    }, 50);
                });
            }
        } catch (e) {}
        $library.on('click','.ninjaibot-apply-preset',function(){
            if(templateBusy || !window.confirm(i18nGlobal.template_confirm)){return;}
            templateRequest('ninjaibot_apply_template',{source:$(this).data('source'),template_id:$(this).data('template-id')},saved(i18nGlobal.template_applied));
        });
        $('#ninjaibot-undo-template').on('click',function(){
            if(templateBusy || !window.confirm(i18nGlobal.template_undo_confirm)){return;}
            templateRequest('ninjaibot_undo_template',{},saved(i18nGlobal.template_restored));
        });
        $('#ninjaibot-export-template').on('click',function(){
            templateRequest('ninjaibot_export_template',{},function(data){
                var raw=atob(data.archive), bytes=new Uint8Array(raw.length);
                for(var i=0;i<raw.length;i++){bytes[i]=raw.charCodeAt(i);}
                var url=URL.createObjectURL(new Blob([bytes],{type:'application/zip'}));
                var a=document.createElement('a');a.href=url;a.download=data.filename;
                document.body.appendChild(a);a.click();a.remove();URL.revokeObjectURL(url);$templateStatus.text('');
            });
        });
        $('#ninjaibot-import-file').on('change',function(){
            var file=this.files[0];this.value='';if(!file || templateBusy){return;}
            if(file.size>20971520){$templateStatus.text(i18nGlobal.invalid_file);return;}
            if(!window.confirm(i18nGlobal.template_confirm)){return;}
            var data=new FormData();data.append('template_file',file);
            templateRequest('ninjaibot_import_template',data,saved(i18nGlobal.template_applied));
        });
        $('#ninjaibot-load-catalog').on('click',function(){
            templateRequest('ninjaibot_load_template_catalog',{refresh:1},function(data){
                var $grid=$('#ninjaibot-remote-presets').empty();
                (data.items||[]).forEach(function(t){
                    var $card=$('<article>').addClass('ninjaibot-preset');
                    $('<h4>').text(t.name).appendTo($card);$('<p>').text(t.description).appendTo($card);
                    $('<button>',{type:'button',class:'button ninjaibot-apply-preset'})
                        .text(t.compatible?i18nGlobal.template_apply:i18nGlobal.template_newer)
                        .prop('disabled',!t.compatible).data('source','remote').data('template-id',t.id).appendTo($card);
                    $grid.append($card);
                });
                $templateStatus.text(data.stale?i18nGlobal.template_stale:((data.items||[]).length?i18nGlobal.template_catalog_loaded:i18nGlobal.template_empty));
            });
        });
    });
}(jQuery));
