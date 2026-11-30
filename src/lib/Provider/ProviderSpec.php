<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Provider;

use Masilia\Contracts\IbexaMailer\Provider;
use Masilia\Contracts\IbexaMailer\ProviderField;

/**
 * What the catalog knows of a provider before it knows whether the package is installed.
 *
 * @internal
 */
final readonly class ProviderSpec
{
    /**
     * @param string                $factory  class of the transport factory of Symfony Mailer: where "installed" is read
     * @param array<string, string> $variants the DSN scheme of each variant, by key of variant
     * @param list<ProviderField>   $fields
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $package,
        public string $factory,
        public array $variants,
        public array $fields,
    ) {
    }

    public function toProvider(): Provider
    {
        return new Provider($this->key, $this->label, $this->package, class_exists($this->factory), $this->variants, $this->fields);
    }
}
