<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Tests\Support;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Masilia\Contracts\IbexaMailer\TransportConfig;
use Masilia\IbexaMailer\Persistence\DoctrineTransportRegistry;
use Masilia\IbexaMailer\Persistence\Entity\TransportRecord;
use Masilia\IbexaMailer\Provider\DsnBuilder;
use Masilia\IbexaMailer\Provider\StaticProviderCatalog;
use Masilia\IbexaMailer\Security\SecretCipher;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/** A registry on an in memory database, for the tests of what reads it. */
final readonly class RegistryFixture
{
    public EntityManager $entities;
    public ArrayAdapter $cache;
    public StaticProviderCatalog $catalog;

    public function __construct(private PermissionResolver $permissions)
    {
        $this->entities = new EntityManager(
            DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]),
            ORMSetup::createAttributeMetadataConfiguration([__DIR__.'/../../src/lib/Persistence/Entity'], true),
        );
        (new SchemaTool($this->entities))->createSchema([$this->entities->getClassMetadata(TransportRecord::class)]);
        $this->cache = new ArrayAdapter();
        $this->catalog = new StaticProviderCatalog();
    }

    /** A registry that encrypts with the key derived from this secret: two secrets, two keys, on the same table. */
    public function registry(string $appSecret = 'app-secret'): DoctrineTransportRegistry
    {
        return new DoctrineTransportRegistry($this->entities, $this->cache, SecretCipher::fromConfiguration(null, $appSecret), $this->catalog, $this->dsnBuilder(), $this->permissions);
    }

    public function dsnBuilder(): DsnBuilder
    {
        return new DsnBuilder($this->catalog);
    }

    /** @param array<string, string> $options */
    public static function smtp(string $scope, array $options, bool $enabled = true): TransportConfig
    {
        return new TransportConfig($scope, 'smtp', 'smtp', $options, [], $enabled);
    }
}
