/* Profile Wall for SMF 2.1.x - character counters, reply boxes and one-click likes.
   One listener per job covers every comment, so a long wall costs no more than a short one. */
(function () {
	function count(area) {
		var max = parseInt(area.getAttribute('data-pw-max'), 10),
			counter = area.parentNode.querySelector('.pw_counter'),
			left = max - area.value.length;
		if (!max || !counter)
			return;
		counter.textContent = left + ' / ' + max;
		counter.classList.toggle('pw_over', left < 0);
	}

	document.addEventListener('input', function (e) {
		if (e.target.matches('textarea[data-pw-max]'))
			count(e.target);
	});

	document.addEventListener('submit', function (e) {
		var area = e.target.querySelector('textarea[data-pw-max]');
		if (area && area.value.length > area.getAttribute('data-pw-max')) {
			e.preventDefault();
			area.focus();
		}
	});

	// Toggle events don't bubble, so catch them on the way down.
	document.addEventListener('toggle', function (e) {
		if (e.target.open && e.target.matches('.pw_reply_box')) {
			var area = e.target.querySelector('textarea');
			count(area);
			area.focus();
		}
	}, true);

	// Like without fetching the whole page again. If anything goes wrong, reload to show the true state.
	document.addEventListener('click', function (e) {
		var link = e.target.closest('a.pw_like');
		if (!link || e.button || e.ctrlKey || e.metaKey || e.shiftKey || !window.fetch)
			return;
		e.preventDefault();
		if (link.getAttribute('aria-busy'))
			return;
		link.setAttribute('aria-busy', 'true');

		fetch(link.href + ';ajax', {credentials: 'same-origin'}).then(function (response) {
			return response.json();
		}).then(function (data) {
			link.classList.toggle('pw_liked', data.liked);
			link.querySelector('.main_icons').className = 'main_icons ' + (data.liked ? 'unlike' : 'like');
			link.querySelector('.pw_like_label').textContent = data.label;
			link.removeAttribute('aria-busy');
		}).catch(function () {
			window.location.reload();
		});
	});

	// Forms that are open from the start (editing a reply, reporting).
	document.querySelectorAll('.pw_post_form textarea[data-pw-max]').forEach(count);
})();
