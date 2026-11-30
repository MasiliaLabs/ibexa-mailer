<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Persistence;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use JsonException;
use Masilia\Contracts\IbexaMailer\InvalidTransportConfig;
use Masilia\Contracts\IbexaMailer\ProviderCatalog;
use Masilia\Contracts\IbexaMailer\TransportConfig;
use Masilia\Contracts\IbexaMailer\TransportRegistry;
use Masilia\IbexaMailer\Persistence\Entity\TransportRecord;
use Masilia\IbexaMailer\Provider\DsnBuilder;
use Masilia\IbexaMailer\Security\SecretCipher;
use Masilia\IbexaMailer\Security\SecretDecryptionException;
use Psr\Cache\CacheItemPoolInterface;

/**
 * The transports in the database. The rows are read once and kept in the cache until one is written: the cache holds the secrets as
 * they are stored, encrypted, and never decrypted.
 *
 * @internal
 */
final readonly class DoctrineTransportRegistry implements TransportRegistry
{
    private const string CACHE_KEY = 'masilia_mailer_transports';
    private const int SCOPE_LENGTH = 190;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private CacheItemPoolInterface $cache,
        private SecretCipher $cipher,
        private ProviderCatalog $catalog,
        private DsnBuilder $dsnBuilder,
        private PermissionResolver $permissionResolver,
    ) {
    }

    public function list(): array
    {
        return array_values(array_map($this->config(...), $this->rows()));
    }

    public function find(string $scope): ?TransportConfig
    {
        $row = $this->rows()[$scope] ?? null;

        return $row === null ? null : $this->config($row);
    }

    /**
     * The secrets of a scope, decrypted: what the transport is built from. They go nowhere else.
     *
     * @return array<string, string>
     *
     * @throws SecretDecryptionException when they were written with another key
     */
    public function secrets(string $scope): array
    {
        $row = $this->rows()[$scope] ?? null;

        return $row === null ? [] : $this->readSecrets($row['secrets']);
    }

    public function save(TransportConfig $config, array $secrets): TransportConfig
    {
        $provider = $this->catalog->find($config->provider);
        if ($provider === null || !isset($provider->variants[$config->variant])) {
            throw new InvalidTransportConfig($this->dsnBuilder->problems($config, []));
        }

        $record = $this->entityManager->getRepository(TransportRecord::class)->findOneBy(['scope' => $config->scope]);
        // What was saved stays for a secret left empty, as long as it is the same provider: a key of another one is not this one's.
        $before = [];
        if ($record !== null && $record->provider === $config->provider) {
            try {
                $before = $this->readSecrets($record->secrets);
            } catch (SecretDecryptionException) {
                // Written with another key: there is nothing to keep, the administrator enters it again.
            }
        }

        $options = [];
        $kept = [];
        foreach ($provider->fieldsOf($config->variant) as $field) {
            if ($field->secret) {
                $value = ($secrets[$field->key] ?? '') !== '' ? $secrets[$field->key] : ($before[$field->key] ?? '');
                if ($value !== '') {
                    $kept[$field->key] = $value;
                }

                continue;
            }
            $value = trim($config->options[$field->key] ?? '');
            if ($value !== '') {
                $options[$field->key] = $value;
            }
        }

        $clean = new TransportConfig($config->scope, $config->provider, $config->variant, $options, array_keys($kept), $config->enabled);
        $problems = $this->dsnBuilder->problems($clean, $kept);
        if (strlen($config->scope) > self::SCOPE_LENGTH) {
            $problems[] = ['path' => 'scope', 'message' => sprintf('At most %d characters.', self::SCOPE_LENGTH)];
        }
        if ($problems !== []) {
            throw new InvalidTransportConfig($problems);
        }

        $now = new DateTimeImmutable();
        $user = $this->permissionResolver->getCurrentUserReference()->getUserId();
        $encrypted = $kept === [] ? '' : $this->cipher->encrypt(json_encode($kept, \JSON_THROW_ON_ERROR));
        if ($record === null) {
            $record = new TransportRecord($config->scope, $config->provider, $config->variant, json_encode($options, \JSON_THROW_ON_ERROR), $encrypted, $config->enabled, $now, $user);
            $this->entityManager->persist($record);
        } else {
            $record->provider = $config->provider;
            $record->variant = $config->variant;
            $record->options = json_encode($options, \JSON_THROW_ON_ERROR);
            $record->secrets = $encrypted;
            $record->enabled = $config->enabled;
            $record->updatedAt = $now;
            $record->updatedBy = $user;
        }
        $this->entityManager->flush();
        $this->forget();

        return new TransportConfig($config->scope, $config->provider, $config->variant, $options, array_keys($kept), $config->enabled, $now);
    }

    public function delete(string $scope): void
    {
        $record = $this->entityManager->getRepository(TransportRecord::class)->findOneBy(['scope' => $scope]);
        if ($record !== null) {
            $this->entityManager->remove($record);
            $this->entityManager->flush();
        }
        $this->forget();
    }

    private function forget(): void
    {
        $this->cache->deleteItem(self::CACHE_KEY);
    }

    /**
     * @return array<string, array{scope: string, provider: string, variant: string, options: string, secrets: string, enabled: bool, updatedAt: string}>
     */
    private function rows(): array
    {
        $item = $this->cache->getItem(self::CACHE_KEY);
        if (!$item->isHit()) {
            $rows = [];
            foreach ($this->entityManager->getRepository(TransportRecord::class)->findAll() as $record) {
                $rows[$record->scope] = [
                    'scope' => $record->scope,
                    'provider' => $record->provider,
                    'variant' => $record->variant,
                    'options' => $record->options,
                    'secrets' => $record->secrets,
                    'enabled' => $record->enabled,
                    'updatedAt' => $record->updatedAt->format(\DATE_ATOM),
                ];
            }
            $this->cache->save($item->set($rows));
        }

        /** @var array<string, array{scope: string, provider: string, variant: string, options: string, secrets: string, enabled: bool, updatedAt: string}> $rows */
        $rows = $item->get();

        return $rows;
    }

    /** @param array{scope: string, provider: string, variant: string, options: string, secrets: string, enabled: bool, updatedAt: string} $row */
    private function config(array $row): TransportConfig
    {
        try {
            $set = array_keys($this->readSecrets($row['secrets']));
        } catch (SecretDecryptionException) {
            // Unreadable: the page shows no secret, so that the administrator enters it again.
            $set = [];
        }

        return new TransportConfig($row['scope'], $row['provider'], $row['variant'], $this->decode($row['options']), $set, $row['enabled'], new DateTimeImmutable($row['updatedAt']));
    }

    /**
     * @return array<string, string>
     *
     * @throws SecretDecryptionException
     */
    private function readSecrets(string $stored): array
    {
        return $stored === '' ? [] : $this->decode($this->cipher->decrypt($stored));
    }

    /** @return array<string, string> */
    private function decode(string $json): array
    {
        try {
            $data = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        $values = [];
        foreach (is_array($data) ? $data : [] as $key => $value) {
            if (is_string($value)) {
                $values[(string) $key] = $value;
            }
        }

        return $values;
    }
}
