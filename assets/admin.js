/* Landed admin – supplier product picker (tick products, search, filter; sends one JSON field) */
(function () {
	'use strict';
	var form = document.querySelector('[data-landed-picker]');
	if (!form) { return; }
	var rows   = Array.prototype.slice.call(form.querySelectorAll('tr[data-pid]'));
	var search = form.querySelector('[data-picker-search]');
	var cat    = form.querySelector('[data-picker-cat]');
	var show   = form.querySelector('[data-picker-show]');
	var all    = form.querySelector('[data-picker-all]');
	var count  = form.querySelector('[data-picker-count]');

	function ticked(tr) { return tr.querySelector('[data-picker-row]').checked; }
	function visible() { return rows.filter(function (tr) { return tr.style.display !== 'none'; }); }

	function filter() {
		var q = (search.value || '').toLowerCase().trim();
		var c = cat.value;
		var s = show.value;
		rows.forEach(function (tr) {
			var ok = true;
			if (q && tr.getAttribute('data-text').indexOf(q) === -1) { ok = false; }
			if (ok && c && (',' + tr.getAttribute('data-cats') + ',').indexOf(',' + c + ',') === -1) { ok = false; }
			if (ok && s === 'this' && !ticked(tr)) { ok = false; }
			if (ok && s === 'none' && tr.getAttribute('data-sup') !== 'none') { ok = false; }
			tr.style.display = ok ? '' : 'none';
		});
		syncAll();
	}
	function syncAll() {
		var v = visible();
		all.checked = v.length > 0 && v.every(ticked);
		count.textContent = rows.filter(ticked).length;
	}
	search.addEventListener('input', filter);
	cat.addEventListener('change', filter);
	show.addEventListener('change', filter);
	all.addEventListener('change', function () {
		visible().forEach(function (tr) { tr.querySelector('[data-picker-row]').checked = all.checked; });
		syncAll();
	});
	form.addEventListener('change', function (e) {
		if (e.target && e.target.hasAttribute('data-picker-row')) { syncAll(); }
	});
	// Typing a price ticks the product.
	form.addEventListener('input', function (e) {
		if (e.target && e.target.hasAttribute('data-picker-cost') && e.target.value !== '') {
			e.target.closest('tr').querySelector('[data-picker-row]').checked = true;
			syncAll();
		}
	});
	if (show.value) { filter(); }
	form.addEventListener('submit', function () {
		var data = { shown: [], linked: [], cost: {} };
		rows.forEach(function (tr) {
			var id = parseInt(tr.getAttribute('data-pid'), 10);
			data.shown.push(id);
			if (ticked(tr)) {
				data.linked.push(id);
				var c = tr.querySelector('[data-picker-cost]').value;
				if (c !== '') { data.cost[id] = c; }
			}
		});
		form.querySelector('input[name="payload"]').value = JSON.stringify(data);
	});
	syncAll();
})();
