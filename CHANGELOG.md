# Changelog

## 5.0.0 — Unreleased

### Breaking change — Meta OAuth redirect URI

Facebook and Instagram integrations using Meta OAuth on TYPO3 13.4 or 14.3
must register the [new callback URI](Documentation/Meta-OAuth-upgrade.md)
before the next login or token renewal. The old `&token=…` callback is rejected.
Existing valid tokens remain usable.

### Changed

- Block deletion of feed configurations that still have visible or hidden
  posts. Empty configurations can still be removed. Existing deleted records
  are not restored automatically.
- Use the TYPO3 page browser on both Core versions without importing removed
  Bootstrap exports. Successful Meta logins notify the token list using a
  same-origin BroadcastChannel and close the login window.

- Renew page tokens in place and protect parent tokens referenced through page configurations.

- Support TYPO3 14.3 LTS alongside 13.4 and add PHP 8.6 to the TYPO3 14 test matrix.
- Use Fluid 5-compatible ViewHelpers, the typed record API in backend previews,
  current FAL storage lookup and explicit Composer package metadata.
- Register the import task with native Scheduler fields on TYPO3 14 while retaining
  the legacy TYPO3 13 UI and accepting both old and new parameter formats.
- Build OAuth callback URLs from the normalized PSR-7 request, retaining backend,
  frontend, subdirectory and port handling. Preserve custom action validation
  across both Core versions without deprecated attribute constructor forms.

- Target TYPO3 13.4 LTS and PHP 8.2–8.5; retain TYPO3 11/12 on the 4.x line.
- Port administration, dependency injection, models, DBAL queries, TCA,
  FlexForms, preview, scheduler and Fluid helpers to the TYPO3 13 APIs.
- Register a dedicated Social Feed content type and separate AJAX plugin.
  Include an upgrade wizard preserving existing content and load-mode settings.
- Modernize backend JavaScript and migrate tests to TYPO3 Testing Framework 9
  and PHPUnit 11, with SQLite integration tests and a PHP/dependency CI matrix.

### Fixed

- Use a dedicated theme-aware RSS icon with standard module spacing in the
  backend navigation. Keep the content-element and record icons unchanged.

- Restore TYPO3 14 backend navigation and management access by using the supported
  `user` module access gate while preserving existing module permissions.

- Reuse newly queued feed records when a provider response repeats an external
  identifier before persistence. Keep the existing storage-folder scope.
- Update hidden feed records in place during imports while retaining their hidden
  flag and the frontend visibility filters.

- Restore Bootstrap 5 backend tabs and readable token-status alerts. Show a
  separate message when Facebook provides no expiration date, and remove the
  nested regeneration button.
- Mask stored credentials in the token overview for every provider.
- Pass token strings to the typed Facebook provider API when opening the backend
  with existing Facebook/Instagram tokens. Use the provider's returned expiration
  instead of assuming another 60 days, and skip empty-token lookups.

- Restore backend module rendering, page selection, confirmations and editor
  group filtering after removal of legacy TYPO3 APIs.
- Repair Twitter v2 construction/events and Facebook page-token selection.
  Handle optional provider fields and reuse imported FAL images correctly.
- Render text-only cards, Twitter v2 icons and dates with Fluid 4.
- Escape imported message HTML and validate token-specific OAuth state; return
  PSR-7 callback responses without disclosing access tokens.

See [the upgrade and verification guide](Documentation/Upgrade-13.4.md) for
breaking configuration changes, executed checks and required site acceptance.
