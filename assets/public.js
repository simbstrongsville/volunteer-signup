/* Volunteer Sign Up: the "Sign up" and "Change or Remove Sign Up" pop-ups
   (includes/multi.php). Without this file the buttons are #links and CSS
   :target shows the pop-up; this adds Esc / backdrop close, focus, scroll
   lock, the "Sign up for 2 shifts" button text and a quick check before
   sending. Plain ES5. */
(function () {
	'use strict';
	var root = document.documentElement;
	var open = null, opener = null;

	function hasClass(el, c) { return (' ' + el.className + ' ').indexOf(' ' + c + ' ') > -1; }
	function setClass(el, c, on) {
		el.className = (' ' + el.className + ' ').replace(' ' + c + ' ', ' ').replace(/^\s+|\s+$/g, '') + (on ? ' ' + c : '');
	}

	function show(id, from) {
		var m = document.getElementById(id);
		if (!m || !hasClass(m, 'vsu-modal')) { return; }
		if (open) { hide(true); }
		setClass(m, 'vsu-open', true);
		setClass(root, 'vsu-modal-on', true);
		open = m;
		opener = from || null;
		var form = m.querySelector('form');
		if (form) { update(form); }
		var first = m.querySelector('.vsu-tick:not(:checked), input[name=name], input[type=email]');
		if (first) { setTimeout(function () { first.focus(); }, 30); }
	}

	function hide(quiet) {
		if (!open) { return; }
		setClass(open, 'vsu-open', false);
		setClass(root, 'vsu-modal-on', false);
		if (location.hash === '#' + open.id && window.history && history.replaceState) {
			history.replaceState(null, '', location.pathname + location.search);
		}
		open = null;
		if (opener && !quiet) { opener.focus(); }
	}

	function picked(form) {
		var out = 0, ticks = form.querySelectorAll('input.vsu-tick');
		for (var i = 0; i < ticks.length; i++) {
			setClass(ticks[i].closest('.vsu-shift'), 'vsu-picked', ticks[i].checked);
			if (ticks[i].checked) { out++; }
		}
		return out;
	}

	function update(form) {
		var err = form.querySelector('.vsu-multi-err');
		if (err) { err.textContent = ''; }
		var btn = form.querySelector('.vsu-su-submit');
		if (!btn) { return; }
		var n = picked(form);
		btn.textContent = n > 1 ? 'Sign up for ' + n + ' shifts' : 'Sign up';
	}

	document.addEventListener('click', function (e) {
		var t = e.target;
		var a = t.closest ? t.closest('[data-vsu-open]') : null;
		if (a) {
			e.preventDefault();
			show(a.getAttribute('data-vsu-open'), a);
			return;
		}
		if (open && (t === open || (t.closest && t.closest('[data-vsu-close]')))) {
			e.preventDefault();
			hide();
		}
	});
	document.addEventListener('keydown', function (e) {
		if (open && (e.key === 'Escape' || e.keyCode === 27)) { hide(); }
	});
	document.addEventListener('change', function (e) {
		var form = e.target.closest ? e.target.closest('.vsu-su-form') : null;
		if (form) { update(form); }
	});
	document.addEventListener('submit', function (e) {
		var form = e.target;
		if (!hasClass(form, 'vsu-modal-form')) { return; }
		var err = form.querySelector('.vsu-multi-err');
		var name = form.querySelector('input[name=name]'), email = form.querySelector('input[type=email]');
		var msg = '', focus = null;
		if (hasClass(form, 'vsu-su-form') && !picked(form)) {
			msg = 'Tick at least one shift first.';
		} else if (name && !name.value.replace(/\s/g, '')) {
			msg = 'Please enter your name and a valid email address.'; focus = name;
		} else if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email.value)) {
			msg = name ? 'Please enter your name and a valid email address.' : 'Please enter a valid email address.'; focus = email;
		}
		if (msg) {
			e.preventDefault();
			err.textContent = msg;
			if (focus) { focus.focus(); }
		}
	});

	// Came here through a #vsu-su-… / #vsu-chg-… link: open it the JS way.
	if (/^#vsu-(su|chg)-\d+$/.test(location.hash)) { show(location.hash.slice(1)); }
})();
