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
		var sel = document.getElementById('ci-add-shift');
		if (sel && !sel.options.length) {
			for (var s = 0; s < data.shifts.length; s++) {
				var o = el('option', '', data.shifts[s].name + ' (' + data.shifts[s].time + ')');
				o.value = data.shifts[s].id;
				sel.appendChild(o);
			}
		}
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

	// Walk-ins.
	var dlg = document.getElementById('ci-add');
	var form = document.getElementById('ci-add-form');
	var err = document.getElementById('ci-add-err');
	var addOpen = document.getElementById('ci-add-open'); // Not there for upcoming events.
	if (addOpen) { addOpen.addEventListener('click', function () {
		err.textContent = '';
		form.reset();
		if (search.value && form.elements.name) { form.elements.name.value = search.value; }
		if (dlg.showModal) { dlg.showModal(); } else { dlg.setAttribute('open', ''); }
		form.elements.name.focus();
	}); }
	document.getElementById('ci-add-cancel').addEventListener('click', function () {
		if (dlg.close) { dlg.close(); } else { dlg.removeAttribute('open'); }
	});
	form.addEventListener('submit', function (e) {
		e.preventDefault();
		var f = form.elements, name = f.name.value;
		err.textContent = '';
		post('vsu_ci_add', { name: name, email: f.email.value, phone: f.phone.value, shift: f.shift.value }, function (e2, fresh) {
			if (e2) { err.textContent = e2; return; }
			if (dlg.close) { dlg.close(); } else { dlg.removeAttribute('open'); }
			data = fresh;
			search.value = '';
			render();
			say(fmt(t.added, name));
		});
	});

	render();
})();
