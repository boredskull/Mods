/**
 * Board Rules - search, expand/collapse, print and language switcher for the
 * rules page
 *
 * @package BoardRules
 * @author BoredSkull <https://boredskull.net>
 * @copyright 2026 BoredSkull
 * @license ISC (see license.txt)
 * @version 1.1.1
 */

(function ()
{
	var root = document.getElementById('boardrules');

	if (!root)
		return;

	var cats = root.querySelectorAll('.boardrules_cat');
	var input = document.getElementById('boardrules_filter');
	var none = document.getElementById('boardrules_nomatch');
	var lang = root.querySelector('.boardrules_lang');

	// Only show the rules that match the search.
	if (input)
	{
		input.addEventListener('input', function ()
		{
			var query = this.value.trim().toLowerCase();
			var shown = 0;

			cats.forEach(function (cat)
			{
				var any = false;

				cat.querySelectorAll('.boardrules_rule').forEach(function (rule)
				{
					var hit = query === '' || rule.textContent.toLowerCase().indexOf(query) !== -1;

					rule.style.display = hit ? '' : 'none';

					if (hit)
					{
						any = true;
						shown++;
					}
				});

				cat.style.display = any ? '' : 'none';

				if (query !== '' && any)
					cat.open = true;
			});

			if (none)
				none.style.display = shown ? 'none' : '';
		});
	}

	// Expand all, collapse all and print.
	root.querySelectorAll('[data-boardrules]').forEach(function (button)
	{
		button.addEventListener('click', function (event)
		{
			var mode = this.getAttribute('data-boardrules');

			event.preventDefault();

			cats.forEach(function (cat)
			{
				cat.open = mode !== 'collapse';
			});

			if (mode === 'print')
				window.print();
		});
	});

	// Show the rules in another language.
	if (lang)
	{
		lang.addEventListener('change', function ()
		{
			if (this.value)
				window.location.href = this.value;
		});
	}

	// Followed a link to a single rule? Open its category and highlight it.
	if (window.location.hash.indexOf('#rule-') === 0)
	{
		var target = document.getElementById(window.location.hash.substring(1));

		if (target)
		{
			var parent = target.closest('.boardrules_cat');

			if (parent)
				parent.open = true;

			target.classList.add('boardrules_target');
			target.scrollIntoView();
		}
	}
})();
