# Changelog

All notable changes to `masilia/ibexa-mailer` are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/) (before 1.0, a minor version may contain breaking changes).

## [Unreleased]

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

[Unreleased]: https://github.com/MasiliaLabs/ibexa-mailer/compare/0.1.0-beta.2...HEAD
[0.1.0-beta.2]: https://github.com/MasiliaLabs/ibexa-mailer/compare/0.1.0-beta.1...0.1.0-beta.2
[0.1.0-beta.1]: https://github.com/MasiliaLabs/ibexa-mailer/releases/tag/0.1.0-beta.1
