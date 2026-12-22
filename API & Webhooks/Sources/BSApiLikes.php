<?php
/**
 * BoredSkull API & Webhooks 1.1.0: likes. ISC licence.
 *
 * SMF's Likes class is written for the like button. This runs the same code for an
 * API call: same checks, same alerts, same hooks for other mods, no HTML at the end.
 */
if (!defined('SMF')) die('No direct access');

class BSAPI_Likes extends Likes
{
	/** Likes a post, or takes the like back. Returns the new number of likes. */
	public static function toggle($id)
	{
		global $context;
		$likes = new self();
		$likes->_type = 'msg';
		$likes->_content = (int) $id;
		$likes->_sa = 'like';
		$likes->_js = false;
		$likes->_user = $context['user'];
		$likes->check();
		if (!is_string($likes->_error))
			$likes->like();
		if (is_string($likes->_error))
			throw new BSAPI_Error(403, 'forbidden', 'You cannot like this post');
		return (int) $likes->_numLikes;
	}
}
