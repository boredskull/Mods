/* BoredSkull Sign-in & Passkeys 1.1.0 - ISC licence. */
(function () {
	'use strict';
	var cfg = window.bsslConfig;
	if (!cfg || window.bsslReady) return;
	window.bsslReady = true;

	function b64uToBuf(s) {
		s = s.replace(/-/g, '+').replace(/_/g, '/');
		while (s.length % 4) s += '=';
		var bin = atob(s), out = new Uint8Array(bin.length);
		for (var i = 0; i < bin.length; i++) out[i] = bin.charCodeAt(i);
		return out.buffer;
	}
	function bufToB64u(buf) {
		var bytes = new Uint8Array(buf), bin = '';
		for (var i = 0; i < bytes.length; i++) bin += String.fromCharCode(bytes[i]);
		return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
	}
	function supported() {
		return !!(window.PublicKeyCredential && navigator.credentials && window.fetch);
	}
	function el(tag, attrs, text) {
		var e = document.createElement(tag);
		for (var k in attrs) if (attrs.hasOwnProperty(k)) e.setAttribute(k, attrs[k]);
		if (text) e.textContent = text;
		return e;
	}
	/* A button with a brand icon in front of its label. The pictures are in the stylesheet. */
	function btn(tag, id, attrs, text) {
		attrs['class'] = 'button bssl_btn bssl_' + id;
		var b = el(tag, attrs);
		b.appendChild(el('span', { 'class': 'bssl_icon bssl_icon_' + id, 'aria-hidden': 'true' }));
		b.appendChild(document.createTextNode(text));
		return b;
	}
	/* Messages go next to the button that was pressed. */
	function say(near, text) {
		var box = near.closest('.bssl_add_passkey, .bssl_alt, .bssl_chooser');
		var s = box && box.querySelector('.bssl_status');
		if (s) s.textContent = text;
	}

	/* ---- Signing in ---- */

	/* Only one passkey request can run at a time: the username-box (autofill) request is cancelled before a button press. */
	var autofillAbort = null, autofillTimer = 0;

	function getAssertion(signal) {
		return fetch(cfg.urls.loginOptions, { credentials: 'same-origin', cache: 'no-store' })
			.then(function (r) { if (!r.ok) throw new Error(cfg.txt.failed); return r.json(); })
			.then(function (o) {
				var req = { publicKey: {
					challenge: b64uToBuf(o.challenge), rpId: o.rpId, timeout: o.timeout,
					userVerification: o.userVerification, allowCredentials: []
				} };
				if (signal) {
					req.mediation = 'conditional';
					req.signal = signal;
				}
				return navigator.credentials.get(req);
			});
	}

	function sendAssertion(cred) {
		var f = el('form', { method: 'post', action: cfg.urls.login, hidden: 'hidden' });
		var fields = {
			id: bufToB64u(cred.rawId),
			clientDataJSON: bufToB64u(cred.response.clientDataJSON),
			authenticatorData: bufToB64u(cred.response.authenticatorData),
			signature: bufToB64u(cred.response.signature),
			userHandle: cred.response.userHandle ? bufToB64u(cred.response.userHandle) : ''
		};
		for (var k in fields) f.appendChild(el('input', { type: 'hidden', name: k, value: fields[k] }));
		document.body.appendChild(f);
		f.submit();
	}

	function stopAutofill() {
		window.clearTimeout(autofillTimer);
		if (autofillAbort) autofillAbort.abort();
		autofillAbort = null;
	}

	/* The forum's challenge lasts 10 minutes, so ask for a new one before a login page that is left open goes stale. */
	function runAutofill() {
		stopAutofill();
		var mine = autofillAbort = new AbortController();
		autofillTimer = window.setTimeout(runAutofill, 480000);
		getAssertion(mine.signal).then(sendAssertion).catch(function () {});
	}

	function passkeyLogin(b) {
		if (!supported()) { say(b, cfg.txt.unsupported); return; }
		var again = !!autofillAbort;
		stopAutofill();
		b.disabled = true;
		say(b, '');
		getAssertion(null)
			.then(sendAssertion)
			.catch(function (e) {
				b.disabled = false;
				if (!e || e.name !== 'NotAllowedError' && e.name !== 'AbortError') say(b, cfg.txt.failed);
				if (again) runAutofill();
			});
	}

	/* Passkey autofill: the browser lists this site's passkeys under the username box of the login form. */
	var autofill = 0;
	function offerAutofill(form) {
		var user = form.querySelector('input[name="user"]');
		if (!user || user.getAttribute('data-bssl') || !cfg.autofill || !supported() || !window.AbortController || !PublicKeyCredential.isConditionalMediationAvailable) return;
		user.setAttribute('data-bssl', '1');
		PublicKeyCredential.isConditionalMediationAvailable().then(function (ok) {
			if (!ok) return;
			user.setAttribute('autocomplete', 'username webauthn');
			if (!autofill++) runAutofill();
		}).catch(function () {});
	}

	/* ---- Adding a passkey ---- */

	function passkeyAdd(b) {
		var name = document.getElementById(b.getAttribute('data-name-input'));
		if (!supported()) { say(b, cfg.txt.unsupported); return; }
		b.disabled = true;
		say(b, '');
		fetch(cfg.urls.regOptions, { method: 'POST', credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (o) {
				if (o.error) throw new Error(o.error);
				o.challenge = b64uToBuf(o.challenge);
				o.user.id = b64uToBuf(o.user.id);
				o.excludeCredentials = (o.excludeCredentials || []).map(function (c) { return { type: c.type, id: b64uToBuf(c.id) }; });
				return navigator.credentials.create({ publicKey: o });
			})
			.then(function (cred) {
				return fetch(cfg.urls.register, {
					method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
					body: JSON.stringify({
						clientDataJSON: bufToB64u(cred.response.clientDataJSON),
						attestationObject: bufToB64u(cred.response.attestationObject),
						transports: cred.response.getTransports ? cred.response.getTransports() : [],
						name: name ? name.value : ''
					})
				});
			})
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (res.error) throw new Error(res.error);
				say(b, cfg.txt.added);
				window.location.reload();
			})
			.catch(function (e) {
				b.disabled = false;
				say(b, e && e.name === 'InvalidStateError' ? cfg.txt.already : e && e.message && e.name !== 'NotAllowedError' && e.name !== 'SyntaxError' ? e.message : cfg.txt.cancelled);
			});
	}

	document.addEventListener('click', function (e) {
		var t = e.target.closest ? e.target.closest('[data-bssl-passkey-login],[data-bssl-passkey-add]') : null;
		if (!t) return;
		e.preventDefault();
		if (t.hasAttribute('data-bssl-passkey-login')) passkeyLogin(t);
		else passkeyAdd(t);
	});

	if (!cfg.guest) return;

	/* ---- "Or continue with" under SMF's login form (page and popup) and registration form ---- */

	function inject(form, signup) {
		if (!form || form.getAttribute('data-bssl') || (signup && !cfg.signup)) return;
		form.setAttribute('data-bssl', '1');
		var row = el('div', { 'class': 'bssl_buttons' });
		if (cfg.passkeys && !signup) row.appendChild(btn('button', 'passkey', { type: 'button', 'data-bssl-passkey-login': '1' }, cfg.txt.passkey));
		cfg.providers.forEach(function (p) {
			row.appendChild(btn('a', p[0], { href: cfg.urls.chooser + ';sa=go;provider=' + p[0] }, (signup ? cfg.txt.signupWith : cfg.txt.continueWith).replace('%1$s', p[1])));
		});
		if (cfg.fediverse) row.appendChild(btn('a', 'mastodon', { href: cfg.urls.chooser }, cfg.txt.fediverse));
		if (!row.children.length) return;
		var box = el('div', { 'class': 'bssl_alt' });
		box.appendChild(el('p', { 'class': 'bssl_or' }, cfg.txt.or));
		box.appendChild(row);
		box.appendChild(el('p', { 'class': 'bssl_status', role: 'status', 'aria-live': 'polite' }));
		form.appendChild(box);
	}
	function scan() {
		var login = document.getElementById('frmLogin');
		/* SMF asks for a password again in the admin area with a form of the same name. */
		if (login && login.querySelector('input[name="user"]')) {
			inject(login, false);
			offerAutofill(login);
		}
		inject(document.getElementById('registration'), true);
	}
	scan();
	/* The login box on other pages arrives after a click. */
	if (window.MutationObserver) {
		var due = 0;
		new MutationObserver(function () {
			if (due) return;
			due = window.setTimeout(function () { due = 0; scan(); }, 30);
		}).observe(document.body, { childList: true, subtree: true });
	}
})();
