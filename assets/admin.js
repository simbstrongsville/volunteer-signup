/* Volunteer Signup admin: shift rows (add / reorder), confirm buttons.
   Plain ES5, no jQuery needed. */
(function () {
	'use strict';

	var rows = document.getElementById('vsu-shift-rows');
	var add = document.getElementById('vsu-add-shift');
	var tpl = document.getElementById('vsu-shift-template');
	var next = document.getElementById('vsu-shift-next');

	if (rows && add && tpl && next) {
		add.addEventListener('click', function () {
			var i = parseInt(next.value, 10) || 0;
			next.value = i + 1;
			var wrap = document.createElement('div');
			wrap.innerHTML = tpl.innerHTML.replace(/__i__/g, String(i));
			var row = wrap.firstElementChild || wrap.firstChild;
			// Start the new shift where the last one ended.
			var ends = rows.querySelectorAll('input[name$="[end]"]');
			if (ends.length && ends[ends.length - 1].value) {
				row.querySelector('input[name$="[start]"]').value = ends[ends.length - 1].value;
			}
			rows.appendChild(row);
			var name = row.querySelector('input[name$="[name]"]');
			if (name) { name.focus(); }
		});

		rows.addEventListener('click', function (e) {
			var btn = e.target.closest ? e.target.closest('.vsu-move') : null;
			if (!btn) { return; }
			var row = btn.closest('.vsu-shift-row');
			if (btn.getAttribute('data-dir') === '-1' && row.previousElementSibling) {
				rows.insertBefore(row, row.previousElementSibling);
			} else if (btn.getAttribute('data-dir') === '1' && row.nextElementSibling) {
				rows.insertBefore(row.nextElementSibling, row);
			}
		});

		rows.addEventListener('change', function (e) {
			if (e.target.name && /\[remove\]$/.test(e.target.name)) {
				e.target.closest('.vsu-shift-row').classList.toggle('vsu-removing', e.target.checked);
			}
		});
	}

	// <button data-vsu-confirm="Are you sure?">
	document.addEventListener('click', function (e) {
		var el = e.target.closest ? e.target.closest('[data-vsu-confirm]') : null;
		if (el && !window.confirm(el.getAttribute('data-vsu-confirm'))) {
			e.preventDefault();
		}
	});

	// Roster: filter by name.
	var filter = document.getElementById('vsu-roster-filter');
	if (filter) {
		filter.addEventListener('input', function () {
			var q = filter.value.toLowerCase();
			var trs = document.querySelectorAll('.vsu-roster tbody tr[data-name]');
			for (var i = 0; i < trs.length; i++) {
				trs[i].style.display = trs[i].getAttribute('data-name').indexOf(q) === -1 ? 'none' : '';
			}
		});
	}
})();
