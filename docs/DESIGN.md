# Settings look, shared by DigiCommerce and DigiConsent

The same file sits in `DigiCommerce/docs/` and in `DigiConsent/docs/`. Change one, copy it to the other.

## Where the look comes from

- The owner asked for the family of DigiSecurity and DigiBlocks. Read `~/Documents/GitHub/DigiSecurity/resources/css/admin/admin.css` and its views in `admin/views/` before writing anything: same structure, same class naming, same level of care.
- The mockups are the target. Open them in a browser: `DigiCommerce/docs/mockups/settings-payments.html` and `DigiConsent/docs/mockups/settings-general.html`. Each folder holds `admin.css`, the stylesheet to start from. `wp-chrome.css` only draws a fake WordPress around the mockup and is never shipped.
- Two fresh critics scored the mockups 6 and 7 out of 10, then 6 and 6.5 after one round of fixes (target 9, not reached). Their open remarks are listed at the end of this file. The owner validates the mockups before the build starts.

## The rules

1. One white panel per screen on the WordPress grey, 12px radius, 1px line, no shadow.
2. One typeface, Inter, bundled in `assets/fonts/` (copy the two `woff2` files and `inter-license.txt` from `DigiSecurity/assets/fonts/`, name the font and its license in `readme.txt`). No font loaded from another site.
3. One accent per plugin, set by the tokens below. No gradient, no glow, no coloured icon square, no card grid, no pill badge with a dot, no dashicon in a tab, no emoji.
4. Header on every screen of the plugin: logo, the screens as underlined links, Documentation and Support at the far end.
5. Settings: tabs in a side list with group titles, the form of one tab beside it. Each tab is its own page load (`?page=…&tab=…`), never a hidden block switched by a script.
6. A section has a 20px title, one sentence under it, then rows. One rule between sections, none between rows.
7. A row has the name and one sentence on the left, the control on the right. Every control starts on the same vertical axis.
8. The bar that saves stays in view. Its button is grey while nothing changed and takes the accent after the first change, with "You have changes to save" beside it. Leaving the page with unsaved changes asks for confirmation (`beforeunload`).
9. Under 960px the side list becomes one `<select>` that opens the chosen tab. Under 782px rows stack and fields are 16px tall text so iOS does not zoom.
10. Sentence case everywhere. No inline `style` attribute. Comments in English, one line.

## Tokens

All tokens live on the wrapper (`.digicommerce-admin-wrap`, `.digiconsent-admin-wrap`), so nothing leaks into WordPress.

| Token | DigiCommerce | DigiConsent | Used for |
| --- | --- | --- | --- |
| `--da-ink` | `#09053a` | `#1f2d2b` | titles, labels, values |
| `--da-text` | `#3b3856` | `#3d4a48` | body text |
| `--da-muted` | `#6c6a80` | `#6b7775` | sentences under labels |
| `--da-line` | `#e4e4ea` | `#e2e6e5` | panel and section rules |
| `--da-accent` | `#ccb161` | `#2b8262` | the button that saves |
| `--da-on-accent` | `#09053a` (9.16:1) | `#fff` (4.7:1) | text on that button |
| `--da-mark` | `#09053a` | `#2b8262` | switch on, focus ring |

DigiCommerce spends its gold once, on the button that saves, with navy text on it. Gold with white text fails contrast (2.09:1), so never write white on gold.

## One control per kind of value

| Value | Control | Class |
| --- | --- | --- |
| On or off | switch | `-toggle-switch` |
| On or off with a text it enables | switch and text field side by side, field disabled when off | `-toggle-field` |
| 2 to 4 exclusive choices | segmented buttons (radio inputs) | `-button-group` |
| 5 choices or more | `<select>` with our arrow | native |
| Number | `type="number"` with `min`, `max`, `step`, `inputmode`, the unit inside the field | `-unit-field` |
| Secret (API secret, signing secret) | `type="password"`, `autocomplete="off"`, a Show button in the same box | `-joined-field` |
| Address to copy (webhook, shortcode) | `<output>` in mono with a Copy button in the same box | `-joined-field` |
| Long text with links | `wp_editor()` with `teeny`, inside the field column | native |
| Colour | the colour picker already bundled, restyled to the field look | existing |
| Image | preview, Choose and Remove as outlined buttons | `-button-secondary` |

A number is never a text field. A secret is never shown in clear when the page opens.

## Markup of a row

The class prefix is the plugin slug. Copy the mockup markup, do not invent variants.

```php
<div class="digiconsent-form-row">
	<div class="digiconsent-row-label">
		<label for="digiconsent_consent_expiry"><?php esc_html_e( 'Ask again after', 'digiconsent' ); ?></label>
		<p class="description"><?php esc_html_e( 'How long an answer stays valid before the banner comes back.', 'digiconsent' ); ?></p>
	</div>
	<div class="digiconsent-field-wrap">
		<div class="digiconsent-unit-field">
			<input type="number" id="digiconsent_consent_expiry" name="digiconsent_settings[consent_expiry]" value="<?php echo esc_attr( $settings['consent_expiry'] ); ?>" min="1" max="3650" step="1" inputmode="numeric" />
			<span><?php esc_html_e( 'days', 'digiconsent' ); ?></span>
		</div>
	</div>
</div>
```

A row that depends on another field carries `data-show-when="<field>"` and `data-show-value="<value>"`, and the script hides it with the `hidden` attribute. Take the few lines that do this from `DigiSecurity/resources/js/admin/admin.js`.

## Words

- A label is a noun or a short action ("Webhook address", "Ask again after"), never "Enable X".
- The sentence under a label says what happens for the site owner or the visitor, in one full sentence of 6 words or more. No sentence is there only to fill the row.
- House rules apply to every string: no long dash, no hyphen between two words, logical quote punctuation, no exclamation mark outside the owner's own default texts.
- Every string goes through the text domain of its plugin, with a `translators:` comment when it has a placeholder.

## Port of the mockup stylesheet

- Copy `docs/mockups/admin.css` to `resources/css/admin/admin.css` and build it with PostCSS as DigiSecurity does (`postcss.config.js` and the `build:css-admin` script of its `package.json`). In DigiCommerce this replaces the Tailwind build of the settings screen.
- Change the font path to `../fonts/` and add the `latin-ext` face as in DigiSecurity.
- Replace physical sides by logical ones (`margin-inline-end`, `padding-inline`, `border-inline-start`, `inset-inline`) so right to left languages work, then load the screen with `?` a right to left locale once.
- The Pro plugin adds no token of its own. Its small stylesheet only uses the `--da-*` tokens of the free plugin.

## Open remarks of the critics, to settle during the build

- Payments: give each gateway one clear state beside its title, in plain words and without a coloured dot, and one control for test or live in both gateways. An empty gateway can fold into a single "Set up" row.
- Payments: keep the webhook address on one line when the panel is wide enough.
- Cap the width of section sentences and of rows so the three right edges agree.
- Hide Show on an empty secret field.
- DigiConsent preview: draw the page behind the banner tall enough to show the corner and full screen layouts, shrink the preview to the banner once it sticks, and match the order of the buttons in the form with their order in the banner.
- DigiConsent: "Colors come from the Design tab" is a link to that tab.
- Phone: the header links must not be cut in the middle of a word.

## Proof before the owner sees a screen

Screenshots at 1440 and 390 of every tab with `docs/tools/screens.cjs` (in the DigiCommerce repository), no horizontal scroll, no console error, then one fresh critic through the `design-loop` skill per plugin. Report the real score.
