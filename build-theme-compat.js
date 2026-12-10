/**
 * Writes the theme compatibility stylesheet of a compiled shop stylesheet: its colours again, every selector made as
 * strong as an ID with :not(#dc-theme), so a theme that paints every button (Twenty Twenty One) cannot repaint the shop.
 * The order of the rules stays, so states and variants still win as they do in the shop stylesheet.
 *
 * Usage: node build-theme-compat.js assets/css/shop.css assets/css/theme-compat.css [--watch]
 */
const fs = require('fs');
const postcss = require('postcss');
const selectorParser = require('postcss-selector-parser');

const watch = process.argv.includes('--watch');
const [input, output] = process.argv.slice(2).filter((arg) => '--watch' !== arg);
if (!input || !output) {
	process.stderr.write('Usage: node build-theme-compat.js <shop.css> <theme-compat.css>\n');
	process.exit(1);
}

// Only colour longhands: a shorthand written again would reset widths or positions set by stronger rules.
const COLOURS = ['color', 'background-color', 'border-color', 'border-top-color', 'border-right-color', 'border-bottom-color', 'border-left-color'];
const BORDERS = { border: 'border-color', 'border-top': 'border-top-color', 'border-right': 'border-right-color', 'border-bottom': 'border-bottom-color', 'border-left': 'border-left-color' };
const COLOUR_TOKEN = /^(#[0-9a-f]{3,8}|(rgb|rgba|hsl|hsla|color-mix)\(.*\)|var\(.*\)|transparent|currentcolor|white|black|inherit)$/i;
const PSEUDO_ELEMENTS = [':before', ':after', ':first-line', ':first-letter'];

// The colour a background or border shorthand sets: the one it names, or the initial colour it resets to.
function colourOf(value, initial) {
	return postcss.list.space(value).find((token) => COLOUR_TOKEN.test(token)) || initial;
}

// Adds :not(#dc-theme) to the subject of each selector, before its pseudo-element when it has one.
const strengthen = selectorParser((selectors) => {
	selectors.each((selector) => {
		let pseudoElement = null;
		selector.each((node) => {
			if ('combinator' === node.type) {
				pseudoElement = null;
			} else if ('pseudo' === node.type && !pseudoElement && (node.value.startsWith('::') || PSEUDO_ELEMENTS.includes(node.value))) {
				pseudoElement = node;
			}
		});
		const weight = selectorParser.pseudo({ value: ':not' });
		weight.append(selectorParser.selector({ nodes: [selectorParser.id({ value: 'dc-theme' })] }));
		if (pseudoElement) {
			selector.insertBefore(pseudoElement, weight);
		} else {
			selector.append(weight);
		}
	});
});

// Builds the compatibility stylesheet from the shop stylesheet as it is now.
function build() {
	const root = postcss.parse(fs.readFileSync(input, 'utf8'));
	root.walkComments((comment) => comment.remove());
	root.walkAtRules(/keyframes$|^font-face$|^import$|^charset$/i, (atRule) => atRule.remove());
	root.walkRules((rule) => {
		rule.walkDecls((decl) => {
			const prop = decl.prop.toLowerCase();
			if (COLOURS.includes(prop)) {
				return;
			}
			const longhand = 'background' === prop ? 'background-color' : BORDERS[prop];
			if (longhand) {
				decl.cloneBefore({ prop: longhand, value: colourOf(decl.value, 'background' === prop ? 'transparent' : 'currentcolor') });
			}
			decl.remove();
		});
		if (!rule.nodes.length) {
			rule.remove();
			return;
		}
		rule.selector = strengthen.processSync(rule.selector);
	});

	// At-rules left empty go too.
	let removed = true;
	while (removed) {
		removed = false;
		root.walkAtRules((atRule) => {
			if (atRule.nodes && !atRule.nodes.length) {
				atRule.remove();
				removed = true;
			}
		});
	}

	const css = root.toString().replace(/\n\s*/g, '').replace(/;}/g, '}');
	fs.writeFileSync(output, '/* DigiCommerce: the colours of ' + input.split('/').pop() + ' for themes that paint every button. Built by build-theme-compat.js. */\n' + css + '\n');
	process.stdout.write(output + ': ' + root.nodes.length + ' rules, ' + Buffer.byteLength(css) + ' bytes\n');
}

if (watch) {
	// The shop stylesheet is rebuilt by its own watcher: each new version gives a new compatibility stylesheet.
	if (fs.existsSync(input)) {
		build();
	}
	fs.watchFile(input, { interval: 500 }, (current) => current.size && build());
} else {
	build();
}
