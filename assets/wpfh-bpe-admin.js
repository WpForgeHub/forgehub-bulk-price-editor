(function () {
	'use strict';

	if (typeof window.wpfhBpeData === 'undefined') {
		return;
	}

	var cfg = window.wpfhBpeData;
	var currentPage = 1;

	var els = {
		feedback: document.getElementById('wpfh-bpe-feedback'),
		filterCat: document.getElementById('wpfh-bpe-filter-cat'),
		filterStock: document.getElementById('wpfh-bpe-filter-stock'),
		filterType: document.getElementById('wpfh-bpe-filter-type'),
		filterSearch: document.getElementById('wpfh-bpe-filter-search'),
		includeVars: document.getElementById('wpfh-bpe-include-variations'),
		btnFilter: document.getElementById('wpfh-bpe-btn-filter'),
		regMode: document.getElementById('wpfh-bpe-reg-mode'),
		regVal: document.getElementById('wpfh-bpe-reg-value'),
		saleMode: document.getElementById('wpfh-bpe-sale-mode'),
		saleVal: document.getElementById('wpfh-bpe-sale-value'),
		stockMode: document.getElementById('wpfh-bpe-stock-mode'),
		stockVal: document.getElementById('wpfh-bpe-stock-value'),
		stockStatus: document.getElementById('wpfh-bpe-stock-status'),
		rounding: document.getElementById('wpfh-bpe-rounding'),
		btnPreview: document.getElementById('wpfh-bpe-btn-preview'),
		btnApply: document.getElementById('wpfh-bpe-btn-apply'),
		selectedCount: document.getElementById('wpfh-bpe-selected-count'),
		previewCard: document.getElementById('wpfh-bpe-preview-card'),
		previewSummary: document.getElementById('wpfh-bpe-preview-summary'),
		previewTbody: document.getElementById('wpfh-bpe-preview-tbody'),
		closePreview: document.getElementById('wpfh-bpe-close-preview'),
		selectAll: document.getElementById('wpfh-bpe-select-all'),
		productsTbody: document.getElementById('wpfh-bpe-products-tbody'),
		totalMeta: document.getElementById('wpfh-bpe-total-meta'),
		pagination: document.getElementById('wpfh-bpe-pagination'),
		btnRollback: document.getElementById('wpfh-bpe-btn-rollback'),
		btnSchedule: document.getElementById('wpfh-bpe-btn-schedule'),
		campName: document.getElementById('wpfh-bpe-camp-name'),
		campStart: document.getElementById('wpfh-bpe-camp-start'),
		campEnd: document.getElementById('wpfh-bpe-camp-end')
	};

	function escapeHtml(str) {
		var div = document.createElement('div');
		div.appendChild(document.createTextNode(String(str == null ? '' : str)));
		return div.innerHTML;
	}

	function showFeedback(type, message) {
		if (!els.feedback) {
			return;
		}
		els.feedback.className = 'wpfh-bpe-feedback is-' + type;
		els.feedback.textContent = message;
		els.feedback.hidden = false;
	}

	function postAjax(action, payload) {
		var fd = new FormData();
		fd.append('action', action);
		fd.append('nonce', cfg.nonce);
		Object.keys(payload || {}).forEach(function (key) {
			var val = payload[key];
			if (Array.isArray(val)) {
				val.forEach(function (item) {
					fd.append(key + '[]', item);
				});
			} else if (val !== undefined && val !== null) {
				fd.append(key, val);
			}
		});
		return window.fetch(cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: fd
		}).then(function (res) {
			return res.json();
		});
	}

	function getSelectedIds() {
		var boxes = document.querySelectorAll('.wpfh-bpe-row-check:checked');
		var ids = [];
		boxes.forEach(function (box) {
			ids.push(box.value);
		});
		return ids;
	}

	function updateSelectedCounter() {
		var count = getSelectedIds().length;
		if (els.selectedCount) {
			els.selectedCount.textContent = count + (count === 1 ? ' product selected' : ' products selected');
		}
	}

	function collectRules() {
		return {
			product_ids: getSelectedIds(),
			regular_mode: els.regMode ? els.regMode.value : 'none',
			regular_value: els.regVal && els.regVal.value !== '' ? els.regVal.value : '0',
			sale_mode: els.saleMode ? els.saleMode.value : 'none',
			sale_value: els.saleVal && els.saleVal.value !== '' ? els.saleVal.value : '0',
			stock_mode: els.stockMode ? els.stockMode.value : 'none',
			stock_value: els.stockVal && els.stockVal.value !== '' ? els.stockVal.value : '0',
			stock_status: els.stockStatus ? els.stockStatus.value : '',
			rounding: els.rounding ? els.rounding.value : 'none'
		};
	}

	function formatPrice(val) {
		return val === '' || val === null || val === undefined ? '—' : cfg.currencySymbol + escapeHtml(val);
	}

	function formatDiffCell(oldVal, newVal, isPrice) {
		var oldDisp = isPrice ? formatPrice(oldVal) : (oldVal === '' ? '—' : escapeHtml(oldVal));
		var newDisp = isPrice ? formatPrice(newVal) : (newVal === '' ? '—' : escapeHtml(newVal));
		if (String(oldVal) === String(newVal)) {
			return oldDisp;
		}
		return '<span class="wpfh-bpe-diff-old">' + oldDisp + '</span> &rarr; <span class="wpfh-bpe-diff-new">' + newDisp + '</span>';
	}

	function loadProducts(page) {
		currentPage = page || 1;
		if (els.productsTbody) {
			els.productsTbody.innerHTML = '<tr><td colspan="9">' + escapeHtml(cfg.i18n.loading) + '</td></tr>';
		}

		postAjax('wpfh_bpe_query_products', {
			category: els.filterCat ? els.filterCat.value : '',
			stock_status: els.filterStock ? els.filterStock.value : '',
			product_type: els.filterType ? els.filterType.value : '',
			search: els.filterSearch ? els.filterSearch.value : '',
			include_variations: els.includeVars && els.includeVars.checked ? 1 : 0,
			page: currentPage,
			per_page: cfg.perPage || 50
		}).then(function (json) {
			if (!json || !json.success) {
				showFeedback('error', (json && json.data && json.data.message) || cfg.i18n.requestFailed);
				return;
			}
			renderProducts(json.data);
		}).catch(function () {
			showFeedback('error', cfg.i18n.requestFailed);
		});
	}

	function renderProducts(data) {
		var items = data.items || [];
		if (els.totalMeta) {
			els.totalMeta.textContent = 'Total: ' + data.total + ' (Page ' + data.page + ' / ' + data.total_pages + ')';
		}

		if (els.selectAll) {
			els.selectAll.checked = false;
		}

		if (!items.length) {
			els.productsTbody.innerHTML = '<tr><td colspan="9">' + escapeHtml(cfg.i18n.noProducts) + '</td></tr>';
			updateSelectedCounter();
			return;
		}

		var rowsHtml = items.map(function (item) {
			var rowCls = item.is_variation ? 'wpfh-bpe-row-variation' : '';
			var nameHtml = item.edit_url
				? '<a href="' + escapeHtml(item.edit_url) + '" target="_blank" rel="noopener noreferrer">' + escapeHtml(item.name) + '</a>'
				: escapeHtml(item.name);

			return '<tr class="' + rowCls + '">'
				+ '<th class="check-column"><input type="checkbox" class="wpfh-bpe-row-check" value="' + escapeHtml(item.id) + '" /></th>'
				+ '<td>' + escapeHtml(item.id) + '</td>'
				+ '<td>' + (item.is_variation ? '&#8627; ' : '') + nameHtml + '</td>'
				+ '<td>' + escapeHtml(item.sku || '—') + '</td>'
				+ '<td>' + escapeHtml(item.type) + '</td>'
				+ '<td>' + formatPrice(item.regular_price) + '</td>'
				+ '<td>' + formatPrice(item.sale_price) + '</td>'
				+ '<td>' + (item.stock_qty === '' ? '—' : escapeHtml(item.stock_qty)) + '</td>'
				+ '<td>' + escapeHtml(item.stock_status) + '</td>'
				+ '</tr>';
		}).join('');

		els.productsTbody.innerHTML = rowsHtml;
		updateSelectedCounter();

		if (els.pagination) {
			var nav = '';
			if (data.page > 1) {
				nav += '<button type="button" class="button wpfh-bpe-page-btn" data-page="' + (data.page - 1) + '">&laquo; Prev</button>';
			}
			if (data.page < data.total_pages) {
				nav += '<button type="button" class="button wpfh-bpe-page-btn" data-page="' + (data.page + 1) + '">Next &raquo;</button>';
			}
			els.pagination.innerHTML = nav;
		}
	}

	function runPreview() {
		var rules = collectRules();
		if (!rules.product_ids.length) {
			showFeedback('error', cfg.i18n.selectOne);
			return;
		}

		showFeedback('info', cfg.i18n.previewing);
		postAjax('wpfh_bpe_preview_changes', rules).then(function (json) {
			if (!json || !json.success) {
				showFeedback('error', (json && json.data && json.data.message) || cfg.i18n.requestFailed);
				return;
			}
			var diffs = json.data.diffs || [];
			if (els.previewSummary) {
				els.previewSummary.textContent = json.data.changed_count + ' of ' + json.data.total_checked + ' selected products will be updated.';
			}
			if (!diffs.length) {
				showFeedback('info', cfg.i18n.noChanges);
				return;
			}
			els.previewTbody.innerHTML = diffs.map(function (d) {
				return '<tr>'
					+ '<td>' + escapeHtml(d.name) + ' (#' + escapeHtml(d.id) + ')</td>'
					+ '<td>' + formatDiffCell(d.old_regular, d.new_regular, true) + '</td>'
					+ '<td>' + formatDiffCell(d.old_sale, d.new_sale, true) + '</td>'
					+ '<td>' + formatDiffCell(d.old_qty, d.new_qty, false) + '</td>'
					+ '<td>' + formatDiffCell(d.old_status, d.new_status, false) + '</td>'
					+ '</tr>';
			}).join('');
			els.previewCard.hidden = false;
			showFeedback('success', 'Dry-run preview ready: ' + json.data.changed_count + ' products will change.');
		}).catch(function () {
			showFeedback('error', cfg.i18n.requestFailed);
		});
	}

	function runApply() {
		var rules = collectRules();
		if (!rules.product_ids.length) {
			showFeedback('error', cfg.i18n.selectOne);
			return;
		}

		showFeedback('info', cfg.i18n.applying);
		postAjax('wpfh_bpe_apply_changes', rules).then(function (json) {
			if (!json || !json.success) {
				showFeedback('error', (json && json.data && json.data.message) || cfg.i18n.requestFailed);
				return;
			}
			showFeedback('success', json.data.message);
			if (els.previewCard) {
				els.previewCard.hidden = true;
			}
			loadProducts(currentPage);
		}).catch(function () {
			showFeedback('error', cfg.i18n.requestFailed);
		});
	}

	if (els.btnFilter) {
		els.btnFilter.addEventListener('click', function () {
			loadProducts(1);
		});
	}

	if (els.selectAll) {
		els.selectAll.addEventListener('change', function () {
			var checked = els.selectAll.checked;
			document.querySelectorAll('.wpfh-bpe-row-check').forEach(function (box) {
				box.checked = checked;
			});
			updateSelectedCounter();
		});
	}

	if (els.productsTbody) {
		els.productsTbody.addEventListener('change', function (e) {
			if (e.target && e.target.classList.contains('wpfh-bpe-row-check')) {
				updateSelectedCounter();
			}
		});
	}

	if (els.pagination) {
		els.pagination.addEventListener('click', function (e) {
			if (e.target && e.target.classList.contains('wpfh-bpe-page-btn')) {
				loadProducts(parseInt(e.target.getAttribute('data-page'), 10) || 1);
			}
		});
	}

	if (els.btnPreview) {
		els.btnPreview.addEventListener('click', runPreview);
	}

	if (els.btnApply) {
		els.btnApply.addEventListener('click', runApply);
	}

	if (els.closePreview && els.previewCard) {
		els.closePreview.addEventListener('click', function () {
			els.previewCard.hidden = true;
		});
	}

	if (els.btnRollback) {
		els.btnRollback.addEventListener('click', function () {
			postAjax('wpfh_bpe_rollback_snapshot', {}).then(function (json) {
				if (!json || !json.success) {
					showFeedback('error', (json && json.data && json.data.message) || cfg.i18n.requestFailed);
					return;
				}
				showFeedback('success', json.data.message || cfg.i18n.rollbackDone);
				loadProducts(currentPage);
			}).catch(function () {
				showFeedback('error', cfg.i18n.requestFailed);
			});
		});
	}

	if (els.btnSchedule) {
		els.btnSchedule.addEventListener('click', function () {
			var payload = collectRules();
			payload.name = els.campName ? els.campName.value : '';
			payload.start_at = els.campStart ? els.campStart.value : '';
			payload.end_at = els.campEnd ? els.campEnd.value : '';
			postAjax('wpfh_bpe_schedule_campaign', payload).then(function (json) {
				if (!json || !json.success) {
					showFeedback('error', (json && json.data && json.data.message) || cfg.i18n.requestFailed);
					return;
				}
				showFeedback('success', json.data.message || cfg.i18n.campaignSaved);
				window.location.reload();
			}).catch(function () {
				showFeedback('error', cfg.i18n.requestFailed);
			});
		});
	}

	document.addEventListener('click', function (e) {
		if (e.target && e.target.classList.contains('wpfh-bpe-del-campaign')) {
			var cid = e.target.getAttribute('data-id');
			postAjax('wpfh_bpe_delete_campaign', { campaign_id: cid }).then(function (json) {
				if (json && json.success) {
					showFeedback('success', cfg.i18n.campaignRemoved);
					window.location.reload();
				}
			});
		}
	});

	loadProducts(1);
})();
