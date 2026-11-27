/* global jQuery, wpfhAitData */
(function ($) {
	'use strict';

	if (typeof wpfhAitData === 'undefined') {
		return;
	}

	var bulkRunning = false;
	var bulkQueue = [];
	var bulkIndex = 0;

	// Update model dropdown and custom endpoint visibility when provider changes.
	$('#wpfh-ait-provider').on('change', function () {
		var provider = $(this).val();
		var info = wpfhAitData.providers && wpfhAitData.providers[provider] ? wpfhAitData.providers[provider] : null;
		var $model = $('#wpfh-ait-model');

		if (info && Array.isArray(info.models)) {
			$model.empty();
			info.models.forEach(function (m) {
				$model.append($('<option>', { value: m, text: m }));
			});
		}

		if (provider === 'custom') {
			$('.wpfh-ait-custom-ep-row').show();
		} else {
			$('.wpfh-ait-custom-ep-row').hide();
		}
	});

	// Test API connection button.
	$('#wpfh-ait-test-btn').on('click', function () {
		var $btn = $(this);
		var $status = $('#wpfh-ait-test-status');
		$btn.prop('disabled', true);
		$status.removeClass('is-ok is-err').text(wpfhAitData.i18n.testing);

		$.post(wpfhAitData.ajaxUrl, {
			action: 'wpfh_ait_test_connection',
			nonce: wpfhAitData.nonce,
			provider: $('#wpfh-ait-provider').val(),
			api_key: $('#wpfh-ait-api-key').val(),
			model: $('#wpfh-ait-model').val(),
			custom_model: $('#wpfh-ait-custom-model').val(),
			custom_endpoint: $('#wpfh-ait-custom-endpoint').val()
		})
			.done(function (res) {
				if (res && res.success) {
					$status.addClass('is-ok').text(res.data.message);
				} else {
					$status.addClass('is-err').text(res && res.data && res.data.message ? res.data.message : wpfhAitData.i18n.errorGeneric);
				}
			})
			.fail(function () {
				$status.addClass('is-err').text(wpfhAitData.i18n.errorGeneric);
			})
			.always(function () {
				$btn.prop('disabled', false);
			});
	});

	// Editor metabox single post translation.
	$('#wpfh-ait-translate-btn').on('click', function () {
		var $btn = $(this);
		var postId = $btn.data('post-id');
		var customLang = $.trim($('#wpfh-ait-custom-lang').val());
		var targetLang = customLang || $('#wpfh-ait-target-lang').val();
		var $res = $('#wpfh-ait-metabox-result');

		$btn.prop('disabled', true);
		$res.removeClass('is-ok is-err').text(wpfhAitData.i18n.translating);

		$.post(wpfhAitData.ajaxUrl, {
			action: 'wpfh_ait_translate_single',
			nonce: wpfhAitData.nonce,
			post_id: postId,
			target_lang: targetLang
		})
			.done(function (res) {
				if (res && res.success) {
					var link = $('<a>', {
						href: res.data.edit_url,
						text: wpfhAitData.i18n.editDraft + ' (#' + res.data.draft_id + ')',
						target: '_blank',
						rel: 'noopener noreferrer'
					});
					$res.addClass('is-ok').empty().append(document.createTextNode(res.data.draft_title + ' — ')).append(link);
				} else {
					$res.addClass('is-err').text(res && res.data && res.data.message ? res.data.message : wpfhAitData.i18n.errorGeneric);
				}
			})
			.fail(function () {
				$res.addClass('is-err').text(wpfhAitData.i18n.errorGeneric);
			})
			.always(function () {
				$btn.prop('disabled', false);
			});
	});

	// Pro Bulk Translation AJAX Queue.
	function processNextBulkItem(lang) {
		if (!bulkRunning) {
			$('#wpfh-ait-bulk-status').text(wpfhAitData.i18n.bulkStopped);
			$('#wpfh-ait-bulk-start').prop('disabled', false);
			$('#wpfh-ait-bulk-stop').prop('disabled', true);
			return;
		}
		if (bulkIndex >= bulkQueue.length) {
			bulkRunning = false;
			$('#wpfh-ait-bulk-progress-fill').css('width', '100%');
			$('#wpfh-ait-bulk-status').text(wpfhAitData.i18n.bulkDone);
			$('#wpfh-ait-bulk-start').prop('disabled', false);
			$('#wpfh-ait-bulk-stop').prop('disabled', true);
			return;
		}

		var item = bulkQueue[bulkIndex];
		var pct = Math.round((bulkIndex / bulkQueue.length) * 100);
		$('#wpfh-ait-bulk-progress-fill').css('width', pct + '%');
		$('#wpfh-ait-bulk-status').text('(' + (bulkIndex + 1) + '/' + bulkQueue.length + ') ' + item.title);

		$.post(wpfhAitData.ajaxUrl, {
			action: 'wpfh_ait_pro_process_item',
			nonce: wpfhAitData.nonce,
			post_id: item.id,
			target_lang: lang
		})
			.done(function (res) {
				var $li = $('<li>');
				if (res && res.success) {
					$li.text('OK: #' + item.id + ' -> Draft #' + res.data.draft_id + ' (' + res.data.draft_title + ')');
				} else {
					$li.text('ERR: #' + item.id + ' — ' + (res && res.data && res.data.message ? res.data.message : wpfhAitData.i18n.errorGeneric));
				}
				$('#wpfh-ait-bulk-log').prepend($li);
			})
			.fail(function () {
				$('#wpfh-ait-bulk-log').prepend($('<li>').text('ERR: #' + item.id + ' — ' + wpfhAitData.i18n.errorGeneric));
			})
			.always(function () {
				bulkIndex += 1;
				processNextBulkItem(lang);
			});
	}

	$('#wpfh-ait-bulk-start').on('click', function () {
		var postType = $('#wpfh-ait-bulk-post-type').val();
		var lang = $('#wpfh-ait-bulk-lang').val();
		var skip = $('#wpfh-ait-bulk-skip').is(':checked') ? 1 : 0;

		$('#wpfh-ait-bulk-progress-wrap').show();
		$('#wpfh-ait-bulk-log').empty();
		$('#wpfh-ait-bulk-progress-fill').css('width', '0%');
		$('#wpfh-ait-bulk-status').text(wpfhAitData.i18n.bulkStarting);
		$('#wpfh-ait-bulk-start').prop('disabled', true);
		$('#wpfh-ait-bulk-stop').prop('disabled', false);

		$.post(wpfhAitData.ajaxUrl, {
			action: 'wpfh_ait_pro_get_queue',
			nonce: wpfhAitData.nonce,
			post_type: postType,
			target_lang: lang,
			skip_existing: skip
		})
			.done(function (res) {
				if (res && res.success && res.data.items && res.data.items.length > 0) {
					bulkQueue = res.data.items;
					bulkIndex = 0;
					bulkRunning = true;
					processNextBulkItem(lang);
				} else {
					$('#wpfh-ait-bulk-status').text('0 items eligible for translation.');
					$('#wpfh-ait-bulk-start').prop('disabled', false);
					$('#wpfh-ait-bulk-stop').prop('disabled', true);
				}
			})
			.fail(function () {
				$('#wpfh-ait-bulk-status').text(wpfhAitData.i18n.errorGeneric);
				$('#wpfh-ait-bulk-start').prop('disabled', false);
				$('#wpfh-ait-bulk-stop').prop('disabled', true);
			});
	});

	$('#wpfh-ait-bulk-stop').on('click', function () {
		bulkRunning = false;
	});

	// Pro Brand Glossary CRUD.
	function renderGlossaryRows(list) {
		var $tbody = $('#wpfh-ait-glossary-table tbody');
		$tbody.empty();
		if (!list || !list.length) {
			$tbody.append('<tr class="wpfh-ait-empty-row"><td colspan="4">No Brand Glossary rules defined yet.</td></tr>');
			return;
		}
		list.forEach(function (rule, idx) {
			var $tr = $('<tr>').attr('data-index', idx);
			$tr.append($('<td>').append($('<strong>').text(rule.source)));
			$tr.append($('<td>').text(rule.mode === 'replace' ? 'Fixed Translation' : 'Do Not Translate'));
			$tr.append($('<td>').text(rule.mode === 'replace' ? rule.target : '—'));
			var $btn = $('<button>', {
				type: 'button',
				class: 'button button-small wpfh-ait-gloss-del',
				'data-index': idx,
				text: 'Remove'
			});
			$tr.append($('<td>').append($btn));
			$tbody.append($tr);
		});
	}

	$('#wpfh-ait-gloss-add').on('click', function () {
		var source = $.trim($('#wpfh-ait-gloss-source').val());
		var mode = $('#wpfh-ait-gloss-mode').val();
		var target = $.trim($('#wpfh-ait-gloss-target').val());
		if (!source) {
			return;
		}

		$.post(wpfhAitData.ajaxUrl, {
			action: 'wpfh_ait_pro_save_glossary',
			nonce: wpfhAitData.nonce,
			source: source,
			mode: mode,
			target: target
		}).done(function (res) {
			if (res && res.success) {
				$('#wpfh-ait-gloss-source').val('');
				$('#wpfh-ait-gloss-target').val('');
				renderGlossaryRows(res.data.glossary);
			}
		});
	});

	$(document).on('click', '.wpfh-ait-gloss-del', function () {
		var idx = $(this).data('index');
		$.post(wpfhAitData.ajaxUrl, {
			action: 'wpfh_ait_pro_delete_glossary',
			nonce: wpfhAitData.nonce,
			index: idx
		}).done(function (res) {
			if (res && res.success) {
				renderGlossaryRows(res.data.glossary);
			}
		});
	});
})(jQuery);
