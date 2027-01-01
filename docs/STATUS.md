# DigiCommerce and DigiCommerce Pro: fixes, then the new settings look

> For an agent that executes this plan: use `superpowers:executing-plans`, one task at a time, in order. Tick a step when it is done. When a whole task is finished, delete it from this file and add one line under "Done".

**Released on 2027-01-01:** DigiCommerce 1.4.5 on WordPress.org (SVN r3907073, tag 1.4.5) and on digihold.me, only the fix of the language packs: WordPress loads the pack of WordPress.org in place of the file of `languages/`, so 269 texts out of 1,777 showed in English on a Spanish site, and `digicommerce_complete_language_pack()` now loads the file of the plugin after the pack. Pro doesn't have the problem, since it has no pack, and stays at 1.5.2.

**Released on 2026-12-30:** DigiCommerce 1.4.4 on WordPress.org (SVN r3904186, trunk and tag 1.4.4, Plugin Check without errors, PHP 7.4 lint clean) and on digihold.me, and Pro 1.5.2 in the shop (product 18) and on digihold.me. The checkout terms and the affiliate terms go through `wpautop()`, so they show as paragraphs. `maybe_set_cart_cookies()` reads the session before it ends one, so a coupon taken with an empty cart stays: on a page held in an output buffer, as with a page cache, 1.4.3 dropped it. The news box of the dashboard had reached WordPress.org under 1.4.3 and is now in the changelog. The server backup, both plugins and the 1.5.1 zip, is in `/root/backups/2026-12-30-digicommerce-1.4.4`. The branch `sale-end-date` is not in this version.

**Readme on 2026-12-28:** new title, short description and tags on WordPress.org, still 1.4.3 (SVN r3896567, then r3896571 for the tags, trunk and tag 1.4.3), with the same name and description in the plugin header and in the five languages.

**Released on 2026-12-28:** DigiCommerce 1.4.3 on WordPress.org (SVN r3896430, tag 1.4.3, Plugin Check without errors) and on digihold.me. Pro stays 1.5.0, identical to the zip of the shop. An account with two factor login could not sign in from My account, the checkout or the affiliate form: the plugin that asks for the code redirects in the middle of the AJAX login, and `redirect_login` sent its screen to the account page, which could not show it. `DigiCommerce_Security::follow_second_step()` hands the next address to the form, and with `redirect_login` on the code of DigiSecurity or DigiTools is typed on the account page (`templates/account/form-code.php`, `code_step()`, `signon_with_code()`). An account whose role must use an app and has none yet sets it up on the same page: `setup_step()` prints the QR code of `TwoFactor::setup()` and the form shows the backup codes of `TwoFactor::new_codes()`, both in DigiTools after 1.0.0. With DigiTools 1.0.0 that one case still opens its screen on wp-login.php. `wp-login.php?interim-login=1` leads to the account page like the rest. The session popup of the admin (`wp-auth-check`) loads the account page in a frame: `account.js` sends `interim-login` with the form, and `close_session_popup()` answers a signed in person with the body class WordPress waits for. A settings form sent after the popup still says "The link you followed has expired", exactly as WordPress does alone. Pro needs no change.

**Released on 2026-12-26:** DigiCommerce 1.4.2 on WordPress.org (SVN r3892509, tag 1.4.2), and Pro 1.5.0 in the shop of digihold.me.

**Goal:** give the settings of DigiCommerce (free) and DigiCommerce Pro the look of DigiSecurity, and fix what the audit of 2026-12-07 found, without changing one stored setting, one order or one page of an existing shop.

**Architecture:** the free plugin owns the header, the settings shell, the stylesheet, a schema of every setting and one saving routine. A tab is its own page load and saves only its own keys. Pro adds tabs to the schema and uses the tokens of the free plugin.

**Stack:** PHP 7.4 or later, PostCSS for the new admin stylesheet (Tailwind stays for the front end and for the admin screens this plan does not redraw), esbuild. Repositories `~/Documents/GitHub/DigiCommerce` and `~/Documents/GitHub/digicommerce-pro`, branch `main`.

