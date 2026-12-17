/* BoredSkull Sign-in & Passkeys 1.0.0 - ISC licence. */
(function () {
	'use strict';
	var cfg = window.bsslConfig;
	if (!cfg) return;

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

	/* Button with a brand icon in front of its label. Icons are SVG strings built by the forum itself. */
	function btn(tag, attrs, text, svg) {
		var b = el(tag, attrs);
		if (svg) {
			var i = el('span', { 'class': 'bssl_icon_wrap', 'aria-hidden': 'true' });
			i.innerHTML = svg;
			b.appendChild(i);
		}
		b.appendChild(document.createTextNode(text));
		return b;
	}

	/* Only one passkey request can run at a time: the username-box (autofill) request is cancelled before a button press. */
	var autofillAbort = null;

	function getAssertion(conditional) {
		return fetch(cfg.urls.loginOptions, { credentials: 'same-origin' })
			.then(function (r) { if (!r.ok) throw new Error(cfg.txt.failed); return r.json(); })
			.then(function (o) {
				var req = { publicKey: {
					challenge: b64uToBuf(o.challenge), rpId: o.rpId, timeout: o.timeout,
					userVerification: o.userVerification, allowCredentials: []
				} };
				if (conditional) {
					autofillAbort = new AbortController();
					req.mediation = 'conditional';
					req.signal = autofillAbort.signal;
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

	function passkeyLogin(btn) {
		if (!supported()) { alert(cfg.txt.unsupported); return; }
		if (autofillAbort) { autofillAbort.abort(); autofillAbort = null; }
		btn.disabled = true;
		getAssertion(false)
			.then(sendAssertion)
			.catch(function (e) {
				btn.disabled = false;
				if (!e || e.name !== 'NotAllowedError' && e.name !== 'AbortError') alert(cfg.txt.failed);
			});
	}

	/* Passkey autofill: the browser lists this site's passkeys under the username box of the login form. */
	var autofillStarted = false;
	function startAutofill(form) {
		if (autofillStarted || !cfg.autofill || !supported() || !PublicKeyCredential.isConditionalMediationAvailable) return;
		var user = form.querySelector('input[name="user"]');
		if (!user) return;
		autofillStarted = true;
		PublicKeyCredential.isConditionalMediationAvailable().then(function (ok) {
			if (!ok) return;
			user.setAttribute('autocomplete', 'username webauthn');
			getAssertion(true).then(sendAssertion).catch(function () {});
		}).catch(function () {});
	}

	function passkeyAdd(btn) {
		var status = btn.parentNode.querySelector('.bssl_status');
		var nameInput = document.getElementById(btn.getAttribute('data-name-input'));
		function say(t) { if (status) status.textContent = t; }
		if (!supported()) { say(cfg.txt.unsupported); return; }
		btn.disabled = true;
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
						name: nameInput ? nameInput.value : ''
					})
				});
			})
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (res.error) throw new Error(res.error);
				say(cfg.txt.added);
				window.location.reload();
			})
			.catch(function (e) {
				btn.disabled = false;
				say(e && e.name === 'NotAllowedError' ? cfg.txt.cancelled : (e && e.message ? e.message : cfg.txt.cancelled));
			});
	}

	document.addEventListener('click', function (e) {
		var t = e.target.closest ? e.target.closest('[data-bssl-passkey-login],[data-bssl-passkey-add]') : null;
		if (!t) return;
		e.preventDefault();
		if (t.hasAttribute('data-bssl-passkey-login')) passkeyLogin(t);
		else passkeyAdd(t);
	});

	/* Adds "or continue with" buttons under SMF's login form (page and popup) and registration form. */
	function inject(form, signup) {
		if (!form || form.getAttribute('data-bssl')) return;
		if (signup && !cfg.signup) return;
		form.setAttribute('data-bssl', '1');
		var box = el('div', { 'class': 'bssl_alt' });
		box.appendChild(el('p', { 'class': 'bssl_or' }, cfg.txt.or));
		var row = el('div', { 'class': 'bssl_buttons' });
		cfg.providers.forEach(function (p) {
			row.appendChild(btn('a', { 'class': 'button bssl_btn bssl_' + p.id, href: p.url }, (signup ? cfg.txt.signupWith : cfg.txt.continueWith).replace('%1$s', p.name), p.icon));
		});
		if (cfg.fediverse) row.appendChild(btn('a', { 'class': 'button bssl_btn bssl_mastodon', href: cfg.urls.chooser }, cfg.txt.fediverse, cfg.icons.mastodon));
		if (cfg.passkeys && !signup) row.appendChild(btn('button', { type: 'button', 'class': 'button bssl_btn bssl_passkey', 'data-bssl-passkey-login': '1' }, cfg.txt.passkey, cfg.icons.passkey));
		if (!row.children.length) return;
		box.appendChild(row);
		form.appendChild(box);
	}
	function scan() {
		if (!cfg.guest) return;
		var login = document.getElementById('frmLogin');
		inject(login, false);
		if (login) startAutofill(login);
		inject(document.getElementById('registration'), true);
	}
	scan();
	if (cfg.guest && window.MutationObserver)
		new MutationObserver(scan).observe(document.body, { childList: true, subtree: true });
})();
