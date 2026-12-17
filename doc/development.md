# Development

## Binding basis

The binding basis for developing and reviewing RRZE WordPress plugins is the [RRZE specification](https://github.com/RRZE-Webteam/SPEC). Repository-specific instructions in `AGENTS.md` supplement these requirements but must not conflict with them.

Key rules for this plugin:

* Use WordPress APIs and multisite context; validate input, check permissions and nonces, and escape output only at the output point.
* Do not introduce complete network scans in regular admin or frontend requests. Model network-wide work as a bounded, resumable batch.
* Do not edit generated files directly. Change JavaScript and Sass in `src/`; build the results into `build/`.
* `src/sass/_settings.scss` contains custom properties only, no CSS classes. Classes go into the matching file in `widgets/`, `_icons.scss` or `_badges.scss`, or, if several pages share them, into a file in `global/` that `global/_global.scss` loads.
* Margins and paddings use only the spacing scale in `src/sass/_settings.scss` (`--rrze-msm-space-2` … `--rrze-msm-space-40`, named after the px size at the default root font size, values in `rem`) plus the special properties `--rrze-msm-space-overlap` (-1px), `--rrze-msm-modal-offset-top` (10vh), `--rrze-msm-space-text-half` (0.5em) and `--rrze-msm-widget-controls-space` (6rem, room for the widget move buttons). Only `0` and `auto` stay literal. Add a step to the scale instead of a one-off value.
* Font sizes use only the custom properties of the font size scale defined at the top of `src/sass/_settings.scss` (`--rrze-msm-font-size-2xs` … `--rrze-msm-font-size-5xl`, values in `rem`), never fixed `px` or `rem` values. Add a new step to the scale instead of a one-off value. Exception: icon fonts that must match WordPress core, such as the Dashicons in the admin bar.
* Fixed values and tuning parameters (colours and palettes, thresholds, time limits, delays, batch sizes, pattern and name lists) are defined only in `includes/Config.php`, with a short comment on purpose and origin, and read from there (`Config::CONSTANT` or a getter). Do not add such constants to widget, service or template classes. Identifiers stay in their class: hook, option, lock and meta key names, format versions and fixed category keys. The standalone test `config-fixed-values.php` fails if a class outside `Config.php` declares a numeric constant other than a version; structural counts that follow from the code are listed there explicitly. Constants are referenced by class name (`Config::CONSTANT`, `self::CONSTANT`), never through an object (`$object::CONSTANT`); `tests/Standalone/class-constant-references.php` checks that every reference to a plugin class constant resolves.
* New visible strings must use the `rrze-multisite-manager` text domain and update language files.
* Confirmation dialogs (`.rrze-msm-modal` with `role="dialog"`, `aria-modal` and `aria-labelledby`) are opened with `rrzeMsmOpenModal(modal, opener, initialFocus, onClose)` and closed with `rrzeMsmCloseModal(modal)` in `src/js/rrze-multisite-manager.js`: focus moves to the first control (usually the confirmation checkbox), Tab and Shift+Tab stay inside the dialog, Escape calls the dialog's own close function and the focus returns to the opener. New dialogs use these functions instead of only removing `hidden`.
* Results of searches and client-side filters are announced to screen readers with `rrzeMsmSpeak()` (wraps `wp.a11y.speak()` from WordPress Core; the admin script depends on `wp-a11y`). Use a static `role="status"`/`aria-live` region only where the status text stays visible on the page (e.g. progress of a bulk deletion or the full data cleanup). Announce counts, not every keystroke: table filters wait until typing pauses (`rrzeMsmAnnounceSiteTableFilter()`).
* New background processes require a clearly named hook, protected state, lock-expiry handling, and documentation in [Runtime state and scheduler](runtime-state.md).
* Log only through `LoggingService`: `error()` and `warning()` always, `info()` and `debug()` depending on the switches under **Settings > General > Debugging** (see [Settings](settings.md#logging)), `audit()` for events that must always be recorded (website deletion, uninstall). They emit the `rrze.log.*` actions of RRZE Log; do not call `error_log()` or `do_action('rrze.log.*')` directly.
* No arrow functions or anonymous functions in new or changed plugin code (tests may use them); hook callbacks are named methods. Callbacks declare only the parameters they use.

## Repository structure

| Path | Contents |
| --- | --- |
| `includes/` | PHP classes, services, schedulers, and widgets |
| `includes/Metrics/` | Metrics facade, implementation, caches, detail, storage-analysis, plugin/theme usage-index and runtime-diagnostics services |
| `includes/Analysis/` | Central analysis tables, content-analysis store and upgrade/maintenance lifecycle |
| `includes/Support/` | Atomic locks, worker budget, worker runtime statistics, shared widget markup (`WidgetMarkup`: stat tiles, notices, ranked bars) and other shared helpers |
| `includes/StorageAnalysisPage/` | Classes of the storage analysis page (context, permissions, URLs, header, tabs, cleanup categories, the configurable file table, file details, request handlers); the page controller is `includes/StorageAnalysisPage.php`. Unlike other pages, these classes build their markup themselves instead of using `templates/` |
| `templates/` | PHP templates for pages and widgets |
| `src/js/` | JavaScript source files |
| `src/sass/` | Sass source files: `_settings.scss` holds only custom properties (colours, status colours, font size scale, light and dark mode); `rrze-multisite-manager.scss` only loads the partials; `global/` holds styles shared by several admin pages (`_global.scss` loads `_base.scss`, `_navigation.scss`, `_settings-page.scss`, `_network-users.scss`, `_processes.scss`, `_storage-analysis-page.scss`, `_notices.scss`, `_dark-mode.scss`, `_responsive.scss`, in this order) and is loaded after the widgets so that page-level rules can override widget rules; `widgets/` holds widget styles; `_icons.scss` and `_badges.scss` hold icons and badges |
| `build/` | Generated JavaScript and CSS assets |
| `languages/` | POT, PO, and MO language files |
| `tests/` | WordPress PHPUnit tests (`tests/Unit/`) and isolated standalone regressions (`tests/Standalone/`) |
| `doc/` | Developer documentation |

## Build

`npm run dev` creates development assets, updates language files, synchronises the development version number, and generates `readme.txt`. Run this command after every completed code or documentation change.

Additional scripts:

| Command | Purpose |
| --- | --- |
| `npm run build` | Generate production assets and language files |
| `npm run prod` | Production build with version and `readme.txt` update |
| `npm run release` | Release build using the release version |
| `npm run watch` | Watch and regenerate development assets |
| `npm test` | Run PHPUnit when `vendor/bin/phpunit` is installed |

PHP tooling is installed with `composer install` (development dependencies only, in `vendor/`, which is ignored by Git and excluded from the language build):

| Command | Purpose |
| --- | --- |
| `composer lint` | `php -l` for plugin, templates, tests and scripts (`scripts/lint-php.php`) |
| `composer test:standalone` | All tests in `tests/Standalone/`, each in its own process; a test also fails on any PHP warning, notice or deprecation (`scripts/run-standalone-tests.php`) |
| `composer phpcs` | PHP_CodeSniffer with `phpcs.xml.dist` |
| `composer test` | PHPUnit suite in `tests/Unit/` (needs `WP_TESTS_DIR` and a disposable test database) |
| `composer check` | `lint`, `test:standalone` and `phpcs` in this order |

`phpcs.xml.dist` applies WordPress-Extra with all security and semantic sniffs (escaping, nonces, sanitising, prepared SQL, i18n with the text domain, prefixes, deprecated functions) and PHPCompatibilityWP from PHP 8.3. Pure formatting sniffs that contradict the RRZE standard (four spaces, K&R, camelCase, short arrays, no padding inside parentheses, `(int)$value`) are switched off, as SPEC §56 requires. Never run `phpcbf` with another formatting standard on this code. Since 1.4.18 `composer phpcs` reports no findings, so `composer check` must pass before a commit. Do not silence a finding without checking it: fix the code where possible; a justified exception gets `phpcs:ignore <sniff> -- <reason>` on the line before the statement. `phpcs:ignore` only covers the next line, so a statement spanning several lines is wrapped in `phpcs:disable <sniff> -- <reason>` / `phpcs:enable <sniff>` around exactly that statement. Interpolated table names in SQL are allowed only from `AnalysisStore::table()`, `$wpdb` properties or `get_blog_prefix()`, column and sort names only from fixed lists; everything else goes through `$wpdb->prepare()`. The `%i` placeholder is not used yet because the `prepare()` stubs of the standalone tests do not support it.

`readme.txt` is generated from `package.json`. `README.md` and files in `doc/` are manually maintained documentation.

### Deployment package

`.distignore` lists everything that does not belong on a web server: Git and CI files, `vendor/` and `node_modules/`, Composer and npm manifests, `src/`, `scripts/`, `tests/`, PHPCS/PHPUnit configuration, source maps, developer documentation (`doc/`, `README.md`, `CONTRIBUTING.md`), editor folders and the LLM work files. What remains is the runtime set: `rrze-multisite-manager.php`, `uninstall.php`, `includes/`, `templates/`, `build/` (CSS and JS without `.map`), `languages/`, `readme.txt` and `LICENSE`. The plugin uses no Composer packages at runtime. Build first (`npm run prod` or `npm run release`), then create the package with `wp dist-archive .` (WP-CLI package `wp-cli/dist-archive-command`) or copy with `rsync -a --delete --exclude-from=.distignore ./ <target>/rrze-multisite-manager/`. Add new development-only files to `.distignore`.

## Tests

Unit tests use the official WordPress PHPUnit test framework and require a disposable test database. `WP_TESTS_DIR` must point to the WordPress test library. The standalone regressions in `tests/Standalone/` run with plain PHP CLI (`php -d memory_limit=64M tests/Standalone/<file>.php`) and simulate WordPress and database boundaries; they do not replace integration tests against MySQL/MariaDB. Details are in [tests/README.md](../tests/README.md).

Never run tests against a production WordPress installation or database. New calculation, cache, scheduler, and cleanup logic should receive at least one regression test. If the local PHPUnit dependency is missing, document that the test was not run instead of presenting it as a successful test run.

## Translations

Translations are in `languages/`. Source strings in code are English and use the `rrze-multisite-manager` text domain.

The build invokes `scripts/build-languages.js`. For new or changed strings, the script updates the POT file and existing German PO and MO files. WP-CLI can be used for a manual rebuild:

```sh
wp i18n make-pot . languages/rrze-multisite-manager.pot --domain=rrze-multisite-manager --exclude=node_modules,build,.git
```

PO files can then be maintained, for example, with Loco Translate and compiled to MO files. Generated language files belong in the same change as the PHP, JavaScript, or template string that changed.

## Documentation maintenance

For new or renamed menu pages, create or update a file in `doc/` and link it from [doc/README.md](README.md). Document new persistent options, meta keys, transients, Cron hooks, locks, and AJAX endpoints additionally in [Runtime state and scheduler](runtime-state.md). When a background workflow or its state transitions change, update the matching flow diagram as well. Flow diagrams are standalone SVG files in `doc/` (for example `plugin-theme-usage-index-flow.svg`, `worker-budget-admission.svg`, `analysis-storage-lifecycle.svg`) and are embedded with Markdown image syntax; do not use Mermaid blocks. Keep the existing visual style (box colours for normal, phase, warning and stop states, 1240 px width) and include `<title>` and `<desc>` for accessibility.

### Central analysis schema changes

The nine central analysis tables are specified in [Runtime state and scheduler](runtime-state.md#central-analysis-tables). They use `$wpdb->base_prefix`, not a website prefix; every database operation must therefore constrain `network_id`, `blog_id`, and the relevant `run_id`.

When changing this schema:

1. Update `AnalysisStore::SCHEMA_VERSION`, the `dbDelta()` declarations, and `verifySchema()` together.
2. Preserve separate `shortcodes` and `blocks` tables and their phase checkpoints. Do not move large findings back to options, post types, or object-cache payloads.
3. Add or update isolated persistence regressions and, where possible, WordPress/MySQL integration coverage for upgrades and cleanup.
4. Document new columns, indexes, retention, and deletion behaviour in the central-schema section before shipping.

### Private operational records

Do not commit database-monitoring exports, internal hostnames or addresses, server identifiers, credentials, or installation-specific topology and capacity measurements. Public documentation describes the diagnostic functions and measurement procedures without actual infrastructure values. `LLM-WORKBOOK.md` and `LLM-CHANGELOG.md` in the plugin root are local-only planning files excluded by `.gitignore`; do not force-add them or link to them from published documentation.