## Rules of the owner

- Read `docs/DESIGN.md` and open `docs/mockups/settings-payments.html` first. The owner validates the mockup before Task 5 starts. If he asks for a change, change the mockup and `docs/DESIGN.md`, then build.
- Do DigiConsent first (`~/Documents/GitHub/DigiConsent/docs/STATUS.md`): it is the small one and proves the look.
- Features and fixes first, the full tests at the end (Task 11). Test a change on 2 or 3 tabs before a full run.
- Nothing breaks: the table `wp_digicommerce`, the row `digicommerce_options`, every option key and every stored format stay as they are. digihold.me sells with these two plugins.
- Fix every defect met on the way, in the free plugin and in Pro.
- No commit is pushed and no version is published without the owner asking.
- Code comments in English, one line, about what the code does.

## Test bed

- Site: `cd ~/Documents/GitHub/DigiCommerce && ~/Documents/GitHub/article-agent/node_modules/.bin/wp-env start`, then http://localhost:8892 (admin / password), config in `.wp-env.json`. It mounts the four plugins and Plugin Check.
- DigiCommerce replaces `wp-login.php`, so scripts log in with cookies: `export COOKIES="$(docs/tools/cookies.sh)"` and `export NODE_PATH=~/Documents/GitHub/DigiBlocks/node_modules` (Playwright lives there).
- Tools in `docs/tools/`: `screens.cjs` (screenshots with console errors), `save-each-tab.cjs` (saves every tab untouched).
- WP-CLI: `docker exec wp-env-digicommerce-138356ea-cli-1 wp …`. PHP log: `docker exec wp-env-digicommerce-138356ea-wordpress-1 tail -n 50 /var/www/html/wp-content/debug.log`.
- Pro tabs show only with a license. On the test site: `wp option update digicommerce_pro_license_status '{"status":"active"}' --format=json` (already set).
- Pro builds need `npm ci` and `composer install --no-dev` in its folder (both done on 2026-12-07; `vendor/` is ignored by git but ships in the zip).
- Dump of the settings, used by the proofs below:

```bash
docker exec wp-env-digicommerce-138356ea-cli-1 wp eval 'global $wpdb; echo wp_json_encode( maybe_unserialize( $wpdb->get_var( "SELECT option_value FROM {$wpdb->prefix}digicommerce WHERE option_name = \"digicommerce_options\"" ) ) );' > /tmp/dc-before.json
```

## Done (2026-12-07)

- Free 1.1.0 and Pro 1.1.0 built: `digicommerce.zip` (840 files) and `digicommerce-pro.zip` (4,827 files with the AWS library), changelogs in both `readme.txt`.
- Settings: schema of every setting (`includes/admin/class-digicommerce-settings-schema.php`), one tab per page load saved on its own in one write, the shared row helper (`class-digicommerce-admin-ui.php`), 8 free tabs and 12 Pro tabs (`digicommerce-pro/admin/views/settings/`), lists with templates, conditions that chain, save bar, Inter bundled.
- Header and tokens on Settings, Reports, Import and export, Pro addons, the Pro License screen and the wizard (white panel, readable buttons, plain texts). One footer for every DigiCommerce screen, no five star links left in either plugin.
- Fixes: Mailchimp key and newsletter step removed (the owner revokes the key in Mailchimp), wizard for admins only, a zero value kept on save, separator of one space, uninstall setting, reports guard, AWeber callbacks and state, subscriptions owner checks, card detach check, booking login setting, booking hooks that crashed every admin page (also in the published 1.0.5), S3 client built on first use and safe without its library, programs stats query on MySQL 8, date picker notice, ORDER BY whitelists and prepared ID and status lists in Pro.
- Plugin Check: free zip 0 errors, Pro zip 1 (the updater, expected). PHPCS clean on the files of the new settings.
- Tests: 20 tabs saved untouched leave the row identical; 26 checks of the Pro tabs (lists, coupon conditions, services, S3 test, AWeber redirect, providers, icon, zero commission); wizard end to end; both mixed version pairs (no Pro setting lost, notices shown); update from the published 1.0.10 and Pro 1.0.5 with every tab saved: no value changed, three interval numbers stored as numbers instead of strings; front pages answer 200 with an empty log.
- The repository of Pro was compared with the published 1.0.5 zip (`~/Documents/GitHub/DigiBlocks/tests/safety/builds/digicommerce-pro-1.0.5.zip`): it already held the 1.0.5 code and a newer license handling; the 1.0.4 and 1.0.5 changelog entries were added back.
- digihold.me itself runs DigiCommerce 1.1.0, DigiCommerce Pro 1.1.1, DigiConsent 1.1.0 and DigiConsent Pro 1.1.0 since 19:16 (backup in `/root/backups/2026-12-07-digihold-commerce-consent-110/` on the server). Store settings, REST routes, webhook answers and the license server answer are the same before and after; no PHP error.

