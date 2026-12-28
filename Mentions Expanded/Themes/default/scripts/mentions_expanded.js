/**
 * Mentions Expanded - suggests @everyone, @here and groups while typing
 *
 * Adds them to the list SMF already shows for members (see mentions.js).
 *
 * @package MentionsExpanded
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.3.0
 */

(function ($)
{
	if (typeof mex_suggestions === 'undefined' || !$ || !$.fn.atwho)
		return;

	// SMF only sets this up for members who can mention other members.
	var hasCore = typeof atwhoConfig !== 'undefined';
	var config = hasCore ? atwhoConfig : {
		at: '@',
		data: [],
		startWithSpace: true,
		limit: 10,
		callbacks: {}
	};
	var callbacks = config.callbacks;
	var coreFilter = callbacks.remoteFilter;
	var coreTemplate = callbacks.tplEval;

	function escapeHtml(text)
	{
		return String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
	}

	// Where does a word in the name start with this? -1 if none does.
	function position(name, query)
	{
		var text = name.toLowerCase();
		var search = query.toLowerCase();
		var pos = text.indexOf(search);

		while (pos > 0 && !/[\s"'(&\/-]/.test(text.charAt(pos - 1)))
			pos = text.indexOf(search, pos + 1);

		return pos;
	}

	function find(query)
	{
		return $.grep(mex_suggestions, function (item)
		{
			return position(item.name, query) !== -1;
		});
	}

	// Show ours straight away, then add the members when SMF finds some.
	callbacks.remoteFilter = function (query, callback)
	{
		var ours = query ? find(query) : [];

		callback(ours);

		if (coreFilter)
		{
			coreFilter.call(this, query, function (members)
			{
				callback(ours.concat(members));
			});
		}
	};

	// Anything typed in full goes first. Otherwise pressing Enter after @Eve
	// could notify everyone.
	callbacks.sorter = function (query, items, searchKey)
	{
		var search = query.toLowerCase();
		var exact = [];
		var others = [];

		$.each(this.callDefault('sorter', query, items, searchKey), function (index, item)
		{
			(String(item[searchKey]).toLowerCase() === search ? exact : others).push(item);
		});

		return exact.concat(others);
	};

	callbacks.tplEval = function (template, item, caller)
	{
		if (!item.desc)
			return coreTemplate ? coreTemplate.call(this, template, item, caller) : this.callDefault('tplEval', template, item, caller);

		// The WYSIWYG editor takes HTML and the plain one doesn't.
		if (caller === 'onInsert')
			return '@' + (this.$inputor.is('textarea') ? item.name : escapeHtml(item.name));

		var query = this.query.text;
		var start = position(item.name, query);
		var end = start + query.length;

		return '<li class="mex_suggestion">' + escapeHtml(item.name.substring(0, start)) +
			'<strong>' + escapeHtml(item.name.substring(start, end)) + '</strong>' +
			escapeHtml(item.name.substring(end)) + ' <small>' + escapeHtml(item.desc) + '</small></li>';
	};

	// The matching part of ours is already bold.
	callbacks.highlighter = function (html, query)
	{
		return html.indexOf('<li class="mex_suggestion">') === 0 ? html : this.callDefault('highlighter', html, query);
	};

	if (hasCore)
		return;

	$(function ()
	{
		var editor = $('.sceditor-container');
		var iframe = editor.find('iframe')[0];

		$('textarea[name=message]').atwho(config);
		editor.find('textarea').atwho(config);

		if (iframe)
			$(iframe.contentDocument.body).atwho(config);
	});
})(window.jQuery);
