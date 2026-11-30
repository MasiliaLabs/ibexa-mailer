<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMailer;

/** A way to send mail: a bridge of Symfony Mailer (or the transports of the component itself) and what it needs. */
final readonly class Provider
{
    /**
     * @param string                $package   the Composer package that provides it; '' for what Symfony Mailer has built in
     * @param bool                  $installed whether the package is there: only an installed provider can be chosen
     * @param array<string, string> $variants  the DSN scheme of each variant, by key of variant (`smtp` => `ses+smtp`)
     * @param list<ProviderField>   $fields
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $package,
        public bool $installed,
        public array $variants,
        public array $fields,
    ) {
    }

    /** @return list<ProviderField> the fields of a variant */
    public function fieldsOf(string $variant): array
    {
        return array_values(array_filter($this->fields, static fn (ProviderField $field): bool => $field->appliesTo($variant)));
    }
}
