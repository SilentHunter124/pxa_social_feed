# Breaking change — Meta OAuth redirect URI

This extension update affects Facebook and Instagram logins via Meta on
**TYPO3 13.4 and 14.3**, even when the TYPO3 version stays the same.
Existing valid tokens remain usable. Without the new allowlist entry, the
next authorization or renewal can fail. The TYPO3 upgrade wizard cannot
change your Meta app settings.

## Before deployment

1. Open each affected Meta app and locate **Facebook Login → Settings →
   Valid OAuth Redirect URIs**.
2. Add the new URI alongside the old entries. For example, a site installed
   under `/cms/` changes from
   `https://example.org/cms/?eID=pxa_social_feed_fb_access_token&token=7`
   to `https://example.org/cms/?eID=pxa_social_feed_fb_access_token`.
   Remove only the final token parameter. Preserve the scheme, host, port,
   path and slash before the query string. Save the settings.
3. Repeat for each distinct site URL using that app. Keep the old entries
   for installations still running the previous code and for rollback.

## After deployment

1. Open the existing token in the TYPO3 Social Feed backend. Compare its
   displayed redirect URI with the saved entry exactly. Restart any login
   begun before deployment. The session now identifies the token through
   the single-use OAuth state. Callbacks containing a token ID are rejected.
2. In staging, use **Generate access token** on the existing record and
   grant access to the same pages. Verify the page is still selected in
   the feed configuration and run an import. Confirm the expected feed
   updates. Do not delete the configuration or reset database counters.
3. Remove obsolete entries only after all installations sharing the app
   have switched and the rollback window has closed.

## Token renewal and existing posts

Keep the backend token list open during login. After a successful save, the
login window signals the token list to refresh and closes. If the browser
blocks communication between windows, close the success page and use Refresh
in the token list. The backend and callback must share an origin for automatic
refresh.

Edit the existing configuration to change its token. Deletion is blocked
while it owns visible or hidden posts. To pause imports, disable the
configuration. This safeguard does not restore previously deleted posts.

## Rollback

Ensure the previous token-specific URIs are registered before restoring
the previous extension version. Start a fresh login from that version
if authorization is needed.