## Released (2026-12-07)

- Free 1.1.0 on WordPress.org (SVN revision 3849695). Pro 1.1.0 on digihold.me: product 18 serves the new `digicommerce-pro.zip` (6,611,050 bytes, plugin folder at its root), version 1.1.0 on top of `digi_files[0].versions` with the whole changelog. Backups of the 1.0.5 zip and both metas: `/root/backup-2026-12-07-commerce-consent-1.1.0/` on the server.
- The coach demo store sees Pro 1.1.0 through its license and receives this exact zip. The five demo stores and digihold.me were not updated by hand: the nightly `wp-maintenance.sh` (04:30) runs `plugin update --all`. digihold.me cannot update its own Pro through the license, so its Pro needs `sudo -u digihold wp plugin install <zip> --force` when the owner wants it; until then it runs free 1.1.0 with Pro 1.0.5, a pair tested here (the Pro tabs ask for the update, every setting keeps working).

## Released (2026-12-09)

- Free 1.2.0 on WordPress.org (SVN revision 3856854, tag 1.2.0, 857 files, Plugin Check without errors). Pro 1.2.0 on digihold.me: product 18 serves the new `digicommerce-pro.zip` (6,757,170 bytes), version 1.2.0 on top of `digi_files[0].versions` with the whole changelog, tested 7.2. Backups (database, both plugins, the 1.1.1 product zip): `/root/backup-2026-12-09-digicommerce-1.2.0/` on the server.
- digihold.me runs free and Pro 1.2.0 (installed from the zips); module tables at 1.2.0; Apple Pay, Google Pay and Link active on digihold.me in live and test; the live checkout loads the Payment Element and shows the refusal of a test card without creating anything; license verify and updates answer from a demo store. The seven digidemo stores run 1.2.0, updated through WordPress.org and their license.
- Ten documentation pages published under `digihold.me/docs/digicommerce/` from `docs/site-documentation.txt`.

## Released (2026-12-09, evening)

- Free and Pro 1.2.1, asked by the owner after the 1.2.0 report: a subscription order records what was paid that day (free trial 0, signup fee with the first period, coupon before VAT), the checkout page shows it, PayPal plans charge it as Stripe does (checked in the sandbox: plain, trial, fee, trial and fee, three coupons), each paid renewal from Stripe or PayPal becomes one order in Pro (lock, key saved with the order, WP-Cron retries, then note and email), PayPal renewal refunds, upgrade credit on the period only. WordPress.org SVN revision 3857038; product 18 serves the 1.2.1 zip; digihold.me, the seven digidemo stores and GitHub updated. Backups in `/root/backup-2026-12-09-digicommerce-1.2.1/`.
- The Pro update check of client sites is cached in the transient `digicommerce_pro_update_check`, not an option.

## Released (2026-12-09, night)

