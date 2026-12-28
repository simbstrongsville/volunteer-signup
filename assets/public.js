/* Volunteer Signup: "several shifts at once" form (includes/multi.php).
   Shows the spots picker for ticked shifts, the details form once something
   is ticked, and a bar at the bottom of the screen with a Continue button.
   Plain ES5; the form works without it too. */
(function () {
	'use strict';
	var form = document.getElementById('vsu-multi');
	if (!form) { return; }
	var box = document.getElementById('vsu-multi-form');
	var bar = document.getElementById('vsu-bar');
	var barText = document.getElementById('vsu-bar-text');
	var summary = document.getElementById('vsu-multi-summary');
	var submit = document.getElementById('vsu-multi-submit');
	var err = document.getElementById('vsu-multi-err');
	var boxVisible = false;

	form.className += ' vsu-js';

	function picked() {
		var out = [], ticks = form.querySelectorAll('input.vsu-tick');
		for (var i = 0; i < ticks.length; i++) {
			if (!ticks[i].checked) { continue; }
			var li = ticks[i].closest('.vsu-shift');
			var sel = li.querySelector('select');
			out.push({ li: li, name: li.getAttribute('data-name'), spots: sel ? parseInt(sel.value, 10) : 1 });
		}
		return out;
	}

	function words(p) {
		var spots = 0;
		for (var i = 0; i < p.length; i++) { spots += p[i].spots; }
		var s = p.length + (p.length === 1 ? ' shift' : ' shifts');
		if (spots !== p.length) { s += ' · ' + spots + ' spots'; }
		return s;
	}

	function update() {
		var p = picked();
		var lis = form.querySelectorAll('.vsu-shift-pickable');
		for (var i = 0; i < lis.length; i++) {
			var on = lis[i].querySelector('input.vsu-tick').checked;
			lis[i].className = lis[i].className.replace(/\s*vsu-picked/g, '') + (on ? ' vsu-picked' : '');
		}
		box.className = box.className.replace(/\s*vsu-open/g, '') + (p.length ? ' vsu-open' : '');
		if (p.length) {
			var names = [];
			for (var j = 0; j < p.length; j++) { names.push(p[j].name + (p[j].spots > 1 ? ' ×' + p[j].spots : '')); }
			summary.textContent = 'Signing up for: ' + names.join(', ');
			submit.textContent = p.length === 1 ? 'Sign up' : 'Sign up for ' + p.length + ' shifts';
			barText.textContent = words(p);
		}
		bar.hidden = !p.length || boxVisible;
		err.textContent = '';
	}

	form.addEventListener('change', update);
	document.getElementById('vsu-bar-go').addEventListener('click', function () {
		box.scrollIntoView({ behavior: 'smooth', block: 'start' });
		var name = document.getElementById('vsu-m-name');
		setTimeout(function () { name.focus({ preventScroll: true }); }, 400);
	});
	form.addEventListener('submit', function (e) {
		if (!picked().length) {
			e.preventDefault();
			err.textContent = 'Tick at least one shift first.';
			return;
		}
		var name = document.getElementById('vsu-m-name'), email = document.getElementById('vsu-m-email');
		if (!name.value.replace(/\s/g, '') || !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email.value)) {
			e.preventDefault();
			err.textContent = 'Please enter your name and a valid email address.';
			(name.value ? email : name).focus();
		}
	});

	if ('IntersectionObserver' in window) {
		new IntersectionObserver(function (entries) {
			boxVisible = entries[0].isIntersecting;
			update();
		}).observe(box);
	}
	update();
})();
