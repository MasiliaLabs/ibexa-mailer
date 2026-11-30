<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Capability;

use Masilia\Contracts\IbexaAi\Os\AbstractCapability;
use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Preview;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\Contracts\IbexaMailer\InvalidTransportConfig;
use Masilia\Contracts\IbexaMailer\ProviderCatalog;
use Masilia\Contracts\IbexaMailer\TransportConfig;
use Masilia\Contracts\IbexaMailer\TransportRegistry;
use Masilia\IbexaMailer\Provider\DsnBuilder;

/**
 * Sets the mail transport of a scope, with what is not secret. A password or an API key is refused: it would travel through the chat
 * and be kept in its audit. The administrator types it on the mailer page; what is already saved there is kept.
 *
 * @internal
 */
final class MailerConfigureCapability extends AbstractCapability
{
    private const string PAGE = 'the mailer page of the admin (Admin > Mail transport)';

    public function __construct(
        private readonly TransportRegistry $registry,
        private readonly ProviderCatalog $catalog,
        private readonly DsnBuilder $dsnBuilder,
        private readonly ScopeNames $names,
    ) {
    }

    public function name(): string
    {
        return 'mailer.configure';
    }

    public function summary(): string
    {
        return 'Set the mail transport of the default scope or of a site (no password or API key: those are typed in the admin).';
    }

    public function description(): string
    {
        return 'Sets the transport of a scope: scope is "default" or the identifier of a site; provider and variant are keys given by '
            .'mailer.list with providers set to true; options holds the fields that are not secret (host, port, username, region...), '
            .'by key; enabled turns it on or off (a site whose transport is off sends through the default one). Secrets (passwords, API '
            .'keys) can NOT be given here: they must not go through the chat. They are typed on '.self::PAGE.'; a secret that is already '
            .'saved for the same provider is kept. A provider that needs a secret that is not saved yet is refused, with the words to give '
            .'to the person. A provider that is not installed is refused, with the Composer command that installs it. The test mail '
            .'(mailer.test) tells whether it works.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['scope', 'provider', 'variant'],
            'properties' => [
                'scope' => ['type' => 'string', 'description' => '"default" or the identifier of a site'],
                'provider' => ['type' => 'string', 'description' => 'A provider key from mailer.list (smtp, ses, brevo...)'],
                'variant' => ['type' => 'string', 'description' => 'The way to connect: smtp, api...'],
                'options' => ['type' => 'object', 'description' => 'The fields that are not secret, by key', 'additionalProperties' => ['type' => 'string']],
                'enabled' => ['type' => 'boolean', 'description' => 'On or off; on when not given'],
            ],
        ];
    }

    public function risk(): Risk
    {
        return Risk::WRITE;
    }

    public function requires(): array
    {
        return [['masilia_mailer', 'manage']];
    }

    public function examples(): array
    {
        return [['description' => 'Use a local SMTP catcher for the default scope', 'arguments' => ['scope' => 'default', 'provider' => 'smtp', 'variant' => 'smtp', 'options' => ['host' => '127.0.0.1', 'port' => '1025', 'verify_peer' => '0']]]];
    }

    public function validate(array $arguments): ?string
    {
        if (isset($arguments['secrets'])) {
            return 'A secret cannot be given here: it would go through the chat. Ask the person to type it on '.self::PAGE.'.';
        }
        $scope = $this->names->scopeOf((string) ($arguments['scope'] ?? ''));
        if ($scope === null) {
            return sprintf('There is no site "%s": use "default" or one of %s.', (string) ($arguments['scope'] ?? ''), implode(', ', $this->names->all()));
        }
        $provider = $this->catalog->find((string) ($arguments['provider'] ?? ''));
        if ($provider === null || !isset($provider->variants[(string) ($arguments['variant'] ?? '')])) {
            return $provider === null
                ? sprintf('Unknown provider "%s" (mailer.list with providers lists them).', (string) ($arguments['provider'] ?? ''))
                : sprintf('%s has no variant "%s": %s.', $provider->label, (string) ($arguments['variant'] ?? ''), implode(', ', array_keys($provider->variants)));
        }
        if (!$provider->installed) {
            return sprintf('%s is not installed: ask the person to run "composer require %s", then try again.', $provider->label, $provider->package);
        }
        $config = $this->configOf($scope, $arguments);
        foreach ($provider->fieldsOf($config->variant) as $field) {
            if ($field->secret && isset($config->options[$field->key])) {
                return sprintf('"%s" is a secret: it cannot be given here. Ask the person to type it on %s.', $field->key, self::PAGE);
            }
        }

        // The secrets that are saved count as given (this is what saving does); the others, when required, are what only a person can add.
        $saved = $this->registry->find($scope);
        $set = $saved !== null && $saved->provider === $config->provider ? $saved->secretsSet : [];
        $problems = $this->dsnBuilder->problems($config, array_fill_keys($set, 'saved'));
        foreach ($problems as $problem) {
            $field = array_values(array_filter($provider->fields, static fn ($candidate): bool => $candidate->key === $problem['path']))[0] ?? null;
            if ($field !== null && $field->secret) {
                return sprintf('%s needs "%s", a secret that is not saved yet: ask the person to type it on %s, then turn the transport on.', $provider->label, $field->key, self::PAGE);
            }
        }

        return $problems === [] ? null : implode(' ', array_map(static fn (array $problem): string => sprintf('%s: %s', $problem['path'], $problem['message']), $problems));
    }

    public function preview(array $arguments): Preview
    {
        $scope = $this->names->scopeOf((string) ($arguments['scope'] ?? '')) ?? TransportConfig::DEFAULT_SCOPE;
        $config = $this->configOf($scope, $arguments);
        $rows = [['Scope', ScopeNames::nameOf($scope)], ['Provider', sprintf('%s (%s)', $config->provider, $config->variant)]];
        foreach ($config->options as $key => $value) {
            $rows[] = [$key, $value];
        }
        $rows[] = ['Enabled', $config->enabled ? 'yes' : 'no'];

        return new Preview('Set the mail transport', $rows, ['The mail of this scope goes through it as soon as it is saved. Secrets already saved are kept.']);
    }

    public function execute(array $arguments): CapabilityResult
    {
        $scope = $this->names->scopeOf((string) $arguments['scope']) ?? TransportConfig::DEFAULT_SCOPE;
        try {
            $saved = $this->registry->save($this->configOf($scope, $arguments), []);
        } catch (InvalidTransportConfig $e) {
            return CapabilityResult::error($e->getMessage(), ['problems' => $e->problems]);
        }

        return CapabilityResult::ok(
            sprintf('The mail transport of %s is %s (%s)%s.', ScopeNames::nameOf($scope), $saved->provider, $saved->variant, $saved->enabled ? '' : ', turned off'),
            ['scope' => ScopeNames::nameOf($scope), 'provider' => $saved->provider, 'variant' => $saved->variant, 'options' => $saved->options, 'secrets_set' => $saved->secretsSet, 'enabled' => $saved->enabled],
        );
    }

    /** @param array<string, mixed> $arguments */
    private function configOf(string $scope, array $arguments): TransportConfig
    {
        $options = [];
        foreach (is_array($arguments['options'] ?? null) ? $arguments['options'] : [] as $key => $value) {
            if (is_scalar($value)) {
                $options[(string) $key] = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
            }
        }

        return new TransportConfig($scope, (string) ($arguments['provider'] ?? ''), (string) ($arguments['variant'] ?? ''), $options, [], ($arguments['enabled'] ?? true) !== false);
    }
}
