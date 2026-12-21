# Upgrade to TYPO3 14.3

This development line supports **TYPO3 13.4 LTS and 14.3 LTS**. PHP 8.2–8.5 is
tested with both Core lines; PHP 8.6 is additionally tested with TYPO3 14.3.
Use the current security patch of the selected Core and PHP versions. This branch
is not a published extension release.

**Breaking change for Meta OAuth on both TYPO3 versions.** Before deployment,
[register the new redirect URI](Meta-OAuth-upgrade.md) for Facebook and Instagram
logins. Existing valid tokens remain usable.

## Preparation

1. Upgrade an existing site to TYPO3 13.4 first. Complete its Core wizards and the
   Social Feed content-element migration described in [Upgrade to TYPO3 13.4](Upgrade-13.4.md).
2. Rehearse the next upgrade on a copy of the real database, files and site
   configuration. Back up the database, file storage, configuration, Composer
   files and previous application image before changing production.
3. Pause editing and scheduled imports for the maintenance window. Deploy TYPO3
   14.3 and this compatible extension version from a reviewed Composer lockfile.
   Composer runs in the build environment; it is not required in the live web
   container. Do not run database migrations against production during a build.
4. Keep `typo3/cms-scheduler` and `typo3/cms-install` installed and active. The
   Social Feed task class must be available when the Core converts old task data.

## UI upgrade after deploying the application

Use a system maintainer account with access to the maintenance and upgrade tools.
Module locations and labels can differ with the backend language and Core version.

1. Open **Maintenance** and run **Flush TYPO3 and PHP Cache**.
2. Run **Analyze Database Structure**. Apply required additions and changes before
   the wizards. Postpone deletion of obsolete tables and columns until migration
   and acceptance are complete.
3. Run the required **Core Upgrade Wizards**. In particular, complete
   **Migrate the contents of the tx_scheduler_task database table into a more
   structured form.** (`schedulerDatabaseStorageMigration`) when offered.
4. Open every existing Social Feed task. Check its selected configurations,
   all-configurations checkbox, notification recipient, sender, timing and enabled
   state. Save it through the native Scheduler form if changes are needed.
5. Clear TYPO3/PHP caches again and review the remaining database and status
   reports. Then perform the site checks below before re-enabling scheduled work.

Fresh TYPO3 14 installations do not have the old `tt_content.list_type` column.
The Social Feed plugin wizard detects this and does not query a missing column.
When a database still retains old plugin records and that column, the wizard
continues to migrate them. Complete the 13.4 plugin conversion before removing
legacy columns.

## Scheduler storage and existing tasks

TYPO3 14 uses the native FormEngine/Scheduler integration for the import task.
The extension adds these fields to `tx_scheduler_task`:

- `pxasocialfeed_configs`
- `pxasocialfeed_run_all_configs`
- `pxasocialfeed_receiver_email`
- `pxasocialfeed_sender_email`

The SQL definitions also exist on TYPO3 13 so both versions share a stable schema;
the TYPO3 13 task UI and serialized task properties remain in use there. The
configuration-selection column is nullable, allowing old Core task inserts to
continue without setting the new fields.

On TYPO3 14 the Core Scheduler wizard maps the task parameters to their native
columns. The task accepts the previous property names and the new column names,
normalizes CSV or array configuration selections, and preserves the all-configs
flag and mail addresses. Existing parameter JSON takes precedence over newly
added empty column defaults during the transition. Keep the task class installed
until the Core migration has finished and every task has been checked.

## Integration and template compatibility

- Backend navigation uses the supported `user` access gate while retaining the
  module key and existing user/group module permissions. See the
  [backend navigation investigation](Backend-14-navigation.md) for the TYPO3 14
  failure trace, regression coverage and remaining site acceptance.
- The frontend content type, AJAX page type and parameter namespace introduced
  for TYPO3 13 remain unchanged. Existing site template overrides still need a
  browser check against Fluid 5 and the target Core stylesheet.
- Backend previews accept both TYPO3 13 arrays and TYPO3 14 record objects and use
  raw FlexForm values for their configuration selection.
- FAL uses `StorageRepository` to locate the default storage. Verify a writable
  default image storage and run an actual import with images.
- The original frontend lookup visibility is preserved. Import lookups include
  hidden records and reuse pending records so repeated API IDs are not inserted
  twice; intentional separation between storage folders remains intact.
- Token and configuration saves keep their custom validators in both Core lines.
  Validation is configured through action initialization instead of deprecated
  method attributes.
- On both TYPO3 13 and 14, register the exact redirect shown in the token
  editor in Meta's Valid OAuth Redirect URIs before renewing credentials.
  For a root installation use `https://example.org/?eID=pxa_social_feed_fb_access_token`.
  Preserve the site's host, port and path prefix. Remove the old token-specific
  URLs after switching all installations. Restart any login already in progress.
  The session maps the single-use OAuth state to the token.
- Renew the existing parent token and grant access to the same pages. Returned
  pages keep their record IDs, visibility and configuration links. Pages omitted
  by Meta keep their previous credentials and may need a new grant. If a link
  was already broken, edit the configuration, select the correct page token,
  save and verify the import. No database counter changes are needed.
  Custom overrides of `processRequest()` must accept the third argument
  `int $tokenUid`. Overrides of `consumeState()` now return the UID or null.
  Existing custom overrides of `buildRedirectUrl()` must accept its optional
  PSR-7 request argument.
- Package metadata is available in Composer for TYPO3 14. `ext_emconf.php` remains
  for TYPO3 13; keep its version and `extra.typo3/cms.version` aligned for releases.

## Verification on 18 December 2026

All runs used isolated TYPO3 bootstraps, SQLite databases and HTTP provider fixtures.

| Core | PHP | Dependencies | Unit tests | Functional tests |
| --- | --- | --- | --- | --- |
| 13.4.42 | 8.2.35 | Lowest secure resolvable | 119 / 166 assertions | 66 / 468 assertions |
| 14.3.14 | 8.5.12 | Current | 119 / 166 assertions | 66 / 474 assertions |
| 14.3.14 | 8.6.1 | Current | 119 / 166 assertions | 66 / 474 assertions |

The lowest-dependency TYPO3 13 run emits the already documented PHP deprecation
from `webmozart/assert` about `static` in callables. The recorded current-dependency TYPO3 14 runs have no test
deprecations. The matrix covers backend rendering and valid/invalid saves,
normalized callback URLs for frontend/backend entry points and subdirectories,
legacy/current Scheduler parameter round-trips, native Core task persistence,
plugin conversion with and without a legacy column, all provider imports, hidden
record retention and duplicate IDs.

CI runs both Core lines on PHP 8.2–8.5, lowest dependencies on PHP 8.2 for each Core
line, plus TYPO3 14 on PHP 8.6. Backend JavaScript checks run in a separate Node job.

## Site acceptance and rollback

Verify the real site in the backend and frontend, its template overrides, provider
logins, permissions and a scheduled image import. Check task notifications, forms,
downloads and mail transport before resuming editing and scheduling. Fixtures do
not establish access to live provider accounts or app permissions.

After database migration, restore the corresponding database, files,
configuration and previous image together for rollback. Replacing the image alone
is insufficient.
