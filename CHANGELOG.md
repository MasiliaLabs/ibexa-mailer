# Changelog

All notable changes to `masilia/ibexa-mailer` are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/) (before 1.0, a minor version may contain breaking changes).

## [Unreleased]

## [1.0.0] - 2026-12-07

First stable version: identical to 1.0.0-rc.1, which nobody found a defect in. What the contracts (`src/contracts`), the configuration, the console commands, the routes, the policies and the assistant capabilities promise is now covered by Semantic Versioning: a break needs a new major version. The classes of `src/lib` and `src/bundle` are `@internal`. The details of the work are in the entry of 1.0.0-rc.1 below, and [UPGRADE.md](UPGRADE.md) says what to change when moving from the betas. A project that required the candidate with `^1.0@rc` can write `^1.0`.

## [1.0.0-rc.1] - 2026-12-06

First release candidate of 1.0: what the contracts (`src/contracts`), the configuration, the console commands, the routes, the policies and the assistant capabilities promise is meant to stay the same in 1.0, and only a defect found in the candidate changes it. The classes of `src/lib` and `src/bundle` are `@internal`. Install it with `composer require masilia/ibexa-mailer:^1.0@rc`; the stable 1.0.0 follows when nobody has found one. See [UPGRADE.md](UPGRADE.md) to move from the betas.

### Changed
- Requires `masilia/ibexa-admin-kit` `^1.0` (it was `^0.2`), `masilia/ibexa-sites` `^1.0` (it was `^0.3`) and PHP `^8.3` (it was `>=8.3`, which also allowed PHP 9). Update them together: `composer update masilia/ibexa-mailer masilia/ibexa-sites masilia/ibexa-admin-kit`, then rebuild the admin (`php bin/console ibexa:encore:compile`) and hard-reload the page. The admin scripts import the kit from its entry points; nothing changes on the page. The development dependency on `masilia/ibexa-ai` is `^3.1` (the first version that works with the kit 1.0).
- The tools of the CI come from Packagist (`masilia/ibexa-dev-tools` `^1.0`: no `repositories` entry is left), the shared workflows are pinned to a tag, the tests of the admin scripts run against the kit that Composer resolves (not a clone of it), the imports of the kit are checked, and the comparison with the previous version (`roave/backward-compatibility-check`) is informative for a pre-release.

## [0.1.0-beta.2] - 2026-11-30

### Changed
- README: the badges and the sections the other Masilia packages have (AI agent skill, the Masilia packages, compatibility, download); the install command is `composer require masilia/ibexa-mailer:^0.1@beta` while only betas exist.

## [0.1.0-beta.1] - 2026-11-30

First public version, a beta: the API of the contracts and the table `masilia_mail_transport` may still change before 0.1.0.

### Added
- First version: the mail transport of a project is set in the admin instead of `MAILER_DSN`. One transport per site of the registry of `masilia/ibexa-sites`, plus a default one; the DSN of the project stays as the fallback (`masilia_ibexa_mailer.fallback_dsn`, with `framework.mailer.dsn: 'masilia://default'`).
- The catalog of the transports of Symfony Mailer 7.4 (SMTP, Sendmail, PHP's `sendmail_path`, none, and the 20 bridges), each with its variants and fields; a bridge that is not installed shows its `composer require` and cannot be saved.
- The passwords and API keys are encrypted in the table `masilia_mail_transport` (libsodium, key `masilia_ibexa_mailer.encryption_key`, else derived from `kernel.secret`) and never given back by the page, the API, the console or the assistant.
- The admin page (Admin > Mail transport, policies `masilia_mailer/view` and `masilia_mailer/manage`): the scopes with the transport they really use and why, a form generated from the fields of the provider, and a test mail that can try the form before it is saved.
- Queued mail keeps its site: the scope travels with the message as a Messenger stamp, and a middleware on the default bus gives it to the worker.
- A transport that cannot be used (disabled, a bridge removed, secrets that cannot be decrypted, settings the provider refuses) is passed over and logged; the mail goes out by the next level.
- The console commands `masilia:mailer:status` and `masilia:mailer:test`.
- With `masilia/ibexa-ai`, the capabilities `mailer.list`, `mailer.configure` (refuses a secret) and `mailer.test`.

[Unreleased]: https://github.com/MasiliaLabs/ibexa-mailer/compare/1.0.0...HEAD
[1.0.0]: https://github.com/MasiliaLabs/ibexa-mailer/compare/1.0.0-rc.1...1.0.0
[1.0.0-rc.1]: https://github.com/MasiliaLabs/ibexa-mailer/compare/0.1.0-beta.2...1.0.0-rc.1
[0.1.0-beta.2]: https://github.com/MasiliaLabs/ibexa-mailer/compare/0.1.0-beta.1...0.1.0-beta.2
[0.1.0-beta.1]: https://github.com/MasiliaLabs/ibexa-mailer/releases/tag/0.1.0-beta.1
