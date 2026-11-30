<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMailer;

use DateTimeImmutable;

/**
 * The mail transport of a scope, as the admin shows it. It never carries a secret: it says which ones are set (`secretsSet`).
 */
final readonly class TransportConfig
{
    /** The scope of the transport used by every site that has none of its own. */
    public const string DEFAULT_SCOPE = '';

    /**
     * @param string                $scope      '' (self::DEFAULT_SCOPE) for the default transport, else the identifier of a site of the registry
     * @param string                $provider   key of a Provider of the catalog (`smtp`, `ses`, `mailgun`...)
     * @param string                $variant    key of one of the variants of the provider (`smtp`, `api`, `https`...)
     * @param array<string, string> $options    the values of the fields that are not secret, by key of field
     * @param list<string>          $secretsSet keys of the secret fields that have a value saved
     */
    public function __construct(
        public string $scope,
        public string $provider,
        public string $variant,
        public array $options,
        public array $secretsSet,
        public bool $enabled,
        public ?DateTimeImmutable $updatedAt = null,
    ) {
    }

    public function isDefault(): bool
    {
        return $this->scope === self::DEFAULT_SCOPE;
    }
}
