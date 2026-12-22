/* Forum Maintenance Centre, by BoredSkull. ISC licence. */
(function () {
	'use strict';
	const root = document.getElementById('fmc');
	if (!root || !window.fetch || !window.FormData) return;
	const $ = id => document.getElementById('fmc-' + id);
	const T = JSON.parse(root.dataset.words), URL_ = root.dataset.url, KEY = 'fmc:' + URL_, PAGE = 200;
	const form = $('form'), nf = new Intl.NumberFormat(document.documentElement.lang || undefined);
	let job = null, issues = [], marks = {}, running = false, stop = false, limit = PAGE;

	const id = i => [i.check, i.msg, i.label, i.text].join('|');
	// The report lives in this browser only. If there's no room for it, it simply isn't kept.
	function save() {
		try { localStorage.setItem(KEY, JSON.stringify({job, issues, marks})); }
		catch (e) { try { localStorage.removeItem(KEY); } catch (x) {} }
	}
	function el(tag, text, cls) { const n = document.createElement(tag); if (text) n.textContent = text; if (cls) n.className = cls; return n; }
	function link(href, text) { const a = el('a', text); a.href = href; a.target = '_blank'; a.rel = 'noopener'; return a; }
	const visible = () => issues.filter(i => (!$('filter').value || i.check === $('filter').value) && !($('hide').checked && marks[id(i)]));

	function row(i) {
		const tr = el('tr', '', 'windowbg' + (marks[id(i)] ? ' fmc-marked' : '')), tick = el('td', '', 'fmc-tick'), box = el('input'), where = el('td'), edit = el('td', '', 'fmc-edit');
		box.type = 'checkbox'; box.checked = !!marks[id(i)]; box.setAttribute('aria-label', T.mark); box.title = T.mark;
		box.addEventListener('change', () => { if (box.checked) marks[id(i)] = 1; else delete marks[id(i)]; tr.classList.toggle('fmc-marked', box.checked); save(); if ($('hide').checked) draw(); });
		tick.append(box);
		where.append(i.msg ? link(URL_ + '?msg=' + i.msg, i.label || '#' + i.msg) : i.label);
		if (i.who) where.append(' ', el('span', T.by.replace('%s', i.who), 'smalltext'));
		if (i.msg && i.topic) edit.append(link(URL_ + '?action=post;msg=' + i.msg + ';topic=' + i.topic + '.0', T.edit));
		tr.append(tick, where, el('td', i.text), edit);
		return tr;
	}
	function draw() {
		const list = visible();
		$('rows').replaceChildren(...list.slice(0, limit).map(row));
		$('table').hidden = !list.length;
		$('more').hidden = list.length <= limit;
		$('more').textContent = T.more.replace('%d', Math.min(PAGE, list.length - limit));
	}
	function filters() {
		const was = $('filter').value, n = {};
		issues.forEach(i => { n[i.check] = (n[i.check] || 0) + 1; });
		$('filter').replaceChildren(...[''].concat(Object.keys(n)).map(k => {
			const o = el('option', (k ? T['check_' + k] || k : T.all_checks) + ' (' + nf.format(k ? n[k] : issues.length) + ')'); o.value = k; return o;
		}));
		$('filter').value = was in n ? was : '';
	}
	function show(status) {
		$('report').hidden = false; $('tools').hidden = false;
		$('progress').value = job.percent || 0;
		$('status').textContent = status;
		$('checked').textContent = nf.format(job.checked || 0);
		$('found').textContent = nf.format(issues.length);
		$('go').hidden = !!job.done;
		$('go').textContent = running ? T.pause : T.again;
		['filter', 'csv'].forEach(k => { $(k).hidden = !issues.length; });
		$('hide').parentNode.hidden = !issues.length;
		$('clear').hidden = running;
	}
	async function run() {
		if (running) return;
		running = true; stop = false;
		show(T.working);
		let problem = '';
		while (!stop && !job.done) {
			const body = new URLSearchParams();
			Object.keys(job).forEach(k => body.set(k, job[k] === true ? 1 : job[k]));
			body.set('json', 1);
			const token = form.querySelector('input[type=hidden]'); body.set(token.name, token.value);
			try {
				const answer = await fetch(form.action, {method: 'POST', body, credentials: 'same-origin'});
				const data = await answer.json();
				if (!answer.ok) { problem = data.error || T.failed; break; }
				if (stop === 'clear') break;
				const fresh = data.issues; delete data.issues;
				Object.assign(job, data, {going: 1});
				issues = issues.concat(fresh);
				if (fresh.length) { filters(); if ($('rows').children.length < limit || !fresh.length) draw(); else $('more').hidden = false; }
				save();
				show(T.working);
			} catch (e) { problem = T.failed; break; }
			if (job.gentle && !job.done) await new Promise(r => setTimeout(r, 1200));
		}
		running = false;
		if (!job) return;
		if (stop === 'clear') { clear(); return; }
		draw();
		show(problem || (job.done ? (issues.length ? T.done : T.none) : T.paused));
	}
	function clear() {
		job = null; issues = []; marks = {};
		try { localStorage.removeItem(KEY); } catch (e) {}
		$('report').hidden = true; draw();
	}
	form.addEventListener('submit', e => {
		const data = new FormData(form), checks = data.getAll('checks[]');
		// Let the server explain if nothing is ticked.
		if (!checks.length) return;
		e.preventDefault();
		if (running) return;
		job = {checks: checks.join(','), board: data.get('board'), recycled: data.get('recycled') || 0, gentle: +(data.get('gentle') || 0), when: Date.now(), percent: 0};
		issues = []; limit = PAGE; filters(); draw();
		run();
		$('report').scrollIntoView({behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start'});
	});
	$('go').addEventListener('click', () => { if (running) { stop = true; } else run(); });
	$('filter').addEventListener('change', () => { limit = PAGE; draw(); });
	$('hide').addEventListener('change', () => { limit = PAGE; draw(); });
	$('more').addEventListener('click', () => { limit += PAGE; draw(); });
	$('clear').addEventListener('click', clear);
	$('csv').addEventListener('click', () => {
		// A leading apostrophe stops spreadsheets from running text as a formula.
		const cell = v => { v = String(v === undefined ? '' : v).replace(/\s+/g, ' ').trim(); return '"' + (/^[=+\-@]/.test(v) ? "'" + v : v).replace(/"/g, '""') + '"'; };
		const lines = [[T.csv_msg, T.csv_post, T.csv_by, T.csv_link, T.csv_check, T.csv_text, T.csv_marked]].concat(visible().map(i =>
			[i.msg || '', i.label, i.who, i.msg ? URL_ + '?msg=' + i.msg : '', T['check_' + i.check] || i.check, i.text, marks[id(i)] ? '1' : '']));
		const a = el('a');
		a.href = URL.createObjectURL(new Blob(['\uFEFF' + lines.map(l => l.map(cell).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'}));
		a.download = 'forum-maintenance-' + new Date(job.when).toISOString().slice(0, 10) + '.csv';
		document.body.append(a); a.click(); a.remove();
		setTimeout(() => URL.revokeObjectURL(a.href), 1000);
	});
	window.addEventListener('beforeunload', () => { stop = true; });

	// Pick up where this browser left off.
	try {
		const kept = JSON.parse(localStorage.getItem(KEY) || 'null');
		if (kept && kept.job && Array.isArray(kept.issues)) {
			job = kept.job; issues = kept.issues; marks = kept.marks || {};
			filters(); draw();
			show(T.saved.replace('%s', new Date(job.when).toLocaleString()) + (job.done ? '' : ' ' + T.going));
		}
	} catch (e) {}
})();
