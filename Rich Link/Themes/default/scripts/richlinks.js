/**
 * Rich Link Previews: when a thumbnail can't be loaded, show the card
 * without it.
 *
 * @package RichLinkPreviews
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.1
 */
(function ()
{
	'use strict';

	var selector = '.richlink_thumb img';

	function removeThumb(img)
	{
		var card = img.closest('.richlink');

		if (card)
			card.classList.add('richlink_noimage');

		img.parentNode.remove();
	}

	// Error events don't bubble, so catch them on the way down.
	document.addEventListener('error', function (e)
	{
		if (e.target instanceof Element && e.target.matches(selector))
			removeThumb(e.target);
	}, true);

	// Thumbnails that had already failed before this file was loaded.
	document.querySelectorAll(selector).forEach(function (img)
	{
		if (img.complete && img.naturalWidth === 0)
			removeThumb(img);
	});
})();
