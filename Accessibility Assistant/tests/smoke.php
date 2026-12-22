<?php
/* CLI-only regression smoke tests. No live SMF installation required. ISC. */
define('SMF', 1);
$txt = array();
require __DIR__ . '/../Sources/AccessibilityAssistant.php';
function ensure($condition, $message) {
    if (!$condition) { fwrite(STDERR, "FAIL: $message\n"); exit(1); }
}
ensure(BoredAccessibilityAssistant::VERSION === '1.5.0', 'version');
ensure(BoredAccessibilityAssistant::hexContrast('#000000', '#ffffff') > 20, 'high contrast');
ensure(BoredAccessibilityAssistant::hexContrast('#ffffff', '#ffffff') === 1.0, 'equal colours');
ensure(BoredAccessibilityAssistant::hexContrast('invalid') === null, 'invalid colour');
function ids($text) { return array_column(BoredAccessibilityAssistant::audit($text), 'id'); }
ensure(in_array('image_alt', ids('[img]https://example.org/test.png[/img]'), true), 'missing alt');
ensure(!in_array('image_alt', ids('[img alt="Dog on a beach"]https://example.org/test.png[/img]'), true), 'meaningful alt');
ensure(!in_array('image_alt', ids('[img width=100 alt=Dog on a beach title=x]https://example.org/test.png[/img]'), true), 'description without quotes');
ensure(in_array('image_quotes', ids('[img alt="Dog on a beach"]x[/img]'), true), 'quoted description');
ensure(in_array('image_alt', ids('[img alt= width=5]x[/img]'), true), 'empty description');
ensure(in_array('image_generic', ids('[img alt="image"]x[/img]'), true), 'vague alt');
ensure(in_array('link_generic', ids('[url=https://example.org]click here[/url]'), true), 'vague link');
ensure(!in_array('link_generic', ids('[url=https://example.org]Read the forum guidelines[/url]'), true), 'descriptive link');
ensure(in_array('input_truncated', ids(str_repeat('X', 200001)), true), 'length limit');
ensure(count(ids('[img]' . str_repeat('X', 300000))) <= 2, 'bounded malformed tags');
ensure(in_array('color_contrast', ids('[color=yellow]x[/color]'), true), 'named colour');
ensure(!in_array('color_contrast', array_column(BoredAccessibilityAssistant::audit('[color=yellow]x[/color]', array('#101010')), 'id'), true), 'dark background');
ensure(!in_array('attachment_alt', ids('[attach id=4 alt=A cat asleep]cat.png[/attach]'), true), 'described attachment');
ensure(BoredAccessibilityAssistant::cleanPrefs(array('textSize' => 900, 'colours' => 'dark', 'reduceMotion' => true, 'x' => true, 'listen' => 'yes')) === array('reduceMotion' => true, 'textSize' => 200, 'colours' => 'dark'), 'preferences are checked');
require __DIR__ . '/../Sources/AccessibilityAssistant-Report.php';
$count = BoredAccessibilityAssistant_Report::count('[img]a[/img][img alt=Dog]b[/img][quote author=x][quote][img]c[/img][/quote][img]d[/img][/quote][code][img]e[/img][/code][attach id=3]f[/attach]');
ensure($count === array('images' => 2, 'missing' => 1, 'attached' => array(3 => 1)), 'report counting');
echo "PHP smoke checks passed.\n";
