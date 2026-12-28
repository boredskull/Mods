/**
 * Related Topics - moves the block above quick reply, and tidies up after
 * pictures that don't load
 *
 * @package RelatedTopics
 * @version 1.1.1
 * @license ISC Bryan "Bored Skull" Deakin
 */

(function ()
{
	'use strict';

	var block = document.getElementById('related_topics');

	if (!block)
		return;

	// Sit between the posts and the quick reply box.
	if (block.hasAttribute('data-move'))
	{
		var target = document.getElementById('quickreply_anchor') || document.getElementById('quickreply');

		if (target && target.parentNode)
			target.parentNode.insertBefore(block, target);
	}

	// There's a coloured tile behind each picture.
	function removePicture(picture)
	{
		if (!picture.parentNode)
			return;

		picture.parentNode.classList.add('rt_broken');
		picture.parentNode.removeChild(picture);
	}

	block.querySelectorAll('.rt_media img').forEach(function (picture)
	{
		picture.addEventListener('error', function ()
		{
			removePicture(this);
		});

		// It may have failed before this script was ready.
		if (picture.complete && picture.currentSrc && !picture.naturalWidth)
			removePicture(picture);
	});
})();
