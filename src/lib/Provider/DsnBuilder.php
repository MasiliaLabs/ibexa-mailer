<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Provider;

use Masilia\Contracts\IbexaMailer\InvalidTransportConfig;
use Masilia\Contracts\IbexaMailer\ProviderCatalog;
use Masilia\Contracts\IbexaMailer\ProviderField;
use Masilia\Contracts\IbexaMailer\TransportConfig;
use Symfony\Component\Mailer\Transport\Dsn;

/**
 * Turns the fields filled in the admin into the DSN of Symfony Mailer. The DSN is built as an object, never as a string: a password with
 * "@", ":", "/" or "%" needs no encoding and cannot change what the DSN means.
 *
 * @internal
 */
final readonly class DsnBuilder
{
    /** What the transports of Symfony Mailer read as "the default host of the provider". */
    private const string DEFAULT_HOST = 'default';

    public function __construct(private ProviderCatalog $catalog)
    {
    }

    /**
     * What is wrong with a transport: unknown provider or variant, a bridge that is not installed, a required field that is empty, a
     * port or a switch that is not one.
     *
     * @param array<string, string> $secrets the secret fields, by key of field
     *
     * @return list<array{path: string, message: string}>
     */
    public function problems(TransportConfig $config, array $secrets): array
    {
        $provider = $this->catalog->find($config->provider);
        if ($provider === null) {
            return [['path' => 'provider', 'message' => sprintf('Unknown provider "%s".', $config->provider)]];
        }
        if (!isset($provider->variants[$config->variant])) {
            return [['path' => 'variant', 'message' => sprintf('%s has no variant "%s".', $provider->label, $config->variant)]];
        }

        $problems = [];
        if (!$provider->installed) {
            $problems[] = ['path' => 'provider', 'message' => sprintf('%s is not installed: composer require %s.', $provider->label, $provider->package)];
        }
        foreach ($provider->fieldsOf($config->variant) as $field) {
            $value = $this->value($field, $config, $secrets);
            if ($value === '') {
                if ($field->required) {
                    $problems[] = ['path' => $field->key, 'message' => 'This field is required.'];
                }

                continue;
            }
            if ($field->type === ProviderField::TYPE_NUMBER && preg_match('/^\d{1,9}$/', $value) !== 1) {
                $problems[] = ['path' => $field->key, 'message' => 'A whole number is expected.'];
            }
            if ($field->type === ProviderField::TYPE_BOOL && self::switch($value) === null) {
                $problems[] = ['path' => $field->key, 'message' => 'Yes or no is expected.'];
            }
        }

        return $problems;
    }

    /**
     * @param array<string, string> $secrets the secret fields, by key of field
     *
     * @throws InvalidTransportConfig when the transport has problems
     */
    public function build(TransportConfig $config, array $secrets): Dsn
    {
        $problems = $this->problems($config, $secrets);
        $provider = $this->catalog->find($config->provider);
        if ($problems !== [] || $provider === null) {
            throw new InvalidTransportConfig($problems);
        }

        $user = null;
        $password = null;
        $host = self::DEFAULT_HOST;
        $port = null;
        $options = [];
        foreach ($provider->fieldsOf($config->variant) as $field) {
            $value = $this->value($field, $config, $secrets);
            if ($value === '') {
                continue;
            }

            switch ($field->role) {
                case ProviderField::ROLE_USER:
                    $user = $value;
                    break;
                case ProviderField::ROLE_PASSWORD:
                    $password = $value;
                    break;
                case ProviderField::ROLE_HOST:
                    $host = $value;
                    break;
                case ProviderField::ROLE_PORT:
                    $port = (int) $value;
                    break;
                default:
                    $options[$field->key] = $field->type === ProviderField::TYPE_BOOL ? (self::switch($value) === true ? '1' : '0') : $value;
            }
        }

        return new Dsn($provider->variants[$config->variant], $host, $user, $password, $port, $options);
    }

    /** @param array<string, string> $secrets */
    private function value(ProviderField $field, TransportConfig $config, array $secrets): string
    {
        if ($field->secret) {
            return $secrets[$field->key] ?? '';
        }

        return trim($config->options[$field->key] ?? $field->default ?? '');
    }

    private static function switch(string $value): ?bool
    {
        return filter_var($value, \FILTER_VALIDATE_BOOLEAN, \FILTER_NULL_ON_FAILURE);
    }
}
