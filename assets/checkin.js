/* Phone / tablet check-in (see includes/checkin.php). Plain ES5. */
(function () {
	'use strict';
	var C = window.VSU_CI, data = C.data, t = C.i18n;
	var list = document.getElementById('ci-list');
	var search = document.getElementById('ci-search');
	var count = document.getElementById('ci-count');
	var toast = document.getElementById('ci-toast');
	var busy = {}, toastTimer = null;

	function fmt(s) {
		var args = Array.prototype.slice.call(arguments, 1), i = 0;
		return s.replace(/%(\d\$)?[sd]/g, function (m, pos) {
			return String(pos ? args[parseInt(pos, 10) - 1] : args[i++]);
		});
	}
	function el(tag, cls, text) {
		var e = document.createElement(tag);
		if (cls) { e.className = cls; }
		if (text !== undefined) { e.textContent = text; }
		return e;
	}
	function say(msg, bad) {
		toast.textContent = msg;
		toast.className = 'ci-toast ci-show' + (bad ? ' ci-bad' : '');
		clearTimeout(toastTimer);
		toastTimer = setTimeout(function () { toast.className = 'ci-toast'; }, 3500);
	}

	function post(action, params, done) {
		var body = 'action=' + action + '&nonce=' + encodeURIComponent(C.nonce) + '&event=' + data.event.id;
		for (var k in params) {
			if (params.hasOwnProperty(k)) { body += '&' + k + '=' + encodeURIComponent(params[k]); }
		}
		var x = new XMLHttpRequest();
		x.open('POST', C.ajax, true);
		x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
		x.timeout = 15000;
		x.onload = function () {
			var r = null;
			try { r = JSON.parse(x.responseText); } catch (e) {}
			if (r && r.success) { done(null, r.data); } else { done((r && r.data && r.data.message) || t.offline); }
		};
		x.onerror = x.ontimeout = function () { done(t.offline); };
		x.send(body);
	}

	function render() {
		var q = (search.value || '').toLowerCase().replace(/^\s+|\s+$/g, '');
		var future = data.event.when === 'upcoming', spots = 0;
		for (var n = 0; n < data.shifts.length; n++) { spots += data.shifts[n].spots; }
		count.textContent = future ? fmt(t.filled, data.total, spots) : fmt(t.of, data['in'], data.total);
		list.innerHTML = '';
		var shown = 0;
		for (var i = 0; i < data.shifts.length; i++) {
			var sh = data.shifts[i], inCount = 0, conf = 0;
			var sec = el('section', 'ci-shift');
			var head = el('h2', 'ci-shift-head');
			head.appendChild(el('span', 'ci-shift-name', sh.name));
			head.appendChild(el('span', 'ci-shift-time', sh.time));
			var tally = el('span', 'ci-shift-tally');
			head.appendChild(tally);
			sec.appendChild(head);
			var ul = el('ul', 'ci-people');
			for (var j = 0; j < sh.people.length; j++) {
				var p = sh.people[j];
				if (p.checked) { inCount += p.spots || 1; }
				if (p.confirmed || p.checked) { conf += p.spots || 1; }
				if (q && p.name.toLowerCase().indexOf(q) === -1) { continue; }
				shown++;
				ul.appendChild(row(p, sh));
			}
			tally.textContent = future ? fmt(t.filled, conf, sh.spots) : inCount + '/' + conf;
			if (!sh.people.length && !q) {
				ul.appendChild(el('li', 'ci-none', t.none));
			}
			if (ul.childNodes.length) {
				sec.appendChild(ul);
				list.appendChild(sec);
			}
		}
		if (q && !shown) { list.appendChild(el('p', 'ci-empty', t.nomatch)); }
	}

	function row(p, sh) {
		var li = el('li', 'ci-person' + (p.checked ? ' ci-in' : '') + (busy[p.id] ? ' ci-busy' : '') + (!p.confirmed ? ' ci-unconf' : ''));
		var future = data.event.when === 'upcoming'; // Only a list until the day itself.
		var b = el(future ? 'div' : 'button', 'ci-tap');
		if (!future) {
			b.type = 'button';
			b.setAttribute('aria-pressed', p.checked ? 'true' : 'false');
			b.appendChild(el('span', 'ci-check', p.checked ? '✓' : ''));
		}
		var who = el('span', 'ci-who');
		var nm = el('span', 'ci-name', p.name);
		if (p.spots > 1) { nm.appendChild(el('span', 'ci-x', ' ×' + p.spots)); }
		who.appendChild(nm);
		if (p.comment) { who.appendChild(el('span', 'ci-comment', p.comment)); }
		var sub = p.checked ? p.at : (sh.over ? t.noshow : t.tapin);
		if (future) { sub = p.confirmed ? t.signedup : t.unconf; }
		else if (!p.confirmed && !p.checked) { sub += ' · ' + t.unconf; }
		who.appendChild(el('span', 'ci-sub' + (!p.checked && sh.over ? ' ci-late' : ''), sub));
		b.appendChild(who);
		if (!future) { b.addEventListener('click', function () { toggle(p); }); }
		li.appendChild(b);
		if (p.phone) {
			var a = el('a', 'ci-call', '☎');
			a.href = 'tel:' + p.phone.replace(/[^0-9+]/g, '');
			a.setAttribute('aria-label', p.phone);
			li.appendChild(a);
		}
		return li;
	}

	function toggle(p) {
		if (busy[p.id]) { return; }
		var on = !p.checked;
		if (!on && !window.confirm(fmt(t.undo, p.name))) { return; }
		// Someone looking through old events shouldn't check people in by accident.
		if (on && data.event.when === 'past' && !window.confirm(fmt(t.late, p.name))) { return; }
		busy[p.id] = true;
		p.checked = on; // Show it at once; the answer corrects it if needed.
		p.at = on ? new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }) : '';
		data['in'] += (on ? 1 : -1) * (p.spots || 1);
		render();
		post('vsu_ci_toggle', { signup: p.id, on: on ? 1 : '' }, function (err, fresh) {
			delete busy[p.id];
			if (err) {
				say(err, true);
				refresh();
				return;
			}
			data = fresh;
			render();
		});
	}

	function refresh() {
		if (document.hidden) { return; }
		for (var k in busy) { if (busy.hasOwnProperty(k)) { return; } }
		post('vsu_ci_data', {}, function (err, fresh) {
			if (!err) { data = fresh; render(); }
		});
	}

	search.addEventListener('input', render);
	setInterval(refresh, 15000);
	document.addEventListener('visibilitychange', function () { if (!document.hidden) { refresh(); } });

	// Adding people. Upcoming: signed up only. Today: a tick for "they're here".
	// Past: always checked in.
	function checksIn() {
		var c = form.elements.checkin;
		return data.event.when === 'past' || !!(c && c.checked);
	}
	function label() { document.getElementById('ci-add-go').textContent = checksIn() ? t.addin : t.add; }
	function shiftOptions() {
		var sel = document.getElementById('ci-add-shift');
		sel.innerHTML = '';
		for (var s = 0; s < data.shifts.length; s++) {
			var sh = data.shifts[s], taken = 0;
			for (var i = 0; i < sh.people.length; i++) { if (sh.people[i].confirmed) { taken += sh.people[i].spots || 1; } }
			var o = el('option', '', sh.name + ' (' + sh.time + ')' + (taken >= sh.spots ? ', ' + t.full : ''));
			o.value = sh.id;
			sel.appendChild(o);
		}
	}
	var dlg = document.getElementById('ci-add');
	var form = document.getElementById('ci-add-form');
	var err = document.getElementById('ci-add-err');
	document.getElementById('ci-add-open').addEventListener('click', function () {
		err.textContent = '';
		form.reset();
		shiftOptions();
		if (form.elements.checkin) {
			form.elements.checkin.checked = data.shifts.some(function (s) { return s.soon; });
		}
		label();
		if (search.value && form.elements.name) { form.elements.name.value = search.value; }
		if (dlg.showModal) { dlg.showModal(); } else { dlg.setAttribute('open', ''); }
		form.elements.name.focus();
	});
	form.addEventListener('change', label);
	document.getElementById('ci-add-cancel').addEventListener('click', function () {
		if (dlg.close) { dlg.close(); } else { dlg.removeAttribute('open'); }
	});
	form.addEventListener('submit', function (e) {
		e.preventDefault();
		var f = form.elements, name = f.name.value, isIn = checksIn();
		err.textContent = '';
		post('vsu_ci_add', { name: name, email: f.email.value, phone: f.phone.value, shift: f.shift.value, spots: f.spots ? f.spots.value : 1, checkin: isIn ? 1 : '' }, function (e2, fresh) {
			if (e2) { err.textContent = e2; return; }
			if (dlg.close) { dlg.close(); } else { dlg.removeAttribute('open'); }
			data = fresh;
			search.value = '';
			render();
			say(fmt(isIn ? t.addedin : t.added, name));
		});
	});

	render();
})();
