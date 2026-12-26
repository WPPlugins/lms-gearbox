/**
 * Activity Log — JS (free Core page).
 *
 * @since 3.0.0
 * @since 1.1.0 In Core; plugins add toolbar buttons and a client note per entry.
 * @package LMSGB
 */

(function($){
	var curPage = 1;
	// rev37 (B9): only the newest request may fill the list; a late answer to an
	// older one (fast filter or page changes) is ignored.
	var logsSeq = 0;
	var i18n = window.lmsgb_activity_log_i18n || {};

	// rev37 (B9): a failed request says so and offers a retry instead of
	// leaving "Loading logs…" on screen.
	function showLoadError(message, page) {
		var $msg = $('<p class="lmsgb-logs-error" role="alert" style="padding:20px 20px 8px;text-align:center;color:#d63638;"></p>')
			.text(message || i18n.failed || 'The activity log could not be loaded.');
		var $retry = $('<p style="padding:0 20px 20px;text-align:center;"></p>').append(
			$('<button type="button" class="button lmsgb-logs-retry"></button>').attr('data-page', page).text(i18n.retry || 'Try again')
		);
		$('#lmsgb-logs-output').empty().append($msg, $retry);
		$('#lmsgb-logs-pagination').hide();
	}

	function loadLogs(page) {
		page = page || 1;
		curPage = page;
		var seq = ++logsSeq;

		$.post(lmsgb_ajax.ajax_url, {
			action: 'lmsgb_activity_log_list',
			nonce:  lmsgb_ajax.nonce,
			filter_type: $('#lmsgb-log-filter').val(),
			filter_user: $('#lmsgb-log-user-filter').val() || '',
			date_from: $('#lmsgb-log-from').val() || '',
			date_to: $('#lmsgb-log-to').val() || '',
			page: page
		}, function(res){
			if (seq !== logsSeq) return; // rev37 (B9): stale answer
			if (!res || !res.success || !res.data || !res.data.logs) {
				showLoadError(res && res.data && res.data.message, page);
				return;
			}
			var d = res.data, $out = $('#lmsgb-logs-output');

			if (!d.logs.length) {
				// rev20: a filtered empty list says so (it is not "no activity").
				var filtered = $('#lmsgb-log-filter').val() || $('#lmsgb-log-user-filter').val() || $('#lmsgb-log-from').val() || $('#lmsgb-log-to').val();
				$out.html(filtered
					? '<div class="lmsgb-no-history"><span class="dashicons dashicons-filter"></span><p>No activity matches these filters.</p><p style="font-size:12px;color:#5b6576;margin-top:4px;">Clear the filters to see all activity.</p></div>'
					: '<div class="lmsgb-no-history"><span class="dashicons dashicons-clipboard"></span><p>No activity recorded yet.</p><p style="font-size:12px;color:#5b6576;margin-top:4px;">Edits, bulk updates, scans, and restores will be logged here automatically.</p></div>');
				$('#lmsgb-logs-pagination').hide();
				return;
			}

			var h = '<table class="lmsgb-history-table" style="margin:0;">';
			h += '<thead><tr><th>Time</th><th>User</th><th>Action</th><th>Object</th><th>Details</th></tr></thead><tbody>';

			d.logs.forEach(function(l){
				h += '<tr>';
				h += '<td style="white-space:nowrap">' + esc(l.created_at) + '</td>';
				h += '<td>' + esc(l.user_name || (parseInt(l.user_id, 10) ? '' : '(no user)')); // rev35g: scheduled tasks and erased users
				// 1.1.0: a short client note when a plugin provides one (Core records none).
				if (l.client) {
					h += '<div class="lmsgb-log-meta"><span>' + esc(l.client) + '</span></div>';
				}
				h += '</td>';
				h += '<td><span class="lmsgb-batch-type lmsgb-batch-type-' + mapBadge(l.action_type, l.object_type) + '">' + esc(l.action_label || l.action_type) + '</span></td>';
				h += '<td>';
				if (parseInt(l.object_id) > 0) h += '<a href="' + lmsgb_ajax.admin_edit_url + l.object_id + '" target="_blank">' + esc(l.object_title || '#' + l.object_id) + '</a>';
				else h += esc(l.object_title);
				h += '</td>';
				h += '<td>' + esc(l.details);
				// Link to History for bulk update/restore actions (#6.4), only where a
				// change history is kept and this user can open it.
				if (lmsgb_ajax.history_url && (l.action_type === 'bulk_update' || l.action_type === 'restore')) {
					h += ' <a href="' + esc(lmsgb_ajax.history_url) + '" style="font-size:11px;font-weight:600;">→ History</a>';
				}
				// Diff toggle.
				if (l.diff && l.diff.length) {
					var diffId = 'diff-' + l.id;
					h += '<br><span class="lmsgb-diff-toggle" data-target="' + esc(diffId) + '">▸ View Changes</span>';
					h += '<div class="lmsgb-diff-panel" id="' + esc(diffId) + '">';
					h += buildDiffHtml(l.diff);
					h += '</div>';
				}
				h += '</td></tr>';
			});

			h += '</tbody></table>';
			$out.html(h);

			$('#lmsgb-logs-pagination').show();
			$('#lmsgb-logs-page-info').text('Page ' + d.page + ' of ' + d.total_pages);
			$('#lmsgb-logs-prev').prop('disabled', d.page <= 1);
			$('#lmsgb-logs-next').prop('disabled', d.page >= d.total_pages);
		}, 'json').fail(function(xhr){
			if (seq !== logsSeq) return; // rev37 (B9): a stale request's failure is ignored
			var r = xhr && xhr.responseJSON;
			showLoadError(r && r.data && r.data.message, page);
		});
	}

	function buildDiffHtml(diff) {
		if (!Array.isArray(diff) || !diff.length) return '<p style="padding:6px;color:#646970;">No field changes recorded.</p>';

		var h = '<div class="lmsgb-diff-row" style="font-weight:700;background:#e5e7eb;">';
		h += '<div class="lmsgb-diff-field">Field</div>';
		h += '<div class="lmsgb-diff-before">Before</div>';
		h += '<div class="lmsgb-diff-after">After</div></div>';

		diff.forEach(function(d) {
			h += '<div class="lmsgb-diff-row">';
			h += '<div class="lmsgb-diff-field">' + esc(d.label) + '</div>';
			h += '<div class="lmsgb-diff-before">' + esc(d.before || '(empty)') + '</div>';
			h += '<div class="lmsgb-diff-after">' + esc(d.after || '(empty)') + '</div>';
			h += '</div>';
		});
		return h;
	}

	function mapBadge(t, o) {
		if (t === 'topic_edit' || (t === 'lesson_edit' && o === 'topic')) return 'topic'; // rev35c
		if (t === 'bulk_update') return 'course';
		if (t === 'course_edit') return 'course';
		if (t === 'quiz_edit') return 'quiz';
		if (t === 'lesson_edit') return 'lesson';
		if (t === 'restore') return 'topic';
		return 'quiz';
	}

	/* rev35 (B-1): quote-safe (User-Agent and titles are shown in attributes). */
	function esc(s) { return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }

	// Toggle diff panels.
	$(document).on('click', '.lmsgb-diff-toggle', function() {
		var $panel = $('#' + $(this).data('target'));
		$panel.toggleClass('open');
		$(this).html($panel.hasClass('open') ? '▾ Hide Changes' : '▸ View Changes');
	});

	// rev37 (B9): retry the request that failed.
	$(document).on('click', '.lmsgb-logs-retry', function(){
		var page = parseInt($(this).attr('data-page'), 10) || 1;
		$('#lmsgb-logs-output').empty().append($('<p style="padding:20px;text-align:center;color:#5b6576;"></p>').text(i18n.loading || 'Loading logs…'));
		loadLogs(page);
	});

	$('#lmsgb-log-filter').on('change', function(){ loadLogs(1); });
	$('#lmsgb-log-user-filter').on('change', function(){ loadLogs(1); });
	$('#lmsgb-log-from, #lmsgb-log-to').on('change', function(){ loadLogs(1); });
	$('#lmsgb-logs-prev').on('click', function(){ if (curPage > 1) loadLogs(curPage - 1); });
	$('#lmsgb-logs-next').on('click', function(){ loadLogs(curPage + 1); });

	$('#lmsgb-clear-logs').on('click', function(){
		lmsgbConfirm('Clear all activity logs? This cannot be undone.', function () {
		$.post(lmsgb_ajax.ajax_url, {
			action: 'lmsgb_activity_log_clear',
			nonce:  lmsgb_ajax.nonce
		}, function(res){ if (res && res.success) { loadLogs(1); } else { $('#lmsgb-response').removeClass('lmsgb-success').addClass('lmsgb-error').text((res && res.data && res.data.message) || 'The logs could not be cleared.').show(); } }, 'json').fail(function(){ $('#lmsgb-response').removeClass('lmsgb-success').addClass('lmsgb-error').text('The logs could not be cleared.').show(); }); // rev35d: never silent
		}, {danger: true, yes: 'Clear all logs'});
	});

	window.lmsgbActivityLogFilters = function () {
		return {
			filter_type: $('#lmsgb-log-filter').val() || '',
			filter_user: $('#lmsgb-log-user-filter').val() || '',
			date_from: $('#lmsgb-log-from').val() || '',
			date_to: $('#lmsgb-log-to').val() || ''
		};
	};

	loadLogs(1);
})(jQuery);
