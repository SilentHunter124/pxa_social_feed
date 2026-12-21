# Backend navigation regression on TYPO3 14

## Scope and reproduction

Branch: `codex/typo3-14`. The local fix commit is reported separately after commit.
This change only updates the extension's backend integration, regression tests
and documentation. It requires no schema or record migration.

The reported symptom was reproduced in a separate Composer installation with
TYPO3 **14.3.14**, PHP **8.6.1**, Testing Framework **9.7.0** and SQLite fixtures.
The consuming site's database, configuration and authenticated session were not
used. The synthetic administrator was in Live workspace `0` and was tested both
with and without system-maintainer status.

The regression test compares the real `ModuleRegistry`, `ModuleProvider` and the
HTML returned by the Core `ModuleMenuSidebarComponent`. For an administrator,
with English selected and no feed records, the results are:

| Check | Before (`user,group`) | After (`user`) |
| --- | --- | --- |
| Registry contains `tools_pxasocialfeed` | yes | yes |
| Resolved parent | `admin` | `admin` |
| Configured access gate exists | no | yes |
| `ModuleProvider::accessGranted()` | false | true |
| `ModuleProvider::getModule()` returns the module for this user | no | yes |
| `getModulesForModuleMenu()` includes the module | no | yes |
| Rendered sidebar links for this module | 0 | 1 |

The module is lost at the **access check inside ModuleProvider**, before the
sidebar is rendered. Registry presence alone does not establish access.

## Cause and correction

TYPO3 14 resolves the complete `access` value as one registered access gate.
The built-in gates include `user`, `admin` and `systemMaintainer`. The legacy
value `user,group` has no gate, so `accessGranted()` returns false, including for
administrators. The same provider controls direct module access.

`Configuration/Backend/Modules.php` now uses `'access' => 'user'`. The `user` gate
allows administrators and non-administrators with an explicit user or group
module permission. It does not grant every editor access. It also makes the
module available in the list of assignable user modules again.

The access correction preserves the module key `tools_pxasocialfeed` so existing
module permissions continue to match. Parent `tools`, position `after extensions`,
workspace setting `*`, route `/module/tools/PxaSocialFeedPxasocialfeed`, labels and
controller actions are unchanged. TYPO3 14 maps `tools` to `admin`. A missing
positioning anchor is ignored by Core ordering rather than dropping the module.
Leaving both settings unchanged while restoring navigation isolates the access
value as the cause of this reproduction.