- Free 1.2.3 (1.2.2 never shipped): a buyer in another EU country goes without VAT only when VIES confirms the VAT number; checked in the background while the buyer types, answer kept a week (valid), a day (invalid), two minutes (no answer), the answer a payment used stays for the whole purchase, VAT charged when VIES does not answer within 10 seconds, retries when a register is busy, one check at a time and twenty every ten minutes per visitor, proof saved in the order (`_vies_check`, with the VIES consultation number when the shop VAT number is set), Greek numbers (EL) accepted. WordPress.org SVN revision 3857280; digihold.me runs it, VAT turned on there the same day.
- digihold.me: DigiFlash snippet 1048 hides only the WordPress version now, so plugin files keep `?ver=` and Cloudflare serves each update at once; DigiCommerce scripts excluded from WP Rocket minification.

## Released (2026-12-10)

- Free and Pro 1.3.0, the admin redesign asked by the owner on 2026-12-09 and approved by him on digihold.me: Orders (list and order), Reports, Import and export, the dashboard box and the Pro features page in the free plugin; Subscriptions, Coupons, Licenses, Reviews, Bookings, Affiliates (list, entry, statistics), Students, Program statistics, Certificates and the disputes box in Pro, all on the kit of `resources/css/settings/screens.css` and `resources/js/admin/list.js`. Fixes found on the way are in both changelogs (restored orders keep their status, deleting for good cleans every table, Reports escapes customer names, certificates print the student and the program again, coupons with a raised limit work again, among others).
- WordPress.org SVN revision 3857502 (tag 1.3.0, Plugin Check without errors, PHP 7.4 lint clean). Product 18 serves the 1.3.0 zip (6,758,630 bytes) with 1.3.0 on top of `digi_files[0].versions`. digihold.me runs both from the zips; the seven digidemo stores updated through WordPress.org and their license, every active module screen checked. The page `docs/digicommerce/export-orders-and-customers/` follows the new Export menu. Backups (product zip 1.2.1, product files meta, the old doc page) in `/root/backup-2026-12-10-digicommerce-1.3.0/`, database and plugins before the review install in `/root/backup-2026-12-09-digicommerce-1.3.0-review/`.
- Screens drawn by WordPress (lists of products, programs, lessons, quizzes, services, categories, the block editor) keep the WordPress look.

## Released (2026-12-10, night)

- Free and Pro 1.4.0, approved by the owner on digihold.me: every editor (product, programs, lessons, quizzes, booking services, classic editor boxes) on the kit of `resources/css/editor/_kit.css`; the buyer pages (shop, product, both checkouts, thank you, My account, log in and password pages, emails, Pro pages) on the receipt kit of `resources/css/shop/`; the eleven ideas the owner accepted (price IDs in orders, download instructions, invoice and license keys on the thank you page, WordPress lists with the DigiCommerce header, unlimited sites, hours per day, keyboard reordering, among others). Pro older than 1.4.0 keeps the 1.3.0 look through `legacy_pro()` and the frozen `assets/css/front.css`.
- Late fixes: a card booking waiting for 3D Secure hands its time back when the buyer pays with PayPal or picks another time (`digicommerce_release_booking`, client secret check, held while the bank still checks); `assets/css/theme-compat.css` in both plugins, built by `build-theme-compat.js` from shop.css, printed after the shop stylesheet under Twenty Twenty One or with the `digicommerce_theme_compat` filter; checkout, account and thank you pages send no cache headers and DONOTCACHEPAGE.
- WordPress.org SVN revision 3859907 (tag 1.4.0, Plugin Check without errors once `.wp-env.json` is left out of the build, PHP 7.4 lint clean). Product 18 serves the 1.4.0 zip (6,746,800 bytes) with 1.4.0 on top of `digi_files[0].versions`. digihold.me runs both from the zips (template 1233, agreement text, empty cart without products, Downloads tab snippets 2775 to 2777 and the mobile padding of page 14 moved to the new look); the seven digidemo stores updated through WordPress.org and their license, every page answers 200. Backups: `/root/backup-2026-12-10-digicommerce-1.4.0/` (database, both plugins, product zip 1.3.0 and its meta) and `/root/backups/dc140-20261210-1644/`.
- The build folder of the free plugin comes from `git archive HEAD`, then drops the dev files (docs, build scripts, `.wp-env.json` among them): Plugin Check refuses hidden files.

