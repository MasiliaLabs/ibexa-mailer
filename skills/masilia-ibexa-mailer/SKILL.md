---
name: masilia-ibexa-mailer
description: Set the mail transport of an Ibexa 5 project in the admin with masilia/ibexa-mailer (one transport per site of the ibexa-sites registry plus a default, on Symfony Mailer and its bridges - SMTP, SES, Mailgun, Brevo, Postmark, Sendgrid, Gmail..., encrypted credentials, fallback to MAILER_DSN, test mail, assistant capabilities mailer.list / mailer.configure / mailer.test). Use whenever the user talks about the mailer or SMTP settings in the admin instead of environment variables, MAILER_DSN, the mail provider of a site, a masilia:// DSN, `masilia:mailer:*` commands, mail that goes out by the wrong provider or not at all, or masilia/ibexa-mailer, even without the package name.
---

# masilia/ibexa-mailer

`framework.mailer.dsn` is `masilia://default`: a transport factory of this package answers that scheme, and for each message picks the transport of the **scope** (the site of the current siteaccess, or `default`) from the table `masilia_mail_transport`: the site's, else the default one, else `masilia_ibexa_mailer.fallback_dsn` (the old `MAILER_DSN`). Passwords and API keys are stored encrypted (`enc:v1:`) and are never shown by anything.

## Install
`composer require masilia/ibexa-mailer:^0.1@beta` (only betas exist until the first stable version); enable `MasiliaIbexaMailerBundle` (Flex does it, after `MasiliaIbexaAdminKitBundle`); import `@MasiliaIbexaMailerBundle/Resources/config/routes.yaml`; in `config/packages/mailer.yaml` set `framework.mailer.dsn: 'masilia://default'`; in `masilia_ibexa_mailer.yaml` set `fallback_dsn: '%env(MAILER_DSN)%'` and `encryption_key: '%env(default::MAILER_ENCRYPTION_KEY)%'` (`php -r 'echo base64_encode(random_bytes(32));'`); `doctrine:migrations:migrate`; `cache:clear` and `cache:pool:clear cache.redis`; `yarn ibexa-generate-tsconfig`; `bazinga:js-translation:dump public/assets --merge-domains`; `ibexa:encore:compile`; give a role `masilia_mailer/view` and `masilia_mailer/manage`. Needs `masilia/ibexa-admin-kit` and `masilia/ibexa-sites`. Install the Symfony bridge of the provider used (`composer require symfony/brevo-mailer`...). Inside DDEV prefix with `ddev exec`.

## Everyday work
- Admin > **Mail transport** (`/mailer`): the scopes, what each really goes through and why, the form of a transport (fields generated from the provider), a test mail (from a row: the transport in use; from the form: the transport as typed, not saved yet).
- `masilia:mailer:status` says which transport each scope uses and why not the one above. `masilia:mailer:test <to> [--site=<site>] [--from=<address>]` sends one test mail; `--from` defaults to the email of the site.
- Assistant (needs `masilia/ibexa-ai`): `mailer.list` (`scope`, `providers`), `mailer.configure` (provider, variant, non-secret `options`, `enabled`; approval card), `mailer.test` (approval card).

## Rules
- A **secret is typed on the page only**: `mailer.configure` refuses one, however it is given. Never ask for a password or an API key in the chat, and never put one in a command line or a file.
- A secret left empty in the form (or not given to `save()`) keeps the saved one, as long as the provider is the same.
- A transport that is off, or cannot be used (bridge not installed, secrets that cannot be decrypted, settings refused), is passed over: the mail goes out by the next level and the reason is shown (and logged at *error* when it is on but unusable). An error of the provider when it *sends* is not hidden.
- Code uses `Masilia\Contracts\IbexaMailer` (`TransportRegistry`, `ProviderCatalog`, `MailerStatus`, `TestMailer`), never the table; mail is sent with `MailerInterface` as before.

## Troubleshooting
- "The "masilia" scheme is not supported": the bundle is not enabled or the cache is stale (`cache:clear`, `cache:pool:clear cache.redis`); the factory is the service tagged `mailer.transport_factory`.
- Mail goes out by the wrong provider: `masilia:mailer:status`. A site with no transport of its own uses the default one; a site that is "disabled" too. The siteaccess must be in the registry of `masilia/ibexa-sites`, else the default scope is used.
- A queued mail uses the default transport: the worker needs `SiteScopeMiddleware` on the bus the mailer uses (it is added to `messenger.bus.default` only).
- Saved secrets are "not set" after a deploy: the encryption key changed (`APP_SECRET` when `MAILER_ENCRYPTION_KEY` is empty). Type them again on the page; set `MAILER_ENCRYPTION_KEY`.
- A provider is greyed or "(not installed)": `composer require` the bridge the page names.
- After SQL changes or restores, clear `cache:pool:clear cache.app` (the transports are cached there, encrypted).
