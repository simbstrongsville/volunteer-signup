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
		} else if (form.affiliation && !form.affiliation.value) {
			msg = 'Please choose your affiliation.'; focus = form.affiliation;
		}
		if (msg) {
			e.preventDefault();
			err.textContent = msg;
			if (focus) { focus.focus(); }
		}
	});

	// Blocked email domains (Settings), flagged while typing (0.8.5). Same rule
	// as vsu_email_blocked(): the domain or any subdomain of it.
	function blockedFor(input) {
		var box = input.closest ? input.closest('[data-vsu-blocked]') : null;
		var list = box ? box.getAttribute('data-vsu-blocked') : '';
		var at = input.value.lastIndexOf('@');
		if (!list || at < 0) { return ''; }
		var dom = input.value.slice(at + 1).replace(/^\s+|\s+$/g, '').toLowerCase(), ds = list.split(',');
		for (var i = 0; i < ds.length; i++) {
			if (ds[i] && (dom === ds[i] || dom.slice(-ds[i].length - 1) === '.' + ds[i])) { return ds[i]; }
		}
		return '';
	}
	function isSignupEmail(el) {
		return el && el.type === 'email' && el.form && !hasClass(el.form, 'vsu-chg-form') && !hasClass(el.form, 'vsu-change-form') && el.closest && el.closest('[data-vsu-blocked]');
	}
	function flag(input) {
		var bad = blockedFor(input);
		var lab = input.closest('label') || input;
		var warn = lab.nextSibling && hasClass(lab.nextSibling, 'vsu-email-warn') ? lab.nextSibling : null;
		if (bad && !warn) {
			warn = document.createElement('p');
			warn.className = 'vsu-email-warn';
			warn.setAttribute('role', 'alert');
			warn.textContent = input.closest('[data-vsu-blocked]').getAttribute('data-vsu-blocked-msg');
			lab.parentNode.insertBefore(warn, lab.nextSibling); // A full-width line under the email box.
		} else if (!bad && warn) {
			warn.parentNode.removeChild(warn);
		}
		setClass(input, 'vsu-email-bad', !!bad);
		if (input.setAttribute) { input.setAttribute('aria-invalid', bad ? 'true' : 'false'); }
		return !!bad;
	}
	document.addEventListener('input', function (e) { if (isSignupEmail(e.target)) { flag(e.target); } });
	document.addEventListener('submit', function (e) {
		var email = e.target.querySelector ? e.target.querySelector('input[type=email]') : null;
		if (isSignupEmail(email) && flag(email)) {
			e.preventDefault();
			email.focus();
		}
	}, true);

	// Came here through a #vsu-su-… / #vsu-chg-… link: open it the JS way.
	if (/^#vsu-(su|chg)-\d+$/.test(location.hash)) { show(location.hash.slice(1)); }
})();
