# Pixelant #

### Pxa Social Feed ###

Add Facebook, Instagram, Twitter, and YouTube feeds to your website.

**5.x development:** TYPO3 13.4 LTS and TYPO3 14.3 LTS.
PHP 8.2–8.5 is tested with both Core lines; PHP 8.6 is additionally tested with TYPO3 14.3.
See the [TYPO3 13.4 upgrade guide](Documentation/Upgrade-13.4.md),
[TYPO3 14.3 upgrade guide](Documentation/Upgrade-14.3.md) and
[changelog](CHANGELOG.md) before upgrading an existing installation.

**Breaking change for Meta OAuth on both TYPO3 versions.** Before deployment,
[register the new redirect URI](Documentation/Meta-OAuth-upgrade.md) for Facebook and Instagram
logins. Existing valid tokens remain usable.

[Official documentation](https://docs.typo3.org/p/pixelant/pxa-social-feed/master/en-us/)

### How to setup? ###

#### Install extension

Use composer to get extension.

    composer require pixelant/pxa-social-feed

#### Configure extension in TYPO3 backend

There are 4 main steps in order to get it to work:

* Configure access tokens and feeds configuration for Facebook, Instagram, Twitter and YouTube in BE module.  Read more about this on TYPO3 repository extension documentation.
* Include extension TypoScript.
* Add frontend plugin on page.
* Configure scheduler task.