## Released (2026-12-10, late night)

- Free 1.4.1: the Product details icon of the block editor is cut out of its disc, so it stays readable when the panel is open (pressed buttons turn the icon white). WordPress.org SVN revision 3860144, tag 1.4.1, Plugin Check without errors. Pro stays 1.4.0.
- WordPress.org page: title "DigiCommerce: Sell Digital Downloads, Subscriptions, Courses and Bookings", a short description and an opening that say DigiCommerce is the best ecommerce plugin for digital products (the owner's positioning), a section per free feature and per Pro feature written for beginners, claims checked in the code (multi step checkout, custom checkout fields, REST API, editable tax rates, several currencies, catalog cache, student discussions, verified reviews and WordPress 5.8 were removed because the code doesn't do them). Nine new screenshots of the Lumen Prints demo store (wp-env tests instance, localhost:8893), 1920 by 1200, buyer pages then admin.

## Next

- Release on the owner's yes: the 5 fixes found by the redesign of digihold.me on 2026-12-14 are done and tested (commit `31c86bf` here, pushed on the branch `single-licence` on 2026-12-18 with every 1.4.2 commit, and `e0f1fdf` in Pro). On 2026-12-18 the changelog of 1.4.2 also gained the email offer after the setup wizard and the DigiBundle box of the settings. The offer posts to `digihold.me/wp-json/digihold/v1/guide`, which only the redesign has (404 on the live site on 2026-12-18), so 1.4.2 goes to WordPress.org with the redesign, not before. The free plugin ships them in 1.4.2, still unreleased, whose changelog in `readme.txt` lists them; set its date on the day of the release. Since 2026-12-16, 1.4.2 also carries the filter `digicommerce_download_file_path` of the single licence (branch `single-licence`, which sits on top of these commits), so it ships before DigiCommerce Pro 1.5.0. Since 2026-12-18, 1.4.2 also stops treating /llms.txt as taken when DigiAgent SEO is installed with its own llms.txt file off (its default), through `DigiAgent\Geo\LlmsTxt::active()`; an older DigiAgent without that method still counts as taken. Checked on the Testing site: 404 before the fix, then the DigiCommerce file with the product, then the DigiAgent SEO file with the product once its setting is on. Pro goes straight from 1.4.0 to 1.5.0: its readme holds the Resend change, the licence name fix and the single licence, and the order of the release is in `digicommerce-pro/docs/STATUS.md`, section "Go live, on the owner's yes, in this order". The 5 fixes are listed with their files in the DigiHold repository, `docs/STATUS.md`, section "DigiCommerce fixes for its next release".
- A real purchase on digihold.me with a real card, refunded at once, proves the live server path; only the owner can make it.
- Decision for the owner: past orders of Pro 1.1.1 on new installs without licenses (digihold.me has the column, so it is not affected); a repair tool is possible.
- Offer the owner: the product editor boxes in the new look.
- Next release notes, email offer (branch `single-licence`): the settings screen offers 5 short emails about a first sale once the setup wizard is done and a product is online. The card of the last wizard screen is gone, since nothing shows at installation any more. Since 2026-12-25 one offer serves every free Digi plugin of the site, following `DigiHold/docs/emails/plugin-optins.md`: nothing during the 3 days after the first visit of a Digi screen, one card at a time, and one answer in any of them closes it in all of them. The site option `digihold_email_offer` holds the state (`since`, `who`, `until`, `done`), and the last Digi plugin deleted from the site deletes it. Only administrators see the card, never while a Pro plugin of DigiHold is active, and nothing leaves the site before the box is ticked and the button clicked. The readme has its DigiHold entry in External services and its changelog line under 1.4.2.
- The notice that asked for a WordPress.org review is gone since 2026-12-25 (owner), because digihold.me asks once by email. The link in the footer of the screens stays. Its changelog line is under 1.4.2 of the readme.
