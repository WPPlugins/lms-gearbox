/**
 * LMS Gearbox — Admin JS
 *
 * @since 1.0.0
 * @since 2.2.0 Settings save, add-on toggle, confirm setting.
 * @package ABSE
 */

(function ($) {
	'use strict';

	/* 1.1.0: links shown after a bulk change (for example Undo / History) come
	   from plugins that keep a change history: they set
	   window.lmsgbBatchLinksHook(batchId, ctx) to return HTML. Core adds none. */
	function batchLinks(batchId, ctx) {
		if (!batchId || typeof window.lmsgbBatchLinksHook !== 'function') return '';
		try { return String(window.lmsgbBatchLinksHook(String(batchId), ctx || {}) || ''); } catch (e) { return ''; }
	}

	var ABSE = {

		pollTimer: null,

		init: function () {
			this.cacheDom();
			this.createProgressOverlay();
			this.createStickyBar();
			this.bindCourseEvents();
			this.bindShowSelected();
			this.bindSettingsEvents();
			this.bindFormSubmit();
			this.bindHistoryEvents();
			this.bindSettingsPageEvents();
			this.handleDependencies();
			this.updateStickyBar();
			this.updateSectionBadges();
		},

		cacheDom: function () {
			this.$form         = $('#lmsgb-bulk-form');
			this.$submitBtn    = $('#lmsgb-submit-btn');
			this.$response     = $('#lmsgb-response');
			this.$postType     = this.$form.find('input[name="lmsgb_post_type"]');
			this.$searchInput  = $('#lmsgb-course-search');
			this.$selectAll    = $('#lmsgb-select-all-courses');
			this.$courseList   = $('#lmsgb-course-list');
			this.$courseItems  = this.$courseList.find('.lmsgb-course-item');
			this.$courseBoxes  = this.$courseList.find('.lmsgb-course-checkbox');
			this.$selectedCnt = $('#lmsgb-selected-count');
			this.$progressWrap = $('#lmsgb-progress-wrap');
			this.$progressBar  = $('#lmsgb-progress-bar');
			this.$progressText = $('#lmsgb-progress-text');
		},

		/* ---------------------------------------------------------
		   OVERLAY
		   --------------------------------------------------------- */
		createProgressOverlay: function () {
			if ($('#lmsgb-progress-overlay').length) return;
			$('body').append(
				// rev37 (B2): styled in admin-style.css as a full-screen layer that blocks clicks while it shows.
				'<div id="lmsgb-progress-overlay" class="lmsgb-overlay" style="display:none;" role="status" aria-live="polite">' +
					'<div class="lmsgb-overlay-content">' +
						'<div class="lmsgb-overlay-spinner"></div>' +
						'<h3 class="lmsgb-overlay-title">' + lmsgb_ajax.i18n.processing + '</h3>' +
						'<p class="lmsgb-overlay-desc" id="lmsgb-overlay-desc"></p>' +
					'</div>' +
				'</div>'
			);
			this.$overlay     = $('#lmsgb-progress-overlay');
			this.$overlayDesc = $('#lmsgb-overlay-desc');
		},

		showOverlay: function (msg) {
			// rev37 (B2): the layer is now visible; do not repeat the title ("Processing…") as its description.
			this.$overlayDesc.text(msg && msg !== lmsgb_ajax.i18n.processing ? msg : '');
			this.$overlay.fadeIn(150);
		},

		hideOverlay: function () {
			this.$overlay.fadeOut(150);
		},

		/* ---------------------------------------------------------
		   STICKY ACTION BAR (#1)
		   --------------------------------------------------------- */
		createStickyBar: function () {
			if (!this.$form.length) return;

			var bar = '<div class="lmsgb-sticky-bar" id="lmsgb-sticky-bar">' +
				'<div class="lmsgb-sticky-info">' +
					'<span id="lmsgb-sticky-courses" class="lmsgb-sticky-chip">0 courses</span>' +
					'<span id="lmsgb-sticky-settings" class="lmsgb-sticky-chip">0 settings</span>' +
				'</div>' +
				'<div class="lmsgb-sticky-actions">' +
					'<button type="button" id="lmsgb-reset-form" class="button button-small">Reset</button>' +
					// rev18: the label says what the click does ("Confirm before applying" Off = applies at once).
					'<button type="button" id="lmsgb-sticky-apply" class="button button-primary button-small">' + (lmsgb_ajax.confirm_before_apply ? 'Preview & Apply' : 'Apply Now (no preview)') + '</button>' +
				'</div>' +
			'</div>';
			$('body').append(bar).addClass('lmsgb-has-sticky');

			// rev20: keep the keyboard-focused control above the fixed action bar
			// (it covered fields and course boxes reached with Tab). Scrolls only;
			// never moves focus. Dialogs and the bar itself are left alone.
			$(document).on('focusin.lmsgbSticky', function (e) {
				var el = e.target, barEl = document.getElementById('lmsgb-sticky-bar');
				if (!barEl || !el || !el.getBoundingClientRect || barEl.contains(el) || !$(barEl).hasClass('lmsgb-sticky-visible') || $(el).closest('.lmsgb-modal-overlay').length) return;
				var fix = function () {
					var r = el.getBoundingClientRect(), top = barEl.getBoundingClientRect().top;
					if (r.height && r.bottom > top - 8) {
						window.scrollBy(0, Math.ceil(r.bottom - top + 16));
					}
				};
				if (window.requestAnimationFrame) window.requestAnimationFrame(fix); else fix();
			});

			var self = this;
			$('#lmsgb-sticky-apply').on('click', function () { self.submitBulk(); });
			$('#lmsgb-reset-form').on('click', function () { self.resetForm(); });
		},

		updateStickyBar: function () {
			var cc = this.$courseBoxes ? this.$courseBoxes.filter(':checked').length : 0;
			var sc = this.$form.length ? this.$form.find('.lmsgb-enable-checkbox:checked').length : 0;
			$('#lmsgb-sticky-courses').text(cc + ' course' + (cc !== 1 ? 's' : ''));
			$('#lmsgb-sticky-settings').text(sc + ' setting' + (sc !== 1 ? 's' : ''));

			var $bar = $('#lmsgb-sticky-bar');
			if (cc > 0 || sc > 0) $bar.addClass('lmsgb-sticky-visible');
			else $bar.removeClass('lmsgb-sticky-visible');
		},

		/* ---------------------------------------------------------
		   RESET FORM (#5)
		   --------------------------------------------------------- */
		resetForm: function () {
			var self = this;
			lmsgbConfirm('Clear all course selections and enabled settings?', function () {
				self.$courseBoxes.prop('checked', false);
				self.$selectAll.prop('checked', false);
				self.$form.find('.lmsgb-enable-checkbox').prop('checked', false);
				self.$form.find('.lmsgb-field-row').removeClass('lmsgb-field-enabled');
				$('#lmsgb-item-list .lmsgb-item-cb').prop('checked', false);
				// rev18: the carried-over-selection note and the stored selection go too.
				$('#lmsgb-scope-note').remove();
				try { sessionStorage.setItem('lmsgb_selected_courses', '[]'); } catch (err) {}
				if (typeof self.updateItemCount === 'function') self.updateItemCount();
				self.updateSelectedCount();
				self.updateStickyBar();
				self.updateSectionBadges();
				self.handleDependencies();
				// rev31: a completed Reset leaves nothing unapplied, so leaving the
				// editor no longer asks; the next include/value change or template
				// Load sets the flag again. (Cancel keeps it as it was.)
				self.dirty = false;
			});
		},

		/* ---------------------------------------------------------
		   SECTION BADGES (#4)
		   --------------------------------------------------------- */
		updateSectionBadges: function () {
			$('.lmsgb-section-title').each(function () {
				var $body = $(this).next('.lmsgb-section-body');
				var count = $body.find('.lmsgb-enable-checkbox:checked').length;
				var $badge = $(this).find('.lmsgb-section-badge');
				if (!$badge.length) {
					$badge = $('<span class="lmsgb-section-badge"></span>');
					// rev30: the section title is the <h3> itself (there is no <h4>
					// inside it), so the badge was never placed. Put it after the label.
					var $label = $(this).find('.lmsgb-section-label').first();
					if ($label.length) $label.after($badge); else $(this).append($badge);
				}
				if (count > 0) $badge.text(count + ' enabled').show();
				else $badge.hide();
			});

			// Add expand/collapse all buttons if not already present.
			if (!$('#lmsgb-expand-collapse-bar').length && $('.lmsgb-section-title').length > 1) {
				var bar = '<div id="lmsgb-expand-collapse-bar" class="lmsgb-expand-collapse-bar">' +
					'<button type="button" id="lmsgb-expand-all-sections" class="button button-small">Expand All</button>' +
					'<button type="button" id="lmsgb-collapse-all-sections" class="button button-small">Collapse All</button>' +
				'</div>';
				$('.lmsgb-settings-header').append(bar);
			}
		},

		/* ---------------------------------------------------------
		   SHOW SELECTED TOGGLE (#7)
		   --------------------------------------------------------- */
		bindShowSelected: function () {
			var self = this;
			$(document).on('click', '#lmsgb-show-selected', function () {
				var on = $(this).hasClass('active');
				$(this).toggleClass('active');
				if (!on) {
					self.$courseItems.each(function () {
						$(this).toggle($(this).find('input').prop('checked'));
					});
					$(this).text('Show All');
				} else {
					self.$courseItems.show();
					$(this).text('Show Selected');
				}
				self.syncSelectAll(); // rev35i: Select All reflects what is now listed
			});
		},

		/* ---------------------------------------------------------
		   COURSE CHECKLIST
		   --------------------------------------------------------- */
		bindCourseEvents: function () {
			var self = this;

			this.$searchInput.on('input', function () {
				var q = $(this).val().toLowerCase();
				self.$courseItems.each(function () {
					// rev37 (B1): read as a string; .data() turns "2024" into a number (no indexOf) and crashed the loop.
					var title = String($(this).attr('data-title') || '');
					$(this).toggleClass('lmsgb-hidden', q !== '' && title.indexOf(q) === -1);
				});
				self.syncSelectAll();
			});

			this.$selectAll.on('change', function () {
				// Only affect VISIBLE items (respects search, category, prefix filters).
				self.$courseItems.filter(':visible').find('.lmsgb-course-checkbox').prop('checked', this.checked);
				self.updateSelectedCount();
			});

			this.$courseBoxes.on('change', function () {
				self.syncSelectAll();
				self.updateSelectedCount();
			});
		},

		syncSelectAll: function () {
			var $visible   = this.$courseItems.filter(':visible').find('.lmsgb-course-checkbox');
			var allChecked = $visible.length > 0 && $visible.filter(':checked').length === $visible.length;
			this.$selectAll.prop('checked', allChecked);
		},

		updateSelectedCount: function () {
			this.$selectedCnt.text(this.$courseBoxes.filter(':checked').length);
			this.updateStickyBar();
		},

		/* ---------------------------------------------------------
		   SETTINGS PANEL (bulk editor sections)
		   --------------------------------------------------------- */
		bindSettingsEvents: function () {
			var self = this;

			$(document).on('click', '.lmsgb-section-title', function () {
				$(this).toggleClass('collapsed')
					   .next('.lmsgb-section-body').toggleClass('collapsed');
			});

			// Expand All / Collapse All sections.
			$(document).on('click', '#lmsgb-expand-all-sections', function () {
				$('.lmsgb-section-title').removeClass('collapsed');
				$('.lmsgb-section-body').removeClass('collapsed');
			});
			$(document).on('click', '#lmsgb-collapse-all-sections', function () {
				$('.lmsgb-section-title').addClass('collapsed');
				$('.lmsgb-section-body').addClass('collapsed');
			});

			$(document).on('change', '.lmsgb-enable-checkbox', function () {
				$(this).closest('.lmsgb-field-row').toggleClass('lmsgb-field-enabled', this.checked);
				self.handleExclusive($(this));
				self.handleDependencies();
				self.updateStickyBar();
				self.updateSectionBadges();
			});

			$(document).on('change', '.lmsgb-setting-input', function () {
				// Auto-enable: when user changes a value, auto-tick the include checkbox (#2).
				var $row = $(this).closest('.lmsgb-field-row');
				var $cb  = $row.find('.lmsgb-enable-checkbox');
				if (!$cb.prop('checked')) {
					$cb.prop('checked', true);
					$row.addClass('lmsgb-field-enabled');
					// rev25: an auto-included Video / Assignment / Timer toggle unticks
					// the other two, as ticking its Include box does (LearnDash keeps
					// only one of them on).
					self.handleExclusive($cb);
					self.updateStickyBar();
					self.updateSectionBadges();
				} else if ($row.attr('data-exclusive')) {
					// rev26: an included Video / Assignment / Timer turned On unticks
					// another one included as On.
					self.handleExclusive($cb);
					self.updateStickyBar();
					self.updateSectionBadges();
				}
				self.handleDependencies();
			});
		},

		/**
		 * Handle conditional field visibility.
		 *
		 * data-depends="parent_key" → show when parent enable is checked (checkbox type)
		 * data-depends="parent_key:value" → show when parent enable is checked AND value matches
		 * data-depends="parent_key:val1,val2" → show when value matches any
		 */
		handleDependencies: function () {
			var $allRows = $('.lmsgb-field-row');

			$allRows.filter('[data-depends]').each(function () {
				var $row      = $(this);
				var depends   = $row.attr('data-depends');
				var parts     = depends.split(':');
				var parentKey = parts[0];
				var reqVals   = parts[1] ? parts[1].split(',') : null;

				var $parentRow = $allRows.filter(function () {
					return $(this).find('.lmsgb-enable-checkbox[value="' + parentKey + '"]').length > 0;
				});

				var show = false;

				if ($parentRow.length) {
					var parentEnabled = $parentRow.find('.lmsgb-enable-checkbox').prop('checked');

					if (reqVals) {
						// Value-based dependency (e.g., course_price_type:paynow).
						// Show if value matches — regardless of enable checkbox state.
						// This lets users see sub-fields as they explore values.
						var $input = $parentRow.find('.lmsgb-setting-input');
						var val = $input.is(':checkbox')
							? ($input.prop('checked') ? 'on' : '')
							: $input.val();
						show = reqVals.indexOf(val) !== -1;
					} else {
						// Simple dependency (e.g., lesson_video_url depends on lesson_video_enabled).
						// Show when parent's enable checkbox is checked.
						show = parentEnabled;
					}
				}

				if (show) {
					$row.removeClass('lmsgb-dep-hidden');
				} else {
					$row.addClass('lmsgb-dep-hidden');
					$row.find('.lmsgb-enable-checkbox').prop('checked', false);
					$row.removeClass('lmsgb-field-enabled');
				}
			});
		},

		/**
		 * Handle mutual exclusivity (Video / Assignment / Timer).
		 *
		 * When a field with data-exclusive="group" is enabled, all other fields
		 * in the same exclusive group get their enable checkbox unchecked.
		 */
		handleExclusive: function ($checkbox) {
			if (!$checkbox.prop('checked')) return;

			var $row  = $checkbox.closest('.lmsgb-field-row');
			var group = $row.attr('data-exclusive');
			if (!group) return;

			var isOn = function (key) { return $('#lmsgb-field-' + key).prop('checked') === true; };
			var selfKey = $checkbox.val();

			// rev26: only ONE of the group can be included set to On. Another
			// one may stay included set to Off — that is how a mode already on
			// in LearnDash is switched off while turning this one on (the
			// server refuses a request that would leave two on).
			if (!isOn(selfKey)) return;

			$('.lmsgb-field-row[data-exclusive="' + group + '"]').each(function () {
				var $other = $(this).find('.lmsgb-enable-checkbox');
				if ($other.val() !== selfKey && $other.prop('checked') && isOn($other.val())) {
					$other.prop('checked', false);
					$(this).removeClass('lmsgb-field-enabled');
					// rev35d: its dependent settings (e.g. Video URL) leave the request too —
					// LearnDash ignores them without their switch.
					var otherKey = $other.val();
					$('.lmsgb-field-row[data-depends^="' + otherKey + ':"]').each(function () {
						var $dep = $(this).find('.lmsgb-enable-checkbox');
						if ($dep.prop('checked')) {
							$dep.prop('checked', false);
							$(this).removeClass('lmsgb-field-enabled');
						}
					});
				}
			});
		},

		/* ---------------------------------------------------------
		   BULK FORM SUBMIT (with preview step)
		   --------------------------------------------------------- */
		bindFormSubmit: function () {
			var self = this;
			this.$form.on('submit', function (e) {
				e.preventDefault();
				self.submitBulk();
			});

			// Preview modal confirm/cancel.
			$(document).on('click', '#lmsgb-preview-confirm', function () {
				$('#lmsgb-preview-modal').hide();
				self.executeBulk();
			});
			// rev37 (B3-cancel): the footer Cancel button closes the same way as ×, so a late preview answer stays stale.
			// The add-ons' own copy of the dialog keeps an inline onclick (needed on Core 1.0.1); both just hide it.
			$(document).on('click', '#lmsgb-preview-cancel, #lmsgb-preview-cancel-btn', function () {
				self.previewSeq = (self.previewSeq || 0) + 1; // rev37 (B3): an answer still on its way is now stale
				$('#lmsgb-preview-modal').hide();
			});
		},

		collectFormData: function () {
			var selectedIds = [];
			this.$courseBoxes.filter(':checked').each(function () {
				selectedIds.push($(this).val());
			});

			// "All courses" is sent only when every course box is ticked. A
			// filter or "Show Selected" can leave Select All ticked while some
			// courses are unticked; those cases send the ticked IDs instead.
			var totalBoxes = this.$courseBoxes.length;
			var selectAll  = this.$selectAll.prop('checked') && totalBoxes > 0 && selectedIds.length === totalBoxes;

			var $enabled = this.$form.find('.lmsgb-enable-checkbox:checked');
			var enabledFields = [];
			var settings = {};

			$enabled.each(function () {
				var key = $(this).val();
				enabledFields.push(key);
				var $row   = $(this).closest('.lmsgb-field-row');
				var $input = $row.find('.lmsgb-setting-input');
				settings[key] = $input.is(':checkbox')
					? ($input.prop('checked') ? 'on' : '')
					: $input.val();
			});

			var mode = $('input[name="lmsgb_select_mode"]:checked').val() || 'all';
			var specificIds = [];
			if (mode === 'specific') {
				$('#lmsgb-item-list .lmsgb-item-cb:checked').each(function () {
					if (specificIds.indexOf($(this).val()) === -1) specificIds.push($(this).val()); // rev35h: once per item
				});
			}

			return {
				selectedIds:    selectedIds,
				selectAll:      selectAll,
				enabledFields:  enabledFields,
				settings:       settings,
				postType:       this.$postType.val() || 'course',
				mode:           mode,
				specificIds:    specificIds
			};
		},

		submitBulk: function () {
			// rev37 (B2): no second preview or apply while an apply request is running.
			if (this.applyInFlight) return;
			var data = this.collectFormData();

			if (!data.selectAll && data.selectedIds.length === 0) {
				this.showMessage('error', lmsgb_ajax.i18n.no_course);
				return;
			}
			if (data.enabledFields.length === 0) {
				this.showMessage('error', lmsgb_ajax.i18n.no_setting);
				return;
			}
			if (data.mode === 'specific' && data.specificIds.length === 0) {
				this.showMessage('error', 'No items selected. Please select at least one item from the list.');
				return;
			}
			if (this.refuseUnreadable()) return; // rev35h/i

			// Store for later execution.
			this._pendingData = data;

			// If confirm/preview is enabled, show preview first.
			if (lmsgb_ajax.confirm_before_apply) {
				this.showPreview(data);
			} else {
				this.executeBulk();
			}
		},

		showPreview: function (data) {
			var self = this;
			var $modal = $('#lmsgb-preview-modal');
			var $body  = $('#lmsgb-preview-body');
			$body.html('<p style="text-align:center;padding:20px;color:#646970;">Loading preview…</p>');
			$('#lmsgb-preview-confirm').prop('disabled', true); // rev18: no Apply before the targets are known
			$modal.show();
			// rev37 (B3): only the newest preview request may fill the dialog; a late
			// answer to an earlier (cancelled or replaced) one is ignored.
			var seq = this.previewSeq = (this.previewSeq || 0) + 1;

			$.post(lmsgb_ajax.ajax_url, {
				action:         'lmsgb_preview_changes',
				nonce:          lmsgb_ajax.nonce,
				post_type:      data.postType,
				// Same target fields as Apply (rev18): the server resolves the
				// lessons/topics/quizzes of these courses, or the picked items.
				select_all:     data.selectAll ? 'yes' : 'no',
				course_ids:     data.selectAll ? [] : data.selectedIds,
				select_mode:    data.mode,
				post_ids:       (data.mode === 'specific' && data.specificIds.length) ? data.specificIds : [],
				settings:       data.settings
			}, function (res) {
				if (seq !== self.previewSeq) return; // rev37 (B3): stale preview
				if (!res || !res.success) {
					$body.html('<p style="color:#d63638;">' + esc(res && res.data && res.data.message ? res.data.message : 'Error') + '</p>');
					$('#lmsgb-preview-confirm').prop('disabled', true);
					return;
				}
				$('#lmsgb-preview-confirm').prop('disabled', false);
				var d = res.data;
				var nouns = { course: ['course', 'courses'], lesson: ['lesson', 'lessons'], topic: ['topic', 'topics'], quiz: ['quiz', 'quizzes'] };
				var nn = nouns[d.post_type] || ['item', 'items'];
				var noun = function (n) { return n + ' ' + (n === 1 ? nn[0] : nn[1]); };
				// rev19: the counts come from the server and cover the whole
				// selection, or the summary says how many were not checked. The
				// whole selection is only called "already set" when every item
				// was checked.
				var notChecked = d.not_evaluated || 0;
				var h = '<div class="lmsgb-preview-summary">Apply covers <strong>' + esc(noun(d.total_posts)) + '</strong>' +
					(notChecked ? '. Checked the first <strong>' + d.evaluated + '</strong>: ' : ': ') +
					'<strong>' + d.will_change + '</strong> will change, ' +
					'<strong>' + d.unchanged + '</strong> already set.' +
					(notChecked ? ' <strong>' + notChecked + '</strong> not checked; Apply will update them too.' : '') +
					(d.skipped ? ' <strong>' + d.skipped + '</strong> skipped (you cannot edit them).' : '') +
					(d.blocked_count ? ' <strong>' + d.blocked_count + '</strong> will be left unchanged (see below).' : '') + '</div>';
				// rev35d: items Apply will leave unchanged, with the reason.
				var blockedNote = '';
				if (d.blocked && d.blocked.length) {
					blockedNote = '<p class="lmsgb-preview-note"><strong>Left unchanged:</strong></p><ul class="lmsgb-preview-note">';
					d.blocked.forEach(function (b) { blockedNote += '<li>' + esc(b.title || ('#' + b.id)) + ' (ID ' + esc(String(parseInt(b.id, 10) || 0)) + ') — ' + esc(b.message) + '</li>'; });
					blockedNote += '</ul>';
				}

				if (d.will_change === 0 && d.blocked_count && !d.unchanged && !notChecked) {
					// rev35d: nothing to change because every item will be left unchanged.
				} else if (d.will_change === 0) {
					h += notChecked
						? '<p class="lmsgb-preview-note">None of the ' + d.evaluated + ' checked ' + esc(nn[1]) + ' would change. The other ' + notChecked + ' were not checked, so some of them may still change.</p>'
						: '<p style="padding:12px;color:#007017;">' + (d.evaluated === 1 ? 'This ' + esc(nn[0]) + ' already has these values.' : 'All ' + esc(noun(d.evaluated)) + ' already have these values.') + ' Nothing to change.</p>';
				} else {
					h += '<table class="lmsgb-preview-table"><thead><tr><th>' + esc(nn[0].charAt(0).toUpperCase() + nn[0].slice(1)) + '</th><th>Field</th><th>Current</th><th>New</th></tr></thead><tbody>';
					d.preview.forEach(function (p) {
						if (p.no_change) return;
						p.changes.forEach(function (c, i) {
							h += '<tr>';
							if (i === 0) h += '<td rowspan="' + p.changes.length + '"><strong>' + esc(p.title) + '</strong><br><small>ID: ' + p.id + '</small></td>';
							h += '<td>' + esc(c.field) + '</td>';
							// rev35 (L-6): readable values from the server (On/Off, option labels, dates).
							var bShow = (c.before_display !== undefined) ? c.before_display : c.before;
							var aShow = (c.after_display !== undefined) ? c.after_display : c.after;
							h += '<td class="lmsgb-diff-old">' + esc((bShow === '' || bShow == null) ? '(empty)' : bShow) + '</td>';
							h += '<td class="lmsgb-diff-new">' + esc((aShow === '' || aShow == null) ? '(empty)' : aShow) + '</td>';
							h += '</tr>';
						});
					});
					h += '</tbody></table>';
				}

				if (d.will_change > d.shown_changed) {
					h += '<p class="lmsgb-preview-note">Showing the first ' + d.shown_changed + ' of the ' + d.will_change + ' ' + esc(nn[1]) + ' that will change.</p>';
				}
				h += blockedNote;

				// rev35g: nothing to write → no Apply (it would only record an empty change).
				if (d.will_change === 0 && !notChecked) {
					$('#lmsgb-preview-confirm').prop('disabled', true);
				}
				$body.html(h);
			}, 'json').fail(function () {
				// rev37 (B3 follow-up): a lost or broken preview request no longer leaves
				// the dialog on "Loading preview…". A stale request's failure is ignored.
				if (seq !== self.previewSeq) return;
				$body.html('<p style="color:#d63638;">' + esc(lmsgb_ajax.i18n.preview_failed || 'The preview could not be loaded. Nothing was changed. Close this dialog and try again.') + '</p>');
				// No Apply from a preview whose targets are unknown (rev18); the editor's
				// own buttons stay usable so the preview can be requested again.
				$('#lmsgb-preview-confirm').prop('disabled', true);
				if (!self.applyInFlight) {
					$('#lmsgb-sticky-apply').prop('disabled', false);
					if (self.$submitBtn) self.$submitBtn.prop('disabled', false);
				}
			});
		},

		// rev37 (B2): one apply request at a time, from either Apply button, with
		// or without the preview step. Both buttons are disabled while it runs.
		setApplyInFlight: function (on) {
			this.applyInFlight = !!on;
			$('#lmsgb-sticky-apply').prop('disabled', !!on);
			if (on) this.$submitBtn.prop('disabled', true);
		},

		executeBulk: function () {
			var self = this;
			if (this.applyInFlight) return; // rev37 (B2): a double click starts one batch, not two
			var fd   = this._pendingData || this.collectFormData();
			var ajaxAction = 'lmsgb_apply_' + fd.postType + '_settings';

			var data = {
				action:         ajaxAction,
				nonce:          lmsgb_ajax.nonce,
				select_all:     fd.selectAll ? 'yes' : 'no',
				course_ids:     fd.selectAll ? [] : fd.selectedIds,
				enabled_fields: fd.enabledFields,
				settings:       fd.settings,
				select_mode:    fd.mode
			};

			// If specific mode, send explicit post IDs instead of course IDs.
			if (fd.mode === 'specific' && fd.specificIds.length > 0) {
				data.post_ids = fd.specificIds;
			}

			this.setApplyInFlight(true);
			this.showOverlay(lmsgb_ajax.i18n.processing);

			$.ajax({
				url:      lmsgb_ajax.ajax_url,
				type:     'POST',
				data:     data,
				dataType: 'json'
			})
			.done(function (res) {
				var i18n = lmsgb_ajax.i18n;
				self.setApplyInFlight(false); // rev37 (B2): released first, so a display error cannot keep it locked
				if (res && res.success) {
					// The request was accepted: what was chosen is now applied or queued.
					self.dirty = false;
					if (res.data.mode === 'async') {
						self.hideOverlay();
						self.startPolling(res.data.batch_id, res.data.total);
					} else {
						self.hideOverlay();
						var d = res.data;
						var msg = esc(d.message) + self.errorListHtml(d.progress && d.progress.errors);
						if (d.batch_id) {
							msg += batchLinks(d.batch_id, { undo: d.updated > 0, failed: d.failed > 0, check: false });
						}
						self.showMessage(d.failed > 0 ? 'warning' : 'success', msg);
						self.$submitBtn.prop('disabled', false);
						RecentOps.refresh();
					}
				} else {
					self.hideOverlay();
					var rd = (res && res.data) || {};
					var emsg = esc(rd.message || i18n.error);
					if (rd.batch_id && rd.failed) {
						emsg += self.errorListHtml(rd.progress && rd.progress.errors);
						emsg += batchLinks(rd.batch_id, { undo: false, failed: true, check: false });
						RecentOps.refresh();
					}
					self.showMessage('error', emsg);
					self.$submitBtn.prop('disabled', false);
				}
			})
			.fail(function (xhr) {
				self.setApplyInFlight(false); // rev37 (B2)
				self.hideOverlay();
				var j = xhr && xhr.responseJSON;
				if (j && j.data && j.data.message) {
					// The server answered and refused (e.g. permission): nothing was started.
					self.showMessage('error', esc(j.data.message));
				} else {
					// No answer: the update may or may not have started. Never invite a
					// blind retry — point to the durable status list instead.
					self.showMessage('warning', esc(lmsgb_ajax.i18n.lost_response));
					RecentOps.refresh(true);
				}
				self.$submitBtn.prop('disabled', false);
			});
		},

		errorListHtml: function (errors) {
			if (!errors || !errors.length) return '';
			// rev20: say which kind of "not updated" each item is.
			var kinds = { failed: 'Failed', enqueue_failed: 'Could not be queued', canceled: 'Canceled' };
			// rev37 (A4): items that were written but whose History record is incomplete.
			kinds.success = lmsgb_ajax.i18n.item_noted || 'Updated (History record incomplete)';
			var h = '<ul class="lmsgb-error-list">';
			errors.forEach(function (x) {
				h += '<li>' + esc(x.title || ('#' + x.post_id)) + ' — ' + (kinds[x.status] ? '<strong>' + esc(kinds[x.status]) + ':</strong> ' : '') + esc(x.error) + '</li>';
			});
			return h + '</ul>';
		},

		// rev37 (A4): the listed items that were NOT updated (written items with a
		// History note are listed too, with status 'success').
		failedOnly: function (errors) {
			return (errors || []).filter(function (x) { return x && 'success' !== x.status; });
		},

		// rev37 (A4): "Showing N of the M items not updated." (failed items only).
		showingNote: function (errors, failed) {
			var n = this.failedOnly(errors).length;
			if (!failed || n >= failed) return '';
			return '<p class="lmsgb-preview-note">' + esc(fmt(lmsgb_ajax.i18n.showing_failed || 'Showing %1$d of the %2$d items not updated.', n, failed)) + '</p>';
		},

		// rev20: "1 failed, 1 canceled" from the progress breakdown ('' for older records).
		notUpdatedText: function (d) {
			var parts = [];
			if (d.item_failed) parts.push(d.item_failed + ' failed');
			if (d.not_queued) parts.push(d.not_queued + ' could not be queued');
			if (d.canceled) parts.push(d.canceled + ' canceled');
			return parts.join(', ');
		},

		/* ---------------------------------------------------------
		   ASYNC POLLING
		   --------------------------------------------------------- */
		startPolling: function (batchId, total, resume) {
			var self = this;
			var last = resume ? (this.lastProgress || {}) : {};
			var lastCompleted = resume && last.completed !== undefined ? last.completed : -1;
			var stallStart = Date.now();
			// Action Scheduler starts its async runner at most once a minute, so
			// allow ~75 s without progress before reporting that the work is not
			// finished yet (it is never reported as done until the site says so).
			var STALL_TIMEOUT = 75000;

			clearInterval(this.pollTimer);
			// rev37 (B4): each polling run has its own token. An answer that arrives
			// after another batch's polling started (or after this run finished) is
			// ignored, and a run never sends a poll while its previous one is unanswered.
			var token = this.pollToken = {};
			var waiting = false;
			if (!resume) {
				this.lastProgress = null;
			}
			this.$progressWrap.stop(true, true).css('opacity', '').show();
			this.$progressBar.removeClass('lmsgb-progress-unknown');
			if (resume && last.total) {
				this.$progressBar.css('width', Math.round((last.completed / last.total) * 100) + '%');
				this.$progressText.text(fmt(lmsgb_ajax.i18n.async_progress, last.completed, last.total));
			} else {
				this.$progressBar.css('width', '0%');
				this.$progressText.text(lmsgb_ajax.i18n.async_started);
			}

			this.pollTimer = setInterval(function () {
				if (waiting || self.pollToken !== token) return; // rev37 (B4): no overlapping polls
				waiting = true;
				$.post(lmsgb_ajax.ajax_url, {
					action:   'lmsgb_poll_progress',
					nonce:    lmsgb_ajax.nonce,
					batch_id: batchId
				}, function (res) {
					waiting = false;
					if (self.pollToken !== token) return; // rev37 (B4): answer for a batch no longer shown
					if (!res || !res.success || !res.data || 'unknown' === res.data.status) {
						// No verified answer (expired login/nonce, missing record):
						// keep the last verified state; report "unconfirmed" after the
						// same grace period — never "done".
						if (res && res.success && res.data && 'unknown' === res.data.status) {
							self.finishPolling(batchId, total, 'unknown');
						} else if (Date.now() - stallStart > STALL_TIMEOUT) {
							self.finishPolling(batchId, total, 'unknown');
						}
						return;
					}

					var d   = res.data;
					var t   = d.total || total;
					var pct = t > 0 ? Math.round((d.completed / t) * 100) : 0;

					self.lastProgress = d;
					self.$progressBar.css('width', pct + '%');
					self.$progressText.text(fmt(lmsgb_ajax.i18n.async_progress, d.completed, t));

					// Track progress for stall detection.
					if (d.completed !== lastCompleted) {
						lastCompleted = d.completed;
						stallStart = Date.now();
					}

					if (d.done) {
						self.finishPolling(batchId, t, 'done');
					} else if (Date.now() - stallStart > STALL_TIMEOUT) {
						// Not finished and no progress lately (the site's background
						// runner may be slow or not running). Say so with real counts.
						self.finishPolling(batchId, t, 'stalled');
					}
				}, 'json').fail(function () {
					waiting = false;
					if (self.pollToken !== token) return; // rev37 (B4)
					// Lost response: the state is unconfirmed after the grace period.
					if (Date.now() - stallStart > STALL_TIMEOUT) {
						self.finishPolling(batchId, total, 'unknown');
					}
				});
			}, 2000);
		},

		/**
		 * Stop polling and show what is actually known about the batch.
		 *
		 * @param {string}         batchId
		 * @param {number}         total
		 * @param {string|boolean} state 'done' | 'stalled' | 'unknown' (true = 'stalled', for older callers).
		 */
		finishPolling: function (batchId, total, state) {
			var self = this;
			var i18n = lmsgb_ajax.i18n;
			var d    = this.lastProgress || {};
			if (state === true) { state = 'stalled'; }
			if (!state) { state = 'done'; }
			clearInterval(this.pollTimer);
			this.pollTimer = null;
			this.pollToken = null; // rev37 (B4): answers still on their way for this run are ignored

			var t     = d.total || total || 0;
			var done  = d.completed || 0;
			var pct   = t > 0 ? Math.round((done / t) * 100) : 0;
			var msg, text, type, fade = false, undo = false, check = false;
			this.$progressBar.removeClass('lmsgb-progress-unknown');

			if (state === 'stalled') {
				// Keep the last verified fraction; the work is not finished.
				this.$progressBar.css('width', pct + '%');
				text  = fmt(i18n.async_stalled_short, done, t);
				msg   = esc(fmt(i18n.async_stalled, done, t));
				type  = 'info';
				check = true;
			} else if (state === 'unknown') {
				this.$progressBar.css('width', pct + '%').addClass('lmsgb-progress-unknown');
				text  = fmt(i18n.async_unknown_short, done, t);
				msg   = esc(i18n.async_unknown);
				type  = 'warning';
				check = true;
			} else if (d.failed > 0) {
				this.$progressBar.css('width', '100%');
				var kinds = this.notUpdatedText(d);
				if (d.succeeded > 0) {
					text = kinds ? (d.succeeded + ' of ' + t + ' items updated; ' + kinds + '.') : fmt(i18n.async_partial || '%1$d of %2$d items updated; %3$d failed.', d.succeeded, t, d.failed);
					type = 'warning';
					undo = true;
				} else {
					text = (t === 1 && i18n.async_failed_one ? String(i18n.async_failed_one) : String(i18n.async_failed_all || 'None of the %d items were updated.').replace('%d', t)) + (kinds ? ' (' + kinds + ')' : ''); // rev30: singular
					type = 'error';
				}
				msg = esc(text) + this.errorListHtml(d.errors);
				msg += this.showingNote(d.errors, d.failed); // rev37 (A4): counts failed items only
			} else {
				this.$progressBar.css('width', '100%');
				text = ((d.succeeded || 0) === 1 && i18n.async_done_one) ? String(i18n.async_done_one) : String(i18n.async_done).replace('%d', d.succeeded || 0); // rev30: singular
				msg  = esc(text);
				type = 'success';
				fade = true;
				undo = d.succeeded > 0;
				if (d.noted > 0 && d.errors && d.errors.length) {
					// rev37 (A4): updated items whose History record is incomplete are listed under the success message.
					msg += this.errorListHtml(d.errors);
				}
			}
			this.$progressText.text(text);

			if (check && batchId) {
				msg += ' <button type="button" class="button button-small lmsgb-check-status" data-batch="' + esc(batchId) + '" data-total="' + esc(String(t)) + '">' + esc(i18n.check_status || 'Check status') + '</button>';
			}
			if (batchId) {
				msg += batchLinks(batchId, { undo: undo, failed: d.failed > 0, check: check });
			}
			this.showMessage(type, msg);
			this.$submitBtn.prop('disabled', false);

			// Only a fully successful run fades away; unfinished, unconfirmed and
			// failed results stay on screen.
			if (fade) {
				setTimeout(function () {
					self.$progressWrap.fadeOut(400);
				}, 3000);
			}
			RecentOps.refresh();
		},

		checkStatus: function ($btn) {
			var self = this;
			var batchId = String($btn.attr('data-batch') || ''); // rev37 (B1): the attribute as written, never converted by .data()
			var total   = parseInt($btn.data('total'), 10) || 0;
			var i18n    = lmsgb_ajax.i18n;
			$btn.prop('disabled', true).text(i18n.checking || 'Checking…');
			$btn.siblings('.lmsgb-check-note').remove();
			var startToken = self.pollToken; // rev37 (B4): ignore the answer if another batch's polling started meanwhile
			var failed = function () {
				$btn.prop('disabled', false).text(i18n.check_status || 'Check status');
				$btn.after(' <span class="lmsgb-check-note">' + esc(i18n.check_failed) + '</span>');
			};
			$.post(lmsgb_ajax.ajax_url, { action: 'lmsgb_poll_progress', nonce: lmsgb_ajax.nonce, batch_id: batchId }, function (res) {
				if (self.pollToken !== startToken) {
					$btn.prop('disabled', false).text(i18n.check_status || 'Check status');
					return;
				}
				if (!res || !res.success || !res.data || 'unknown' === res.data.status) {
					failed();
					return;
				}
				self.lastProgress = res.data;
				if (res.data.done) {
					self.finishPolling(batchId, res.data.total || total, 'done');
				} else {
					self.$response.hide();
					self.startPolling(batchId, res.data.total || total, true);
				}
			}, 'json').fail(failed);
		},

		bindHistoryEvents: function () {
			// History pages belong to the plugin that keeps a change history.
		},

		/* ---------------------------------------------------------
		   SETTINGS PAGE — SAVE
		   --------------------------------------------------------- */
		bindSettingsPageEvents: function () {
			var self = this;

			$('#lmsgb-settings-form').on('submit', function (e) {
				e.preventDefault();

				var formData = $(this).serializeArray();
				formData.push({ name: 'action', value: 'lmsgb_save_settings' });
				formData.push({ name: 'nonce', value: lmsgb_ajax.nonce });

				self.showOverlay(lmsgb_ajax.i18n.processing);

				$.post(lmsgb_ajax.ajax_url, $.param(formData), function (res) {
					self.hideOverlay();
					if (res.success) {
						self.showMessage('success', esc(res.data.message));
					} else {
						self.showMessage('error', esc((res.data && res.data.message) || lmsgb_ajax.i18n.error));
					}
				}, 'json').fail(function () {
					self.hideOverlay();
					self.showMessage('error', lmsgb_ajax.i18n.error);
				});
			});
		},

		/* ---------------------------------------------------------
		   UI HELPERS
		   --------------------------------------------------------- */
		showMessage: function (type, message) {
			this.$response
				.removeClass('lmsgb-success lmsgb-error lmsgb-info lmsgb-warning lmsgb-unreadable-msg')
				.addClass('lmsgb-' + type)
				.html(message)
				.show();

			$('html, body').animate({ scrollTop: this.$response.offset().top - 50 }, 200);
		},

		/* ---------------------------------------------------------
		   UNREADABLE INPUT CHECK
		   --------------------------------------------------------- */
		// rev35h: a number or date the browser cannot read (e.g. "8-0" or a
		// date without a year) reaches the code as empty. Refuse it (Apply and
		// Save template) instead of applying 0 / clearing the value.
		refuseUnreadable: function () {
			var bad = [];
			$('#lmsgb-bulk-form .lmsgb-enable-checkbox:checked').each(function () {
				var key = String($(this).val()).replace(/["\\]/g, '');
				$('#lmsgb-bulk-form [name^="settings[' + key + ']"]').each(function () {
					if (this.validity && this.validity.badInput) {
						var $row = $(this).closest('tr');
						var $l = $row.find('.lmsgb-label-col label').first();
						bad.push({ el: this, name: $.trim($l.clone().children().remove().end().text()) || key });
					}
				});
			});
			// rev35l: earlier notes and the earlier refusal message go on every check.
			$('#lmsgb-bulk-form .lmsgb-unreadable-note').remove();
			if (this.$response && this.$response.hasClass('lmsgb-unreadable-msg')) {
				this.$response.removeClass('lmsgb-unreadable-msg').hide().empty();
			}
			if (!bad.length) return false;
			// rev35l: open every section that holds an unreadable field.
			var secs = [];
			$.each(bad, function (i, b) {
				var s = $(b.el).closest('.lmsgb-settings-section').get(0);
				if (s && $.inArray(s, secs) < 0) secs.push(s);
			});
			$.each(secs, function (i, s) { $(s).find('.lmsgb-section-title.collapsed').trigger('click'); });
			this.showMessage('error', 'Nothing was changed. Please correct: ' + esc($.map(bad, function (b) { return b.name; }).join(', ')) + ' (the value could not be read — enter a complete number or date).');
			this.$response.addClass('lmsgb-unreadable-msg');
			// rev35k: a note next to each unreadable field (removed when edited),
			// then the first one is brought into view after the scroll to the message.
			$.each(bad, function (i, b) {
				var $note = $('<span class="lmsgb-unreadable-note" role="alert" style="display:block;color:#b32d2e;margin-top:4px;"></span>')
					.text('Enter a complete number or date.');
				$(b.el).after($note).one('input change', function () { $note.remove(); });
			});
			setTimeout(function () {
				try { bad[0].el.focus(); bad[0].el.scrollIntoView({ block: 'center' }); } catch (e) {}
			}, 250);
			return true;
		}

	};

	/* rev35 (B-1): escapes quotes too — the result is used inside HTML attributes. */
	function esc(s) { return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }

	// Fill %1$d / %2$d / %3$d placeholders of a translated string.
	function fmt(s, a, b, c) {
		return String(s || '').replace('%1$d', a).replace('%2$d', b).replace('%3$d', c);
	}

	/* ---------------------------------------------------------
	   RECENT BACKGROUND UPDATES (since 4.2.5)
	   A durable status list on every bulk editor page, so an update can be
	   checked after a reload, after switching editors or after a lost
	   response — with or without the History & Activity add-on. It only
	   reads status; it never re-runs or retries anything.
	   --------------------------------------------------------- */
	var RecentOps = {
		$el: null,

		init: function () {
			if (!$('#lmsgb-bulk-form').length || !$('#lmsgb-progress-wrap').length || $('#lmsgb-recent-ops').length) return;
			var i18n = lmsgb_ajax.i18n;
			this.$el = $(
				'<details id="lmsgb-recent-ops" class="lmsgb-recent-ops">' +
					'<summary>' + esc(i18n.recent_title || 'Recent background updates') + ' <span class="lmsgb-recent-count"></span></summary>' +
					'<div class="lmsgb-recent-body" aria-live="polite"></div>' +
				'</details>'
			);
			$('#lmsgb-progress-wrap').after(this.$el);
			$(document).on('click', '#lmsgb-recent-ops .lmsgb-check-status', function (e) {
				e.preventDefault();
				RecentOps.refresh(false, $(this));
			});
			this.refresh();
		},

		refresh: function (open, $btn) {
			if (!this.$el) return;
			var self = this, i18n = lmsgb_ajax.i18n;
			if ($btn) $btn.prop('disabled', true).text(i18n.checking || 'Checking…');
			$.post(lmsgb_ajax.ajax_url, { action: 'lmsgb_recent_batches', nonce: lmsgb_ajax.nonce }, function (res) {
				if (!res || !res.success) {
					self.$el.find('.lmsgb-recent-body').text(i18n.recent_failed || '');
					return;
				}
				self.render(res.data, open);
			}, 'json').fail(function () {
				self.$el.find('.lmsgb-recent-body').text(i18n.recent_failed || '');
				if ($btn) $btn.prop('disabled', false).text(i18n.check_status || 'Check status');
			});
		},

		render: function (data, open) {
			var i18n = lmsgb_ajax.i18n, rows = (data && data.rows) || [], h, unfinished = 0;
			if (!rows.length) {
				h = '<p class="lmsgb-recent-empty">' + esc(i18n.recent_empty || '') + '</p>';
			} else {
				h = '<ul class="lmsgb-recent-list">';
				rows.forEach(function (r) {
					if (!r.done || 'unknown' === r.state) unfinished++;
					h += '<li class="lmsgb-recent-row lmsgb-recent-' + esc(r.state) + '" data-batch="' + esc(r.batch_id) + '">' +
						(r.badge ? '<span class="lmsgb-state-pill lmsgb-state-' + esc(r.state) + '">' + esc(r.badge) + '</span> ' : '') +
						'<span class="lmsgb-recent-type">' + esc(r.type_label) + '</span> ' +
						'<span class="lmsgb-recent-when">' + esc(r.created) + '</span> — ' +
						'<span class="lmsgb-recent-label">' + esc(r.label) + '</span>';
					if (r.errors && r.errors.length) {
						// rev20: failure details behind a labelled disclosure (keyboard: Enter/Space).
						// rev37 (A4): the list may also hold updated items whose History record is
						// incomplete: then the toggle reads "Show details", and the "first N of M"
						// count covers failed items only.
						var nFailed = ABSE.failedOnly(r.errors).length;
						var more = r.failed > nFailed ? ' ' + fmt(i18n.first_of_failed || '(first %1$d of %2$d)', nFailed, r.failed) : '';
						var toggle = nFailed < r.errors.length ? (i18n.show_details || 'Show details') : (i18n.show_not_updated || 'Show items not updated');
						h += '<details class="lmsgb-recent-errors"><summary>' + esc(toggle + more) + '</summary>' + ABSE.errorListHtml(r.errors) + '</details>';
					}
					h += ' <button type="button" class="button button-small lmsgb-check-status">' + esc(i18n.check_status || 'Check status') + '</button>';
					h += batchLinks(r.batch_id, { undo: false, failed: true, check: true, recent: true });
					h += '</li>';
				});
				h += '</ul>';
			}
			this.$el.find('.lmsgb-recent-body').html(h);
			this.$el.find('.lmsgb-recent-count').text(rows.length ? '(' + rows.length + ')' : '');
			if (open || unfinished) {
				this.$el.prop('open', true);
			}
		}
	};

	// Accessible text-input dialog (rev18; replaces window.prompt for template
	// names). Uses the shared modal layer: role=dialog, focus trap, Escape =
	// Cancel, focus returns to the trigger. onSubmit(value) runs only for a
	// non-empty trimmed value; Cancel/Escape never calls it.
	window.lmsgbPrompt = function (opts, onSubmit) {
		opts = opts || {};
		var $modal = $('#lmsgb-prompt-modal');
		if (!$modal.length) {
			$('body').append(
				'<div id="lmsgb-prompt-modal" class="lmsgb-modal-overlay" style="display:none;">' +
				'<form class="lmsgb-modal-box lmsgb-prompt-box" novalidate>' +
				'<div class="lmsgb-modal-header"><h3 id="lmsgb-prompt-title"></h3></div>' +
				'<div class="lmsgb-modal-body">' +
				'<label for="lmsgb-prompt-input" id="lmsgb-prompt-label" class="lmsgb-prompt-label"></label>' +
				'<input type="text" id="lmsgb-prompt-input" class="regular-text lmsgb-prompt-input" autocomplete="off" aria-describedby="lmsgb-prompt-hint lmsgb-prompt-error">' +
				'<p id="lmsgb-prompt-hint" class="description"></p>' +
				'<p id="lmsgb-prompt-error" class="lmsgb-prompt-error" role="alert"></p>' +
				'</div>' +
				'<div class="lmsgb-modal-footer">' +
				'<button type="submit" id="lmsgb-prompt-yes" class="button button-primary"></button>' +
				'<button type="button" id="lmsgb-prompt-no" class="button">Cancel</button>' +
				'</div></form></div>'
			);
			$modal = $('#lmsgb-prompt-modal');
		}
		var $in = $('#lmsgb-prompt-input'), $err = $('#lmsgb-prompt-error');
		$('#lmsgb-prompt-title').text(opts.title || 'Enter a name');
		$('#lmsgb-prompt-label').text(opts.label || 'Name');
		$('#lmsgb-prompt-hint').text(opts.hint || '');
		$('#lmsgb-prompt-yes').text(opts.yes || 'Save');
		$in.val(opts.value || '').attr('maxlength', opts.maxlength || 200).removeAttr('aria-invalid');
		$err.text('');
		var trigger = opts.trigger || document.activeElement;
		function close() {
			$modal.hide();
			if (trigger && trigger !== document.body && document.body.contains(trigger)) {
				window.setTimeout(function () { try { trigger.focus(); } catch (e) {} }, 220);
			}
		}
		$modal.find('form').off('submit').on('submit', function (e) {
			e.preventDefault();
			var v = $.trim($in.val());
			if (!v) {
				$err.text(opts.required || 'This field is required.');
				$in.attr('aria-invalid', 'true').trigger('focus');
				return;
			}
			$modal.hide();
			onSubmit(v);
			close();
		});
		$('#lmsgb-prompt-no').off('click').on('click', close);
		$modal.show();
		window.setTimeout(function () { try { $in.trigger('focus'); } catch (e) {} }, 60);
	};

	// Styled confirm modal (replaces native confirm).
	window.lmsgbConfirm = function (message, onConfirm, opts) {
		opts = opts || {};
		var $modal = $('#lmsgb-confirm-modal');
		if (!$modal.length) {
			$('body').append(
				'<div id="lmsgb-confirm-modal" class="lmsgb-modal-overlay" style="display:none;">' +
				'<div class="lmsgb-modal-box" style="width:440px;">' +
				'<div class="lmsgb-modal-header"><h3>Confirm</h3></div>' +
				'<div class="lmsgb-modal-body"><p id="lmsgb-confirm-msg"></p></div>' +
				'<div class="lmsgb-modal-footer">' +
				'<button type="button" id="lmsgb-confirm-yes" class="button button-primary">Yes, continue</button>' +
				'<button type="button" id="lmsgb-confirm-no" class="button">Cancel</button>' +
				'</div></div></div>'
			);
			$modal = $('#lmsgb-confirm-modal');
		}
		$modal.find('.lmsgb-modal-header h3').text(opts.title || 'Confirm');
		$('#lmsgb-confirm-yes').text(opts.yes || 'Yes, continue');
		$('#lmsgb-confirm-no').text(opts.no || 'Cancel');
		$('#lmsgb-confirm-msg').html(message);
		var trigger = opts.trigger || document.activeElement;
		$modal.show();
		if (opts.danger) {
			// rev35d: a destructive action starts on Cancel, so Enter does not run it.
			window.setTimeout(function () { try { $('#lmsgb-confirm-no').trigger('focus'); } catch (e) {} }, 250);
		}
		$('#lmsgb-confirm-yes').off('click').on('click', function () { $modal.hide(); onConfirm(); });
		$('#lmsgb-confirm-no').off('click').on('click', function () {
			$modal.hide();
			// Return focus to what opened the dialog (also after Escape). Runs
			// after the shared accessibility layer's own (debounced) restore.
			if (trigger && trigger !== document.body && document.body.contains(trigger)) {
				window.setTimeout(function () { try { trigger.focus(); } catch (e) {} }, 220);
			}
		});
	};

	// In-page notice dialog (rev32; replaces every browser alert()). One OK button,
	// × and Escape close it; focus returns to what opened it. The message is TEXT
	// unless opts.html is true. opts: title, ok, trigger, html, onClose.
	window.lmsgbAlert = function (message, opts) {
		opts = opts || {};
		var $modal = $('#lmsgb-alert-modal');
		if (!$modal.length) {
			$('body').append(
				'<div id="lmsgb-alert-modal" class="lmsgb-modal-overlay" style="display:none;">' +
				'<div class="lmsgb-modal-box" style="width:420px;">' +
				'<div class="lmsgb-modal-header"><h3 id="lmsgb-alert-title"></h3>' +
				'<button type="button" class="lmsgb-modal-close" id="lmsgb-alert-x" aria-label="Close">&times;</button></div>' +
				'<div class="lmsgb-modal-body"><p id="lmsgb-alert-msg"></p></div>' +
				'<div class="lmsgb-modal-footer"><button type="button" id="lmsgb-alert-ok" class="button button-primary"></button></div>' +
				'</div></div>'
			);
			$modal = $('#lmsgb-alert-modal');
		}
		$('#lmsgb-alert-title').text(opts.title || 'Notice');
		$('#lmsgb-alert-ok').text(opts.ok || 'OK');
		if (opts.html) { $('#lmsgb-alert-msg').html(message); } else { $('#lmsgb-alert-msg').text(message); }
		var trigger = opts.trigger || document.activeElement;
		var close = function () {
			$modal.hide();
			if (trigger && trigger !== document.body && document.body.contains(trigger)) {
				window.setTimeout(function () { try { trigger.focus(); } catch (e) {} }, 220);
			}
			if (typeof opts.onClose === 'function') { opts.onClose(); }
		};
		$('#lmsgb-alert-ok, #lmsgb-alert-x').off('click').on('click', close);
		$modal.show();
		window.setTimeout(function () { try { $('#lmsgb-alert-ok').trigger('focus'); } catch (e) {} }, 60);
	};

	// 1.1.0: a shared way for plugins to show a message in the editor's
	// response area (used by plugins that add batch links).
	window.lmsgbShowMessage = function (type, html) { ABSE.showMessage(type, html); };
	// 1.1.0: the bulk editor object and text helpers, for plugins that add
	// their own editor controls (bound after init).
	window.lmsgbEditor = ABSE;
	window.lmsgbEsc = esc;
	window.lmsgbFmt = fmt;

	// Category / prefix filter (#6).
	$(document).on('change', '#lmsgb-course-cat-filter', function () {
		var val = $(this).val();
		// rev37 (B1 follow-up): Select All follows the rows the filter now shows.
		var resync = function () { if (ABSE.$selectAll && ABSE.$courseItems) ABSE.syncSelectAll(); };
		if (!val) { $('.lmsgb-course-item').show(); resync(); return; }

		var parts = val.split(':');
		var type = parts[0];  // 'cat' or 'pfx'
		var match = parts[1];

		$('.lmsgb-course-item').each(function () {
			if (type === 'cat') {
				// rev37 (B1): read as strings; .data() turns a numeric slug ("2025") into a number (no split) and crashed the loop.
				var cats = String($(this).attr('data-cats') || '').split(',');
				$(this).toggle(cats.indexOf(match) !== -1);
			} else if (type === 'pfx') {
				$(this).toggle(String($(this).attr('data-prefix') || '') === match);
			}
		});
		resync();
	});

	// Carry selection across tabs (#8).
	$(document).on('change', '.lmsgb-course-checkbox', function () {
		var ids = [];
		$('.lmsgb-course-checkbox:checked').each(function () { ids.push($(this).val()); });
		try { sessionStorage.setItem('lmsgb_selected_courses', JSON.stringify(ids)); } catch (e) {}
	});

	// First-run hint (#12).
	if ($('#lmsgb-bulk-form').length && !document.cookie.match('lmsgb_hint_dismissed')) {
		var hint = '<div class="lmsgb-first-hint" id="lmsgb-first-hint">' +
			'<span class="dashicons dashicons-lightbulb"></span> ' +
			'<strong>How it works:</strong> Tick a setting\'s checkbox to include it, choose your courses, then ' + (lmsgb_ajax.confirm_before_apply ? 'Preview & Apply. ' : 'Apply (changes are applied at once — preview is off in Settings). ') +
			'<a href="#" id="lmsgb-dismiss-hint">Got it</a></div>';
		$('#lmsgb-response').after(hint);
	}
	$(document).on('click', '#lmsgb-dismiss-hint', function (e) {
		e.preventDefault();
		$('#lmsgb-first-hint').slideUp(200);
		document.cookie = 'lmsgb_hint_dismissed=1;path=/;max-age=31536000';
	});

	// Template preview (#18).
	$(document).on('change', '#lmsgb-tpl-select', function () {
		var slug = $(this).val();
		// rev35h: templates saved by another user cannot be deleted here.
		var ro = $(this).find('option:selected').attr('data-can-change') === '0';
		$('#lmsgb-tpl-delete').prop('disabled', ro).attr('title', ro ? 'Saved by another user — only they or an administrator can delete it.' : null);
		var $tip = $('#lmsgb-tpl-preview-tip');
		if (!$tip.length) { $tip = $('<span id="lmsgb-tpl-preview-tip" class="lmsgb-tpl-tip"></span>'); $(this).after($tip); }
		if (!slug) { $tip.hide(); return; }
		$.post(lmsgb_ajax.ajax_url, { action: 'lmsgb_load_template', nonce: lmsgb_ajax.nonce, template_slug: slug }, function (res) {
			if (!res.success) { $tip.hide(); return; }
			// rev35h: setting names as the editor shows them, not stored keys.
			var label = function (k) {
				var $l = $('input.lmsgb-enable-checkbox[value="' + String(k).replace(/["\\]/g, '') + '"]').closest('tr').find('.lmsgb-label-col label').first();
				var t = $l.length ? $.trim($l.clone().children().remove().end().text()) : '';
				return t || k;
			};
			var names = $.map(res.data.fields.slice(0, 5), label).join(', ');
			if (res.data.fields.length > 5) names += ' +' + (res.data.fields.length - 5) + ' more';
			$tip.text(names).show();
		}, 'json');
	});

	$(document).ready(function () {
		ABSE.init();

		// Restore course selection from previous tab (#8).
		try {
			var saved = sessionStorage.getItem('lmsgb_selected_courses');
			if (saved && $('#lmsgb-bulk-form').length) {
				var ids = JSON.parse(saved);
				if (ids.length && !$('.lmsgb-course-checkbox:checked').length) {
					// Only courses listed on this page (i.e. ones this user may
					// use here) are restored, and the carry-over is announced.
					var carried = 0, $last = null;
					ids.forEach(function (id) {
						var $c = $('.lmsgb-course-checkbox[value="' + parseInt(id, 10) + '"]');
						if ($c.length) { $c.prop('checked', true); carried++; $last = $c; }
					});
					ABSE.updateSelectedCount();
					ABSE.syncSelectAll();
					// Let the editor refresh what depends on the course scope
					// (e.g. the lesson/topic/quiz item list).
					if ($last) { $last.trigger('change'); }
					if (carried) {
						var i18n = lmsgb_ajax.i18n;
						var note = String(carried === 1 ? i18n.scope_carried_one : i18n.scope_carried_many).replace('%d', carried);
						$('#lmsgb-bulk-form').prepend(
							'<div id="lmsgb-scope-note" class="lmsgb-scope-note" role="status">' + esc(note) +
							' <a href="#" id="lmsgb-scope-clear">' + esc(i18n.clear_selection || 'Clear selection') + '</a></div>'
						);
					}
				}
			}
		} catch (e) {}

		RecentOps.init();
	});

	// rev18: once the user changes the course selection, the "preselected from
	// the previous editor" note no longer describes it.
	$(document).on('change', '.lmsgb-course-checkbox, #lmsgb-select-all-courses', function (e) {
		if (e.originalEvent) $('#lmsgb-scope-note').remove();
	});

	// Clear a carried-over course selection.
	$(document).on('click', '#lmsgb-scope-clear', function (e) {
		e.preventDefault();
		$('.lmsgb-course-checkbox:checked').prop('checked', false);
		try { sessionStorage.setItem('lmsgb_selected_courses', '[]'); } catch (err) {}
		ABSE.updateSelectedCount();
		ABSE.syncSelectAll();
		$('.lmsgb-course-checkbox').first().trigger('change');
		$('#lmsgb-scope-note').remove();
	});

	// "Check status" after a stall, a lost response or an unconfirmed state.
	$(document).on('click', '#lmsgb-response .lmsgb-check-status', function (e) {
		e.preventDefault();
		ABSE.checkStatus($(this));
	});

	// Unapplied choices on an editor (enabled fields, values, item picks) are
	// never silently discarded by the LMS Gearbox tool/editor tabs. The course
	// scope is carried over separately, so course ticks do not count.
	$(document).on('change input', '#lmsgb-bulk-form :input', function () {
		var $t = $(this);
		if ($t.is('.lmsgb-course-checkbox, #lmsgb-select-all-courses, #lmsgb-course-search') || $t.closest('.lmsgb-course-panel').length) return;
		ABSE.dirty = true;
	});
	$(document).on('click', '.lmsgb-tabs a, .lmsgb-subtabs a', function (e) {
		if (!ABSE.dirty || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || (e.button && e.button !== 0)) return;
		// rev31: only a link to THIS editor page is "staying". The main "Course &
		// Content Editors" tab is marked current on every editor but opens the
		// Courses editor, so from Lessons/Topics/Quizzes it leaves the page too.
		var here = (location.search.match(/[?&]page=([^&#]+)/) || [])[1];
		var there = (this.search.match(/[?&]page=([^&#]+)/) || [])[1];
		if (this.pathname === location.pathname && here && here === there) return;
		e.preventDefault();
		var href = this.href, i18n = lmsgb_ajax.i18n;
		window.lmsgbConfirm(esc(i18n.leave_msg), function () {
			ABSE.dirty = false;
			window.location.href = href;
		}, { title: i18n.leave_title, yes: i18n.leave_yes, no: i18n.leave_no, trigger: this });
	});

})(jQuery);

/* =====================================================================
 * LMS Gearbox — Shared Accessibility (ARIA) Layer
 * Additive, shared, idempotent. Applied at runtime so it also covers
 * add-on pages and AJAX-rendered content. Every wiring pass is guarded
 * with data-a11y markers so re-running on DOM mutations is safe.
 * ===================================================================== */
( function () {
	'use strict';

	var announcer = null;
	var sectionSeq = 0;
	var modalSeq = 0;
	var lastTrigger = null;

	/* ---------- Screen-reader announcer ---------- */
	function ensureAnnouncer() {
		if ( announcer && document.body && document.body.contains( announcer ) ) { return announcer; }
		announcer = document.getElementById( 'lmsgb-a11y-announcer' );
		if ( ! announcer && document.body ) {
			announcer = document.createElement( 'div' );
			announcer.id = 'lmsgb-a11y-announcer';
			announcer.className = 'lmsgb-visually-hidden';
			announcer.setAttribute( 'role', 'status' );
			announcer.setAttribute( 'aria-live', 'polite' );
			announcer.setAttribute( 'aria-atomic', 'true' );
			document.body.appendChild( announcer );
		}
		return announcer;
	}

	window.lmsgbAnnounce = function ( msg ) {
		var el = ensureAnnouncer();
		if ( ! el ) { return; }
		var text = String( msg == null ? '' : msg ).replace( /<[^>]*>/g, ' ' ).replace( /\s+/g, ' ' ).trim();
		if ( ! text ) { return; }
		// Clear first so identical messages re-announce.
		el.textContent = '';
		window.setTimeout( function () { el.textContent = text; }, 30 );
	};

	/* ---------- Skip link + landmarks ---------- */
	function wireLandmarks() {
		var wraps = document.querySelectorAll( '.lmsgb-wrap' );
		Array.prototype.forEach.call( wraps, function ( wrap ) {
			if ( wrap.getAttribute( 'data-a11y-landmarks' ) ) { return; }
			wrap.setAttribute( 'data-a11y-landmarks', '1' );

			var main = wrap.querySelector( '.lmsgb-layout-main' );
			if ( main ) {
				if ( ! main.id ) { main.id = 'lmsgb-main-content'; }
				main.setAttribute( 'role', 'region' );
				if ( ! main.getAttribute( 'aria-label' ) ) {
					main.setAttribute( 'aria-label', 'LMS Gearbox main content' );
				}
				main.setAttribute( 'tabindex', '-1' );

				var skip = document.createElement( 'a' );
				skip.className = 'lmsgb-skip-link';
				skip.href = '#' + main.id;
				skip.textContent = 'Skip to main content';
				skip.addEventListener( 'click', function () {
					window.setTimeout( function () { try { main.focus(); } catch ( e ) {} }, 10 );
				} );
				wrap.insertBefore( skip, wrap.firstChild );
			}
		} );

		Array.prototype.forEach.call( document.querySelectorAll( '.lmsgb-tabs' ), function ( nav ) {
			if ( ! nav.getAttribute( 'data-a11y' ) ) {
				nav.setAttribute( 'data-a11y', '1' );
				nav.setAttribute( 'role', 'navigation' );
				nav.setAttribute( 'aria-label', 'LMS Gearbox sections' );
			}
			Array.prototype.forEach.call( nav.querySelectorAll( '.lmsgb-tab' ), function ( t ) {
				if ( t.classList.contains( 'lmsgb-tab-active' ) ) {
					t.setAttribute( 'aria-current', 'page' );
				} else {
					t.removeAttribute( 'aria-current' );
				}
			} );
		} );
	}

	/* ---------- Collapsible section headers as keyboard buttons ---------- */
	function sectionCollapsed( h ) {
		var body = h.parentElement ? h.parentElement.querySelector( '.lmsgb-section-body' ) : null;
		if ( h.classList.contains( 'collapsed' ) ) { return true; }
		if ( h.parentElement && h.parentElement.classList.contains( 'collapsed' ) ) { return true; }
		if ( body && body.offsetParent === null && body.style.display === 'none' ) { return true; }
		if ( body && ! ( body.offsetWidth || body.offsetHeight || body.getClientRects().length ) ) { return true; }
		return false;
	}

	function wireSections() {
		Array.prototype.forEach.call( document.querySelectorAll( '.lmsgb-section-title' ), function ( h ) {
			var body = h.parentElement ? h.parentElement.querySelector( '.lmsgb-section-body' ) : null;
			if ( ! h.getAttribute( 'data-a11y' ) ) {
				h.setAttribute( 'data-a11y', '1' );
				h.setAttribute( 'role', 'button' );
				h.setAttribute( 'tabindex', '0' );
				if ( body ) {
					if ( ! body.id ) { body.id = 'lmsgb-a11y-sec-' + ( ++sectionSeq ); }
					h.setAttribute( 'aria-controls', body.id );
				}
				h.addEventListener( 'keydown', function ( e ) {
					if ( e.key === 'Enter' || e.key === ' ' || e.key === 'Spacebar' ) {
						e.preventDefault();
						h.click();
					}
				} );
			}
			h.setAttribute( 'aria-expanded', sectionCollapsed( h ) ? 'false' : 'true' );
		} );
	}

	/* ---------- Toggle switches ---------- */
	function wireSwitches() {
		var sel = '.lmsgb-switch input[type="checkbox"], .lmsgb-switch-wrap input[type="checkbox"], .sa-toggle input[type="checkbox"]';
		Array.prototype.forEach.call( document.querySelectorAll( sel ), function ( input ) {
			if ( ! input.getAttribute( 'data-a11y' ) ) {
				input.setAttribute( 'data-a11y', '1' );
				input.setAttribute( 'role', 'switch' );
				input.addEventListener( 'change', function () {
					input.setAttribute( 'aria-checked', input.checked ? 'true' : 'false' );
				} );
			}
			input.setAttribute( 'aria-checked', input.checked ? 'true' : 'false' );
		} );
	}

	/* ---------- Form / control names ---------- */
	function wireFormNames() {
		var list = document.getElementById( 'lmsgb-course-list' );
		if ( list && ! list.getAttribute( 'data-a11y' ) ) {
			list.setAttribute( 'data-a11y', '1' );
			// rev32 (F-08): keep the list semantics (role=group orphaned the <li> items).
			if ( ! list.getAttribute( 'aria-label' ) ) { list.setAttribute( 'aria-label', 'Course selection' ); }
		}
		var search = document.getElementById( 'lmsgb-course-search' );
		if ( search && ! search.getAttribute( 'aria-label' ) ) { search.setAttribute( 'aria-label', 'Search courses' ); }
		var cat = document.getElementById( 'lmsgb-category-filter' );
		if ( cat && ! cat.getAttribute( 'aria-label' ) ) { cat.setAttribute( 'aria-label', 'Filter courses by category' ); }

		Array.prototype.forEach.call( document.querySelectorAll( '.lmsgb-enable-checkbox' ), function ( cb ) {
			if ( cb.getAttribute( 'data-a11y' ) ) { return; }
			cb.setAttribute( 'data-a11y', '1' );
			var row   = cb.closest ? cb.closest( 'tr' ) : null;
			var label = row ? row.querySelector( '.lmsgb-label-col label' ) : null;
			var txt   = label ? label.textContent.replace( /\s+/g, ' ' ).replace( /\?\s*$/, '' ).trim() : '';
			if ( txt ) { cb.setAttribute( 'aria-label', 'Include setting: ' + txt ); }
		} );

		Array.prototype.forEach.call( document.querySelectorAll( '.lmsgb-modal-close' ), function ( btn ) {
			if ( ! btn.getAttribute( 'aria-label' ) ) { btn.setAttribute( 'aria-label', 'Close' ); }
		} );

		var sticky = document.getElementById( 'lmsgb-sticky-bar' );
		if ( sticky && ! sticky.getAttribute( 'data-a11y' ) ) {
			sticky.setAttribute( 'data-a11y', '1' );
			sticky.setAttribute( 'role', 'region' );
			if ( ! sticky.getAttribute( 'aria-label' ) ) { sticky.setAttribute( 'aria-label', 'Apply settings bar' ); }
		}
	}

	/* ---------- Table semantics ---------- */
	function wireTables() {
		Array.prototype.forEach.call( document.querySelectorAll( '.lmsgb-wrap table' ), function ( tbl ) {
			if ( tbl.getAttribute( 'data-a11y' ) ) { return; }
			tbl.setAttribute( 'data-a11y', '1' );
			Array.prototype.forEach.call( tbl.querySelectorAll( 'thead th' ), function ( th ) {
				if ( ! th.getAttribute( 'scope' ) ) { th.setAttribute( 'scope', 'col' ); }
			} );
			Array.prototype.forEach.call( tbl.querySelectorAll( 'tbody th' ), function ( th ) {
				if ( ! th.getAttribute( 'scope' ) ) { th.setAttribute( 'scope', 'row' ); }
			} );
		} );
	}

	/* ---------- Live regions ---------- */
	function wireLiveRegions() {
		var resp = document.getElementById( 'lmsgb-response' );
		if ( resp && ! resp.getAttribute( 'data-a11y' ) ) {
			resp.setAttribute( 'data-a11y', '1' );
			resp.setAttribute( 'aria-live', 'polite' );
			resp.setAttribute( 'aria-atomic', 'true' );
		}
	}

	/* ---------- Universal modal accessibility ---------- */
	function isVisible( el ) {
		return !! ( el.offsetWidth || el.offsetHeight || el.getClientRects().length );
	}

	function focusables( root ) {
		var nodes = root.querySelectorAll( 'a[href], button, input, select, textarea, [tabindex]:not([tabindex="-1"])' );
		return Array.prototype.filter.call( nodes, function ( el ) {
			return ! el.disabled && isVisible( el );
		} );
	}

	function activeModal() {
		var found = null;
		Array.prototype.forEach.call( document.querySelectorAll( '.lmsgb-modal-overlay' ), function ( ov ) {
			if ( isVisible( ov ) ) { found = ov; }
		} );
		return found;
	}

	function dressModal( ov ) {
		if ( ov.getAttribute( 'data-a11y-dialog' ) ) { return; }
		ov.setAttribute( 'data-a11y-dialog', '1' );
		var box = ov.querySelector( '.lmsgb-modal-box' ) || ov;
		box.setAttribute( 'role', 'dialog' );
		box.setAttribute( 'aria-modal', 'true' );
		var heading = ov.querySelector( '.lmsgb-modal-header h1, .lmsgb-modal-header h2, .lmsgb-modal-header h3, .lmsgb-modal-header h4' );
		if ( heading ) {
			if ( ! heading.id ) { heading.id = 'lmsgb-a11y-dlg-' + ( ++modalSeq ); }
			box.setAttribute( 'aria-labelledby', heading.id );
		}
		if ( ! box.getAttribute( 'tabindex' ) ) { box.setAttribute( 'tabindex', '-1' ); }
	}

	function onModalShown( ov ) {
		dressModal( ov );
		if ( ov.getAttribute( 'data-a11y-open' ) === '1' ) { return; }
		ov.setAttribute( 'data-a11y-open', '1' );
		if ( document.activeElement && document.activeElement !== document.body && ! ov.contains( document.activeElement ) ) {
			lastTrigger = document.activeElement;
		}
		var f = focusables( ov );
		var target = f.length ? f[ 0 ] : ( ov.querySelector( '.lmsgb-modal-box' ) || ov );
		window.setTimeout( function () { try { target.focus(); } catch ( e ) {} }, 30 );
	}

	function onModalHidden( ov ) {
		if ( ov.getAttribute( 'data-a11y-open' ) !== '1' ) { return; }
		ov.setAttribute( 'data-a11y-open', '0' );
		if ( lastTrigger && document.body.contains( lastTrigger ) ) {
			window.setTimeout( function () { try { lastTrigger.focus(); } catch ( e ) {} }, 30 );
		}
	}

	function scanModals() {
		Array.prototype.forEach.call( document.querySelectorAll( '.lmsgb-modal-overlay' ), function ( ov ) {
			if ( isVisible( ov ) ) { onModalShown( ov ); } else { onModalHidden( ov ); }
		} );
	}

	document.addEventListener( 'keydown', function ( e ) {
		var ov = activeModal();
		if ( ! ov ) { return; }

		if ( e.key === 'Escape' || e.key === 'Esc' ) {
			e.preventDefault();
			var closer = ov.querySelector( '.lmsgb-modal-close' )
				|| ov.querySelector( '.lmsgb-modal-footer .button:not(.button-primary)' );
			if ( closer ) { closer.click(); } else { ov.style.display = 'none'; onModalHidden( ov ); }
			return;
		}

		if ( e.key === 'Tab' ) {
			var f = focusables( ov );
			if ( ! f.length ) { e.preventDefault(); return; }
			var first = f[ 0 ];
			var last  = f[ f.length - 1 ];
			if ( e.shiftKey && ( document.activeElement === first || ! ov.contains( document.activeElement ) ) ) {
				e.preventDefault();
				last.focus();
			} else if ( ! e.shiftKey && ( document.activeElement === last || ! ov.contains( document.activeElement ) ) ) {
				e.preventDefault();
				first.focus();
			}
		}
	}, true );

	/* ---------- Run + observe ---------- */
	function runPasses() {
		wireLandmarks();
		wireSections();
		wireSwitches();
		wireFormNames();
		wireTables();
		wireLiveRegions();
		scanModals();
	}

	function watch() {
		if ( ! window.MutationObserver || ! document.body ) { return; }
		var pending = null;
		var obs = new MutationObserver( function ( muts ) {
			muts.forEach( function ( m ) {
				Array.prototype.forEach.call( m.addedNodes || [], function ( n ) {
					if ( n && n.nodeType === 1 && n.classList
						&& ( n.classList.contains( 'lmsgb-success' ) || n.classList.contains( 'lmsgb-error' ) ) ) {
						window.lmsgbAnnounce( n.textContent );
					}
				} );
			} );
			if ( pending ) { return; }
			pending = window.setTimeout( function () {
				pending = null;
				runPasses();
			}, 120 );
		} );
		obs.observe( document.body, { childList: true, subtree: true, attributes: true, attributeFilter: [ 'style', 'class' ] } );
	}

	function init() {
		runPasses();
		watch();
		// Keep aria-expanded in sync after header clicks (incl. Expand/Collapse All).
		document.addEventListener( 'click', function ( e ) {
			var t = e.target && e.target.closest ? e.target.closest( '.lmsgb-section-title, #lmsgb-expand-all, #lmsgb-collapse-all' ) : null;
			if ( t ) { window.setTimeout( wireSections, 60 ); }
		}, true );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
