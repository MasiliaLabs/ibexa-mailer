<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Provider;

use Masilia\Contracts\IbexaMailer\Provider;
use Masilia\Contracts\IbexaMailer\ProviderCatalog;

/**
 * The providers of Symfony Mailer, each marked as installed when the class of its transport factory exists.
 *
 * @internal
 */
final class StaticProviderCatalog implements ProviderCatalog
{
    /** @var list<Provider>|null */
    private ?array $providers = null;

    public function list(): array
    {
        return $this->providers ??= array_map(static fn (ProviderSpec $spec): Provider => $spec->toProvider(), ProviderDefinitions::all());
    }

    public function find(string $key): ?Provider
    {
        foreach ($this->list() as $provider) {
            if ($provider->key === $key) {
                return $provider;
            }
        }

        return null;
    }
}
