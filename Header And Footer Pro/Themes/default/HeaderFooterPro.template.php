<?php
/**
 * Header And Footer Pro - front-end layers
 *
 * Layer order: html > hfpro_outer > body > hfpro_inner > (page)
 *
 * @package HeaderFooterPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.0
 */

// Very top of <body>, before the forum header.
function template_hfpro_outer_above()
{
	hfpro_output('body_top');
}

// Very bottom of <body>, after the forum footer.
function template_hfpro_outer_below()
{
	hfpro_output('body_bottom');
}

// Inside the content area, below the linktree.
function template_hfpro_inner_above()
{
	hfpro_output('before_content');
}

// Inside the content area, after the page content, above the footer.
function template_hfpro_inner_below()
{
	hfpro_output('after_content');
}
