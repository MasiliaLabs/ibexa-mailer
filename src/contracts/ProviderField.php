<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMailer;

/** A field of a provider: what an administrator fills, and the place it takes in the DSN of Symfony Mailer. */
final readonly class ProviderField
{
    public const string ROLE_USER = 'user';
    public const string ROLE_PASSWORD = 'password';
    public const string ROLE_HOST = 'host';
    public const string ROLE_PORT = 'port';
    /** An option of the DSN (the query string): the key of the field is the name of the option. */
    public const string ROLE_OPTION = 'option';

    public const string TYPE_TEXT = 'text';
    public const string TYPE_NUMBER = 'number';
    public const string TYPE_BOOL = 'bool';

    /**
     * @param string       $role     one of the ROLE_* constants
     * @param string       $type     one of the TYPE_* constants
     * @param bool         $secret   stored encrypted, and never given back
     * @param list<string> $variants the variants of the provider that use the field; empty for all of them
     */
    public function __construct(
        public string $key,
        public string $role,
        public string $type = self::TYPE_TEXT,
        public bool $secret = false,
        public bool $required = false,
        public array $variants = [],
        public ?string $default = null,
    ) {
    }

    public function appliesTo(string $variant): bool
    {
        return $this->variants === [] || in_array($variant, $this->variants, true);
    }
}
