<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Capability;

use Masilia\Contracts\IbexaAi\Os\AbstractCapability;
use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\Contracts\IbexaMailer\MailerStatus;
use Masilia\Contracts\IbexaMailer\Provider;
use Masilia\Contracts\IbexaMailer\ProviderCatalog;
use Masilia\Contracts\IbexaMailer\TransportRegistry;
use Masilia\Contracts\IbexaSites\SiteRegistry;

/**
 * Which mail transport each site uses and why, and what could be chosen. It never gives a secret: only which ones are set.
 *
 * @internal
 */
final class MailerListCapability extends AbstractCapability
{
    public function __construct(
        private readonly TransportRegistry $registry,
        private readonly MailerStatus $status,
        private readonly ProviderCatalog $catalog,
        private readonly SiteRegistry $sites,
        private readonly ScopeNames $names,
    ) {
    }

    public function name(): string
    {
        return 'mailer.list';
    }

    public function summary(): string
    {
        return 'Tell which mail transport the default scope and each site use, and why.';
    }

    public function description(): string
    {
        return 'Lists the scopes: "default" (used by every site that has no transport of its own) and each site of the registry. For each: the '
            .'transport saved for it (provider, variant, options, which secrets are set, enabled), and the transport its mail really goes '
            .'through now (source: site, default, or fallback = the DSN of the project; and why a higher level was passed over). With '
            .'providers set to true, also the providers that can be chosen, with their fields, and which are installed. Secrets (passwords, '
            .'API keys) are never given: they are typed on the mailer page of the admin.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'scope' => ['type' => 'string', 'description' => '"default" or the identifier of a site; every scope when not given'],
                'providers' => ['type' => 'boolean', 'description' => 'Also list the providers that can be chosen, with their fields'],
            ],
        ];
    }

    public function risk(): Risk
    {
        return Risk::READ;
    }

    public function requires(): array
    {
        return [['masilia_mailer', 'view']];
    }

    public function examples(): array
    {
        return [['description' => 'Which transport does each site use?', 'arguments' => []], ['description' => 'What can I choose for the site acme?', 'arguments' => ['scope' => 'acme', 'providers' => true]]];
    }

    public function validate(array $arguments): ?string
    {
        $scope = $arguments['scope'] ?? null;
        if (is_string($scope) && $scope !== '' && $this->names->scopeOf($scope) === null) {
            return sprintf('There is no site "%s": use "default" or one of %s.', $scope, implode(', ', $this->names->all()));
        }

        return null;
    }

    public function execute(array $arguments): CapabilityResult
    {
        $only = is_string($arguments['scope'] ?? null) && $arguments['scope'] !== '' ? $this->names->scopeOf($arguments['scope']) : null;
        $saved = [];
        foreach ($this->registry->list() as $config) {
            $saved[$config->scope] = $config;
        }

        $entries = [['', null]];
        foreach ($this->sites->list() as $site) {
            $entries[] = [$site->identifier, $site];
        }

        $scopes = [];
        foreach ($entries as [$scope, $site]) {
            if ($only !== null && $only !== $scope) {
                continue;
            }
            $config = $saved[$scope] ?? null;
            $resolved = $this->status->resolve($scope);
            $scopes[] = [
                'scope' => ScopeNames::nameOf($scope),
                'name' => $site?->name,
                'email' => $site?->email,
                'transport' => $config === null ? null : [
                    'provider' => $config->provider,
                    'variant' => $config->variant,
                    'options' => $config->options,
                    'secrets_set' => $config->secretsSet,
                    'enabled' => $config->enabled,
                    'updated_at' => $config->updatedAt?->format(\DATE_ATOM),
                ],
                'in_use' => ['source' => $resolved->source->value, 'provider' => $resolved->provider, 'reason' => $resolved->reason],
            ];
        }

        $data = ['scopes' => $scopes];
        if (($arguments['providers'] ?? false) === true) {
            $data['providers'] = array_map(static fn (Provider $provider): array => [
                'key' => $provider->key,
                'label' => $provider->label,
                'installed' => $provider->installed,
                'install' => $provider->installed || $provider->package === '' ? null : 'composer require '.$provider->package,
                'variants' => array_keys($provider->variants),
                'fields' => array_map(static fn ($field): array => ['key' => $field->key, 'required' => $field->required, 'secret' => $field->secret, 'variants' => $field->variants], $provider->fields),
            ], $this->catalog->list());
        }

        return CapabilityResult::ok(sprintf('%d scope(s).', count($scopes)), $data);
    }
}