A subsequent visual adjustment gives the module a dedicated theme-aware RSS
icon, with a 64-unit canvas, 12-unit protective spacing and 4-unit strokes.
Content-element and record icons keep their existing assets. See the
[Core module icon guide](https://typo3.github.io/TYPO3.Icons/guide/modules.html).
The adjusted icon was verified through Core SVG rendering and all 68 navigation
regression cases on TYPO3 14.3.14 / PHP 8.6.1.

Reference implementations for the exact target version:

- [Module configuration](https://docs.typo3.org/m/typo3/reference-coreapi/main/en-us/ApiOverview/Backend/BackendModules/ModuleConfiguration.html)
- [ModuleProvider::accessGranted()](https://github.com/TYPO3/typo3/blob/v14.3.14/typo3/sysext/backend/Classes/Module/ModuleProvider.php)
- [UserGate](https://github.com/TYPO3/typo3/blob/v14.3.14/typo3/sysext/backend/Classes/Module/AccessGate/UserGate.php)
- [ModuleRegistry ordering](https://github.com/TYPO3/typo3/blob/v14.3.14/typo3/sysext/backend/Classes/Module/ModuleRegistry.php)

## Regression coverage

`Tests/Functional/BackendModuleNavigationTest.php` adds **68 cases**:

- 16 navigation cases: administrator, system maintainer, editor with an explicit
  group module permission, and editor without permission; each with EN/DE
  language preferences and empty/existing records. Existing fixtures contain a
  synthetic token, configuration and four non-deleted content elements.
- 4 cases proving that explicit `options.hideModules` for the module or its
  parent still hides navigation without changing the underlying authorization.
- 48 management cases: overview, token edit and configuration edit for the same
  user/language/data combinations. Requests pass through the Core
  `BackendModuleValidator`; permitted requests reach the real Extbase
  controller, and rejected requests must never reach it.

The rendered TYPO3 14 menu is checked for the module identifier, label, generated
route and icon. With no tokens, configuration creation correctly displays the
existing no-tokens message. With records, the corresponding management forms
render. Synthetic credentials are not exposed in the overview. No form is
submitted by these tests.

DE checks use the German backend language preference and the extension's
available label fallback (`Social Feed`); no external translation pack is
installed. The TYPO3 13 run checks the provider and management pages but skips
the TYPO3 14-only sidebar component.

## Commands and results

In a fresh isolated checkout with PHP, Composer and SQLite support, select the
Core version for the run (no lockfile or dependencies are copied to the consuming
project):

```sh
# PHP 8.6.1 / TYPO3 14
composer update --with "typo3/cms-core:14.3.14" --with "typo3/testing-framework:9.7.0" --prefer-dist --no-interaction --no-progress
composer tests:all

# Separate checkout: PHP 8.2.35 / TYPO3 13
composer update --with "typo3/cms-core:13.4.42" --with "typo3/testing-framework:9.7.0" --prefer-dist --no-interaction --no-progress
composer tests:all

# Focused regression run
.Build/bin/phpunit -c Tests/FunctionalTests.xml Tests/Functional/BackendModuleNavigationTest.php

# Formatting check on PHP 8.2
.Build/bin/php-cs-fixer fix --dry-run --diff --config=.php-cs-fixer.dist.php Tests/Functional/BackendModuleNavigationTest.php
```

| Core | PHP | Syntax checks | Unit tests | Functional tests |
| --- | --- | --- | --- | --- |
| 14.3.14 | 8.6.1 | pass | 119 / 166 assertions | 134 / 942 assertions |
| 13.4.42 | 8.2.35 | pass | 119 / 166 assertions | 134 / 856 assertions |

Both suites pass. Existing functional coverage includes frontend rendering,
Scheduler task registration and persistence, provider imports with HTTP fixtures,
import deduplication and hidden-record retention. These are fixture imports;
a new import against live provider accounts has not been performed.

The actual SVG/sidebar render exposes one dependency deprecation on PHP 8.6:
`enshrined/svg-sanitize` **1.1.1**, `src/ElementReference/Subject.php:142`, uses
`spl_object_hash()`. This is not the navigation failure. No dependency source was
patched or warning suppressed; PHPUnit reports one deprecation in the TYPO3 14
functional run. The TYPO3 13 run has no reported test deprecations.

## Changed files and remaining acceptance

- `Configuration/Backend/Modules.php`: replace the invalid access value; use the
  dedicated module icon.
- `Configuration/Icons.php` and `Resources/Public/Icons/BE/module-social-feed.svg`:
  register the theme-aware menu icon separately from content and record icons.
- `Tests/Functional/BackendModuleNavigationTest.php`: regression coverage above.
- `Documentation/Backend-14-navigation.md`: cause, evidence and verification.
- `Documentation/Upgrade-14.3.md`: link to this investigation.
- `CHANGELOG.md`: record the backend fix.

The failure reproduces without site-specific configuration, so no project-side
change is needed to explain or fix it. A consuming site's effective User TSconfig
can still intentionally hide the module; the tests preserve that behavior.
No consuming-project files, Core/vendor source, productive records or tokens were
modified, and no live OAuth or provider requests were made.

After an approved push and a separate Composer update in the consuming project,
clear the TYPO3 caches and verify its actual backend navigation, theme and
permissions. Automated checks render Core HTML without a full browser session.
Check the overview and existing token/configuration edit pages without saving or
resetting credentials. Confirm that an unassigned editor still has no access.
