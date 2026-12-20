<?php
/** BoredSkull Topic Tags & Prefixes display templates. ISC. */
if (!defined('SMF'))
    die('No direct access');

/** Topic page labels. Shown above the topic; moved into the title when the theme has #top_subject. */
function template_tp_display_above()
{
    global $context;
    if (empty($context['tp_display_labels']))
        return;
    echo '<div class="tp-topic-labels" id="tp-topic-labels">', $context['tp_display_labels']['prefix'], ' ', $context['tp_display_labels']['tags'], '</div>';
}

function template_tp_display_below()
{
    global $context;
    if (empty($context['tp_display_labels']))
        return;
    echo '<script>(function () {
    var title = document.getElementById(\'top_subject\'), box = document.getElementById(\'tp-topic-labels\');
    if (!title || !box) return;
    var prefix = box.querySelector(\'.tp-prefix\'), tags = box.querySelector(\'.tp-topic-tags\');
    if (prefix) { title.insertBefore(document.createTextNode(\' \'), title.firstChild); title.insertBefore(prefix, title.firstChild); }
    if (tags) title.appendChild(tags);
    box.parentNode.removeChild(box);
}());</script>';
}
