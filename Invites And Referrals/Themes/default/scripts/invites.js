/* Invites and Referrals - BoredSkull https://boredskull.net - ISC licence. */
(function () {
	// Copy and share. The buttons stay hidden where the browser can't do it.
	document.querySelectorAll('[data-bsiv]').forEach(function (button) {
		var input = button.parentNode.querySelector('input');
		if (button.dataset.bsiv === 'share') {
			button.hidden = !navigator.share;
			button.addEventListener('click', function () {
				navigator.share({ title: button.dataset.title, url: input.value }).catch(function () {});
			});
			return;
		}
		button.hidden = false;
		button.addEventListener('click', function () {
			var label = button.textContent;
			function done() {
				button.textContent = button.dataset.done;
				setTimeout(function () { button.textContent = label; }, 1500);
			}
			function old() {
				input.select();
				if (document.execCommand('copy'))
					done();
			}
			// The newer way only works on https.
			if (navigator.clipboard && window.isSecureContext)
				navigator.clipboard.writeText(input.value).then(done, old);
			else
				old();
		});
	});

	// Turn any forum address into a referral link.
	var box = document.getElementById('bsiv_page');
	if (!box)
		return;
	var url = document.getElementById('bsiv_url'), result = document.getElementById('bsiv_result'), problem = document.getElementById('bsiv_problem');
	box.hidden = false;
	problem.textContent = box.dataset.error;
	url.addEventListener('input', function () {
		var text = url.value.trim(), home = box.dataset.home.replace(/index\.php$/, ''), hash = '', at;
		var ours = text.replace(/^http:/, 'https:').indexOf(home.replace(/^http:/, 'https:')) === 0;
		result.hidden = !ours;
		problem.hidden = ours || text === '';
		if (!ours)
			return;
		at = text.indexOf('#');
		if (at > -1) {
			hash = text.slice(at);
			text = text.slice(0, at);
		}
		text = text.replace(/([?;&])ref=[^;&]*[;&]?/, '$1').replace(/[?;&]+$/, '');
		result.querySelector('input').value = text + (text.indexOf('?') > -1 ? ';' : '?') + 'ref=' + box.dataset.ref + hash;
	});
})();
