<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Tests\Lib\Persistence;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Core\Repository\Values\User\UserReference;
use Masilia\Contracts\IbexaMailer\InvalidTransportConfig;
use Masilia\Contracts\IbexaMailer\TransportConfig;
use Masilia\IbexaMailer\Persistence\DoctrineTransportRegistry;
use Masilia\IbexaMailer\Persistence\Entity\TransportRecord;
use Masilia\IbexaMailer\Provider\DsnBuilder;
use Masilia\IbexaMailer\Provider\StaticProviderCatalog;
use Masilia\IbexaMailer\Security\SecretCipher;
use Masilia\IbexaMailer\Security\SecretDecryptionException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/** The registry on a real (in memory) database: what is written is read back, validated, and the secrets are encrypted. */
final class DoctrineTransportRegistryTest extends TestCase
{
    private EntityManager $entities;
    private ArrayAdapter $cache;
    private DoctrineTransportRegistry $registry;

    protected function setUp(): void
    {
        $this->entities = new EntityManager(
            DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]),
            ORMSetup::createAttributeMetadataConfiguration([__DIR__.'/../../../src/lib/Persistence/Entity'], true),
        );
        (new SchemaTool($this->entities))->createSchema([$this->entities->getClassMetadata(TransportRecord::class)]);
        $this->cache = new ArrayAdapter();
        $this->registry = $this->registry('app-secret');
    }

    public function testATransportIsSavedAndReadBackWithoutItsSecret(): void
    {
        $saved = $this->registry->save($this->smtp('', ['host' => 'smtp.example.com', 'port' => '587', 'username' => 'me']), ['password' => 'p@ss:w/ord%']);

        $found = $this->registry->find('');
        self::assertNotNull($found);
        self::assertSame($saved->updatedAt?->getTimestamp(), $found->updatedAt?->getTimestamp());
        self::assertSame('smtp', $found->provider);
        self::assertSame(['host' => 'smtp.example.com', 'port' => '587', 'username' => 'me'], $found->options);
        self::assertSame(['password'], $found->secretsSet);
        self::assertTrue($found->enabled);
        self::assertSame(['p@ss:w/ord%'], array_values($this->registry->secrets('')));
        self::assertNull($this->registry->find('site_a'));
    }

    public function testTheSecretIsNeverInTheTableNorInTheCacheInClear(): void
    {
        $this->registry->save($this->smtp('', ['host' => 'smtp.example.com']), ['password' => 'p@ss:w/ord%']);

        $stored = $this->entities->getRepository(TransportRecord::class)->findOneBy(['scope' => ''])?->secrets ?? '';
        self::assertStringStartsWith('enc:v1:', $stored);
        self::assertStringNotContainsString('p@ss', $stored);
        // A read fills the cache, a write empties it.
        $this->registry->find('');
        $cached = serialize($this->cache->getItem('masilia_mailer_transports')->get());
        self::assertStringNotContainsString('p@ss', $cached);
        self::assertStringContainsString('enc:v1:', $cached);
    }

    public function testASecretLeftEmptyKeepsTheOneSavedBefore(): void
    {
        $this->registry->save($this->smtp('', ['host' => 'smtp.example.com']), ['password' => 'first']);

        $again = $this->registry->save($this->smtp('', ['host' => 'other.example.com']), ['password' => '']);

        self::assertSame(['password'], $again->secretsSet);
        self::assertSame('first', $this->registry->secrets('')['password']);
        self::assertSame('other.example.com', $this->registry->find('')?->options['host']);
        $this->registry->save($this->smtp('', ['host' => 'other.example.com']), ['password' => 'second']);
        self::assertSame('second', $this->registry->secrets('')['password']);
        self::assertCount(1, $this->registry->list());
    }

    public function testASecretOfAnotherProviderIsNotKept(): void
    {
        $this->registry->save($this->smtp('', ['host' => 'smtp.example.com']), ['password' => 'first']);

        try {
            $this->registry->save(new TransportConfig('', 'gmail', 'smtp', ['username' => 'me@gmail.com'], [], true), []);
            self::fail('The password of the SMTP server was taken for the one of Gmail.');
        } catch (InvalidTransportConfig $e) {
            self::assertSame(['password'], array_column($e->problems, 'path'));
        }
        self::assertSame('smtp', $this->registry->find('')?->provider);
    }

    public function testWhatIsMissingOrWrongIsRefusedByFieldAndNothingIsSaved(): void
    {
        try {
            $this->registry->save($this->smtp('', ['port' => 'abc']), []);
            self::fail('Saved.');
        } catch (InvalidTransportConfig $e) {
            self::assertSame(['host', 'port'], array_column($e->problems, 'path'));
        }
        self::assertSame([], $this->registry->list());

        $this->expectException(InvalidTransportConfig::class);
        $this->registry->save(new TransportConfig('', 'nope', 'x', [], [], true), []);
    }

    public function testAnUnknownFieldIsNotStoredAndASecretGivenAsAnOptionIsNotKept(): void
    {
        $this->registry->save($this->smtp('', ['host' => 'h', 'password' => 'in-the-options', 'whatever' => 'x']), []);

        self::assertSame(['host' => 'h'], $this->registry->find('')?->options);
        self::assertSame([], $this->registry->find('')?->secretsSet);
        self::assertStringNotContainsString('in-the-options', (string) $this->entities->getRepository(TransportRecord::class)->findOneBy(['scope' => ''])?->options);
    }

    public function testEachScopeHasItsOwnTransportAndOneIsDeleted(): void
    {
        $this->registry->save($this->smtp('', ['host' => 'a']), []);
        $this->registry->save($this->smtp('site_a', ['host' => 'b'], enabled: false), []);

        self::assertSame(['', 'site_a'], array_map(static fn (TransportConfig $c): string => $c->scope, $this->registry->list()));
        self::assertFalse($this->registry->find('site_a')?->enabled);

        $this->registry->delete('site_a');
        $this->registry->delete('never_saved');

        self::assertNull($this->registry->find('site_a'));
        self::assertNotNull($this->registry->find(''));
    }

    public function testASecretWrittenWithAnotherKeyShowsAsNotSetAndCannotBeRead(): void
    {
        $this->registry->save($this->smtp('', ['host' => 'h']), ['password' => 'first']);
        $other = $this->registry('another-secret');

        self::assertSame([], $other->find('')?->secretsSet);
        try {
            $other->secrets('');
            self::fail('Read.');
        } catch (SecretDecryptionException) {
            $this->addToAssertionCount(1);
        }
        // The administrator enters it again: what could not be read is not asked to be kept.
        $other->save($this->smtp('', ['host' => 'h']), ['password' => 'again']);
        self::assertSame('again', $other->secrets('')['password']);
    }

    public function testAWriteIsSeenByAnotherRegistryThroughTheSharedCache(): void
    {
        $reader = $this->registry('app-secret');
        self::assertSame([], $reader->list());

        $this->registry->save($this->smtp('', ['host' => 'h']), []);

        self::assertCount(1, $reader->list());
    }

    /** @param array<string, string> $options */
    private function smtp(string $scope, array $options, bool $enabled = true): TransportConfig
    {
        return new TransportConfig($scope, 'smtp', 'smtp', $options, [], $enabled);
    }

    private function registry(string $appSecret): DoctrineTransportRegistry
    {
        $permissions = $this->createMock(PermissionResolver::class);
        $permissions->method('getCurrentUserReference')->willReturn(new UserReference(14));
        $catalog = new StaticProviderCatalog();

        return new DoctrineTransportRegistry($this->entities, $this->cache, SecretCipher::fromConfiguration(null, $appSecret), $catalog, new DsnBuilder($catalog), $permissions);
    }
}
