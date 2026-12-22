/* Browser-free checks for the safe parser interface. ISC. */
const fs = require('fs');
const vm = require('vm');
const assert = require('assert');
const noop = () => {};
const context = {
  window: { addEventListener: noop, boredAccessibility: { inputLimit: 200000, checks: {} }, localStorage: { getItem: () => null, setItem: noop } },
  document: { documentElement: { classList: { toggle: noop }, className: '' }, readyState: 'loading', addEventListener: noop, dispatchEvent: noop, querySelector: () => null },
  Event: function Event() {}
};
vm.createContext(context);
for (const name of ['assistant', 'tools'])
  vm.runInContext(fs.readFileSync(__dirname + '/../Themes/default/scripts/accessibility_' + name + '.js', 'utf8'), context);
const check = context.window.baaAccessibilityCheck;
const ids = text => check(text).map(x => x.id);
assert(ids('[img]x[/img]').includes('image_alt'));
assert(!ids('[img alt="Dog on beach"]x[/img]').includes('image_alt'));
assert(!ids('[img alt=Dog on beach width=5]x[/img]').some(id => id.startsWith('image')));
assert(ids('[img alt="Dog on beach"]x[/img]').includes('image_quotes'));
assert(ids('[url=x]click here[/url]').includes('link_generic'));
assert(ids('x'.repeat(200001)).includes('input_truncated'));
const alts = check('[img]a.png[/img] [img]b.png[/img] [img]a.png[/img]')[0];
assert(alts.spots.length === 3 && alts.spots[2].order === 2, 'every image is listed');
assert(ids('[attach id=4]cat.png[/attach]').includes('attachment_alt'));
assert(!ids('[attach id=4 alt=A cat asleep]cat.png[/attach]').includes('attachment_alt'));
assert(ids('[color=#ffff00]x[/color]').includes('color_contrast'));
const api = context.window.BoredAccessibilityAPI;
assert(api.addRule('test_rule', 'Test', 'Detail', 'Example', text => text.includes('testword')));
assert(ids('testword').includes('test_rule'));
console.log('JavaScript smoke checks passed.');

// Regression: navigational text must scale and the floating control must not be clipped at right edge.
const css = fs.readFileSync(__dirname + '/../Themes/default/css/accessibility_assistant.css', 'utf8');
assert(css.includes('html.baa-size :is(#main_menu, #menu_nav'), 'navigation scaling missing');
assert(css.includes('var(--baa-x, 0)') && css.includes('var(--baa-y, 1)'), 'bottom-left starting position missing');
assert(css.includes('right: auto !important'), 'right theme positioning is not reset');
assert(css.includes('.baa-quick-panel[hidden] { display: none !important; }'), 'hidden panel override missing');
