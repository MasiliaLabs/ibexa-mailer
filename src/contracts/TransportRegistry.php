<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMailer;

/** The transports saved in the database, one per scope. */
interface TransportRegistry
{
    /** @return list<TransportConfig> */
    public function list(): array;

    public function find(string $scope): ?TransportConfig;

    /**
     * Saves the transport of its scope.
     *
     * @param array<string, string> $secrets the secret fields, by key; a field left empty or missing keeps the value saved before
     *
     * @throws InvalidTransportConfig when the provider, the variant or a required field is wrong
     */
    public function save(TransportConfig $config, array $secrets): TransportConfig;

    public function delete(string $scope): void;
}
