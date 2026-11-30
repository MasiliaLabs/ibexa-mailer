<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Provider;

use Masilia\Contracts\IbexaMailer\ProviderField as F;

/**
 * Every transport of Symfony Mailer 7.4: the ones of the component and its bridges. The schemes and the fields are read from each
 * transport factory (which parts of the DSN it requires, which options it reads).
 *
 * A bridge that is not installed has no class to read from, which is why this is written down: the admin has to show it, with the
 * command that installs it.
 *
 * @internal
 */
final class ProviderDefinitions
{
    private const string BRIDGE = 'Symfony\\Component\\Mailer\\Bridge\\%1$s\\Transport\\%2$sTransportFactory';
    private const string PACKAGE_PREFIX = 'symfony/';

    /** @return list<ProviderSpec> */
    public static function all(): array
    {
        $api = ['api'];
        $smtp = ['smtp'];
        $http = ['api', 'https'];

        return [
            new ProviderSpec('smtp', 'SMTP', '', \Symfony\Component\Mailer\Transport\Smtp\EsmtpTransportFactory::class, ['smtp' => 'smtp', 'smtps' => 'smtps'], [
                new F('host', F::ROLE_HOST, required: true),
                new F('port', F::ROLE_PORT, F::TYPE_NUMBER),
                new F('username', F::ROLE_USER),
                new F('password', F::ROLE_PASSWORD, secret: true),
                new F('verify_peer', F::ROLE_OPTION, F::TYPE_BOOL, default: '1'),
                new F('local_domain', F::ROLE_OPTION),
            ]),
            new ProviderSpec('sendmail', 'Sendmail', '', \Symfony\Component\Mailer\Transport\SendmailTransportFactory::class, ['sendmail' => 'sendmail'], [
                new F('command', F::ROLE_OPTION, default: '/usr/sbin/sendmail -bs'),
            ]),
            new ProviderSpec('native', 'PHP sendmail_path', '', \Symfony\Component\Mailer\Transport\NativeTransportFactory::class, ['native' => 'native'], []),
            new ProviderSpec('null', 'None (mail is dropped)', '', \Symfony\Component\Mailer\Transport\NullTransportFactory::class, ['null' => 'null'], []),

            self::bridge('gmail', 'Gmail', 'Google\\Gmail', 'google-mailer', ['smtp' => 'gmail+smtp'], [
                new F('username', F::ROLE_USER, required: true),
                new F('password', F::ROLE_PASSWORD, secret: true, required: true),
            ]),
            self::bridge('ses', 'Amazon SES', 'Amazon\\Ses', 'amazon-mailer', ['smtp' => 'ses+smtp', 'api' => 'ses+api', 'https' => 'ses+https'], [
                new F('access_key_id', F::ROLE_USER, required: true),
                new F('secret_access_key', F::ROLE_PASSWORD, secret: true, required: true),
                new F('region', F::ROLE_OPTION, default: 'eu-west-1'),
                new F('session_token', F::ROLE_OPTION, secret: true, variants: $http),
                new F('host', F::ROLE_HOST),
                new F('port', F::ROLE_PORT, F::TYPE_NUMBER, variants: $http),
            ]),
            self::bridge('mailgun', 'Mailgun', 'Mailgun', 'mailgun-mailer', ['api' => 'mailgun+api', 'https' => 'mailgun+https', 'smtp' => 'mailgun+smtp'], [
                new F('api_key', F::ROLE_USER, secret: true, required: true, variants: $http),
                new F('domain', F::ROLE_PASSWORD, required: true, variants: $http),
                new F('smtp_username', F::ROLE_USER, required: true, variants: $smtp),
                new F('smtp_password', F::ROLE_PASSWORD, secret: true, required: true, variants: $smtp),
                new F('region', F::ROLE_OPTION),
                new F('host', F::ROLE_HOST, variants: $http),
                new F('port', F::ROLE_PORT, F::TYPE_NUMBER, variants: $http),
            ]),
            self::bridge('postmark', 'Postmark', 'Postmark', 'postmark-mailer', ['api' => 'postmark+api', 'smtp' => 'postmark+smtp'], [
                new F('server_token', F::ROLE_USER, secret: true, required: true),
                new F('message_stream', F::ROLE_OPTION),
                new F('host', F::ROLE_HOST, variants: $api),
                new F('port', F::ROLE_PORT, F::TYPE_NUMBER, variants: $api),
            ]),
            self::bridge('sendgrid', 'Sendgrid', 'Sendgrid', 'sendgrid-mailer', ['api' => 'sendgrid+api', 'smtp' => 'sendgrid+smtp'], [
                new F('api_key', F::ROLE_USER, secret: true, required: true),
                new F('region', F::ROLE_OPTION),
                new F('host', F::ROLE_HOST, variants: $api),
                new F('port', F::ROLE_PORT, F::TYPE_NUMBER, variants: $api),
            ]),
            self::bridge('brevo', 'Brevo', 'Brevo', 'brevo-mailer', ['api' => 'brevo+api', 'smtp' => 'brevo+smtp'], [
                new F('api_key', F::ROLE_USER, secret: true, required: true, variants: $api),
                new F('smtp_username', F::ROLE_USER, required: true, variants: $smtp),
                new F('smtp_password', F::ROLE_PASSWORD, secret: true, required: true, variants: $smtp),
                new F('host', F::ROLE_HOST, variants: $api),
                new F('port', F::ROLE_PORT, F::TYPE_NUMBER, variants: $api),
            ]),
            self::bridge('mailjet', 'Mailjet', 'Mailjet', 'mailjet-mailer', ['api' => 'mailjet+api', 'smtp' => 'mailjet+smtp'], [
                new F('public_key', F::ROLE_USER, required: true),
                new F('private_key', F::ROLE_PASSWORD, secret: true, required: true),
                new F('sandbox', F::ROLE_OPTION, F::TYPE_BOOL, variants: $api),
                new F('host', F::ROLE_HOST, variants: $api),
            ]),
            self::bridge('mandrill', 'Mandrill (Mailchimp)', 'Mailchimp\\Mandrill', 'mailchimp-mailer', ['api' => 'mandrill+api', 'https' => 'mandrill+https', 'smtp' => 'mandrill+smtp'], [
                new F('api_key', F::ROLE_USER, secret: true, required: true, variants: $http),
                new F('smtp_username', F::ROLE_USER, required: true, variants: $smtp),
                new F('smtp_password', F::ROLE_PASSWORD, secret: true, required: true, variants: $smtp),
                new F('host', F::ROLE_HOST, variants: $http),
                new F('port', F::ROLE_PORT, F::TYPE_NUMBER, variants: $http),
            ]),
            self::bridge('mailersend', 'MailerSend', 'MailerSend', 'mailer-send-mailer', ['api' => 'mailersend+api', 'smtp' => 'mailersend+smtp'], [
                new F('api_token', F::ROLE_USER, secret: true, required: true, variants: $api),
                new F('smtp_username', F::ROLE_USER, required: true, variants: $smtp),
                new F('smtp_password', F::ROLE_PASSWORD, secret: true, required: true, variants: $smtp),
                new F('host', F::ROLE_HOST, variants: $api),
                new F('port', F::ROLE_PORT, F::TYPE_NUMBER, variants: $api),
            ]),
            self::bridge('resend', 'Resend', 'Resend', 'resend-mailer', ['api' => 'resend+api', 'smtp' => 'resend+smtp'], [
                new F('api_key', F::ROLE_USER, secret: true, required: true, variants: $api),
                new F('smtp_api_key', F::ROLE_PASSWORD, secret: true, required: true, variants: $smtp),
                new F('host', F::ROLE_HOST, variants: $api),
                new F('port', F::ROLE_PORT, F::TYPE_NUMBER, variants: $api),
            ]),
            self::bridge('scaleway', 'Scaleway', 'Scaleway', 'scaleway-mailer', ['api' => 'scaleway+api', 'smtp' => 'scaleway+smtp'], [
                new F('project_id', F::ROLE_USER, required: true),
                new F('token', F::ROLE_PASSWORD, secret: true, required: true),
                new F('region', F::ROLE_OPTION, variants: $api),
                new F('host', F::ROLE_HOST, variants: $api),
                new F('port', F::ROLE_PORT, F::TYPE_NUMBER, variants: $api),
            ]),
            self::bridge('azure', 'Azure Communication Services', 'Azure', 'azure-mailer', ['api' => 'azure+api'], [
                new F('resource_name', F::ROLE_USER, required: true),
                new F('api_key', F::ROLE_PASSWORD, secret: true, required: true),
                new F('api_version', F::ROLE_OPTION, default: '2023-03-31'),
                new F('disable_tracking', F::ROLE_OPTION, F::TYPE_BOOL),
                new F('host', F::ROLE_HOST),
            ]),
            self::bridge('infobip', 'Infobip', 'Infobip', 'infobip-mailer', ['api' => 'infobip+api', 'smtp' => 'infobip+smtp'], [
                new F('api_key', F::ROLE_USER, secret: true, required: true),
                new F('host', F::ROLE_HOST, required: true, variants: $api),
            ]),
            self::bridge('mailpace', 'MailPace', 'MailPace', 'mail-pace-mailer', ['api' => 'mailpace+api', 'smtp' => 'mailpace+smtp'], [
                new F('api_token', F::ROLE_USER, secret: true, required: true),
                new F('host', F::ROLE_HOST, variants: $api),
                new F('port', F::ROLE_PORT, F::TYPE_NUMBER, variants: $api),
            ]),
            self::bridge('mailomat', 'Mailomat', 'Mailomat', 'mailomat-mailer', ['api' => 'mailomat+api', 'smtp' => 'mailomat+smtp'], [
                new F('api_key', F::ROLE_USER, secret: true, required: true, variants: $api),
                new F('smtp_username', F::ROLE_USER, required: true, variants: $smtp),
                new F('smtp_password', F::ROLE_PASSWORD, secret: true, required: true, variants: $smtp),
                new F('host', F::ROLE_HOST, variants: $api),
                new F('port', F::ROLE_PORT, F::TYPE_NUMBER, variants: $api),
            ]),
            self::bridge('postal', 'Postal', 'Postal', 'postal-mailer', ['api' => 'postal+api'], [
                new F('host', F::ROLE_HOST, required: true),
                new F('port', F::ROLE_PORT, F::TYPE_NUMBER),
                new F('api_token', F::ROLE_PASSWORD, secret: true, required: true),
            ]),
            self::bridge('sweego', 'Sweego', 'Sweego', 'sweego-mailer', ['api' => 'sweego+api', 'smtp' => 'sweego+smtp'], [
                new F('api_key', F::ROLE_USER, secret: true, required: true, variants: $api),
                new F('host', F::ROLE_HOST, required: true, variants: $smtp),
                new F('port', F::ROLE_PORT, F::TYPE_NUMBER, required: true, variants: $smtp),
                new F('smtp_username', F::ROLE_USER, required: true, variants: $smtp),
                new F('smtp_password', F::ROLE_PASSWORD, secret: true, required: true, variants: $smtp),
            ]),
            self::bridge('mailtrap', 'Mailtrap', 'Mailtrap', 'mailtrap-mailer', ['api' => 'mailtrap+api', 'smtp' => 'mailtrap+smtp', 'sandbox' => 'mailtrap+sandbox'], [
                new F('token', F::ROLE_USER, secret: true, required: true),
                new F('inboxId', F::ROLE_OPTION, required: true, variants: ['sandbox']),
                new F('host', F::ROLE_HOST, variants: ['api', 'sandbox']),
                new F('port', F::ROLE_PORT, F::TYPE_NUMBER, variants: ['api', 'sandbox']),
            ]),
            self::bridge('microsoft_graph', 'Microsoft Graph', 'MicrosoftGraph', 'microsoft-graph-mailer', ['api' => 'microsoftgraph+api'], [
                new F('client_id', F::ROLE_USER, required: true),
                new F('client_secret', F::ROLE_PASSWORD, secret: true, required: true),
                new F('tenantId', F::ROLE_OPTION, required: true),
                new F('authEndpoint', F::ROLE_OPTION),
                new F('noSave', F::ROLE_OPTION, F::TYPE_BOOL),
                new F('host', F::ROLE_HOST),
            ]),
            self::bridge('ahasend', 'AhaSend', 'AhaSend', 'aha-send-mailer', ['api' => 'ahasend+api', 'smtp' => 'ahasend+smtp'], [
                new F('api_key', F::ROLE_USER, secret: true, required: true, variants: $api),
                new F('smtp_username', F::ROLE_USER, required: true, variants: $smtp),
                new F('smtp_password', F::ROLE_PASSWORD, secret: true, required: true, variants: $smtp),
                new F('host', F::ROLE_HOST, variants: $api),
                new F('port', F::ROLE_PORT, F::TYPE_NUMBER, variants: $api),
            ]),
        ];
    }

    /**
     * @param string                $bridge   the name of the bridge (`Brevo`), or `Bridge\Name` when the factory is not named after the bridge
     *                                        (`Amazon\Ses`: the factory is `SesTransportFactory` of the bridge `Amazon`)
     * @param array<string, string> $variants
     * @param list<F>               $fields
     */
    private static function bridge(string $key, string $label, string $bridge, string $package, array $variants, array $fields): ProviderSpec
    {
        [$namespace, $name] = str_contains($bridge, '\\') ? explode('\\', $bridge, 2) : [$bridge, $bridge];

        return new ProviderSpec($key, $label, self::PACKAGE_PREFIX.$package, sprintf(self::BRIDGE, $namespace, $name), $variants, $fields);
    }
}
