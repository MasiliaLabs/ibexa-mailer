<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Tests\Lib\Transport;

use DateTimeImmutable;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Core\Repository\Values\User\UserReference;
use Masilia\Contracts\IbexaMailer\TransportConfig;
use Masilia\Contracts\IbexaMailer\TransportSource;
use Masilia\IbexaMailer\Persistence\Entity\TransportRecord;
use Masilia\IbexaMailer\Tests\Support\RecordingLogger;
use Masilia\IbexaMailer\Tests\Support\RegistryFixture;
use Masilia\IbexaMailer\Transport\TransportBuilder;
use Masilia\IbexaMailer\Transport\TransportResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Transport;

final class TransportResolverTest extends TestCase
{
    private RegistryFixture $fixture;
    private RecordingLogger $logger;

    protected function setUp(): void
    {
        $permissions = $this->createMock(PermissionResolver::class);
        $permissions->method('getCurrentUserReference')->willReturn(new UserReference(14));
        $this->fixture = new RegistryFixture($permissions);
        $this->logger = new RecordingLogger();
    }

    public function testTheTransportOfTheSiteIsUsedFirst(): void
    {
        $registry = $this->fixture->registry();
        $registry->save(RegistryFixture::smtp('', ['host' => 'default.example.com']), []);
        $registry->save(RegistryFixture::smtp('site_a', ['host' => 'a.example.com']), []);
        $resolver = $this->resolver($registry);

        self::assertStringContainsString('a.example.com', (string) $resolver->transportFor('site_a'));
        self::assertStringContainsString('default.example.com', (string) $resolver->transportFor('site_b'));
        self::assertStringContainsString('default.example.com', (string) $resolver->transportFor(''));
        $site = $resolver->resolve('site_a');
        self::assertSame(TransportSource::Site, $site->source);
        self::assertSame('smtp', $site->provider);
        self::assertNull($site->reason);
        $other = $resolver->resolve('site_b');
        self::assertSame(TransportSource::Default, $other->source);
        self::assertSame('The transport of this site is not set.', $other->reason);
    }

    public function testASiteThatIsDisabledUsesTheDefaultTransport(): void
    {
        $registry = $this->fixture->registry();
        $registry->save(RegistryFixture::smtp('', ['host' => 'default.example.com']), []);
        $registry->save(RegistryFixture::smtp('site_a', ['host' => 'a.example.com'], enabled: false), []);
        $resolver = $this->resolver($registry);

        self::assertStringContainsString('default.example.com', (string) $resolver->transportFor('site_a'));
        self::assertSame('The transport of this site is disabled.', $resolver->resolve('site_a')->reason);
        self::assertSame([], $this->logger->records, 'A transport that is disabled is a choice, not a problem.');
    }

    public function testWithNothingSavedTheDsnOfTheProjectIsUsed(): void
    {
        $resolver = $this->resolver($this->fixture->registry());

        self::assertStringContainsString('fallback.example.com', (string) $resolver->transportFor('site_a'));
        $resolved = $resolver->resolve('site_a');
        self::assertSame(TransportSource::Fallback, $resolved->source);
        self::assertSame('smtp', $resolved->provider);
        self::assertSame('The transport of this site is not set. The default transport is not set.', $resolved->reason);
        // The status shows the scheme of the DSN of the project, never what follows: that is where its password is.
        self::assertStringNotContainsString('secret', (string) json_encode($resolved));
    }

    public function testABridgeThatIsNotInstalledIsPassedOverAndLogged(): void
    {
        $registry = $this->fixture->registry();
        $registry->save(RegistryFixture::smtp('', ['host' => 'default.example.com']), []);
        $this->fixture->entities->persist(new TransportRecord('site_a', 'mailgun', 'smtp', '{}', '', true, new DateTimeImmutable()));
        $this->fixture->entities->flush();
        $this->fixture->cache->clear();
        $resolver = $this->resolver($registry);

        self::assertStringContainsString('default.example.com', (string) $resolver->transportFor('site_a'));
        $resolved = $resolver->resolve('site_a');
        self::assertSame(TransportSource::Default, $resolved->source);
        self::assertStringContainsString('composer require symfony/mailgun-mailer', (string) $resolved->reason);
        self::assertStringContainsString('composer require symfony/mailgun-mailer', (string) $this->logger->records[0]['context']['why']);
        self::assertSame('error', $this->logger->records[0]['level']);
        self::assertSame('site_a', $this->logger->records[0]['context']['scope']);
    }

    public function testSecretsThatCannotBeDecryptedMeanTheNextLevelAndAnError(): void
    {
        $this->fixture->registry('old-secret')->save(RegistryFixture::smtp('site_a', ['host' => 'a.example.com', 'username' => 'u']), ['password' => 'pw']);
        $resolver = $this->resolver($this->fixture->registry('new-secret'));

        self::assertStringContainsString('fallback.example.com', (string) $resolver->transportFor('site_a'));
        self::assertStringContainsString('enter them again', (string) $resolver->resolve('site_a')->reason);
        self::assertSame('error', $this->logger->records[0]['level']);
        self::assertStringNotContainsString('pw', (string) json_encode($this->logger->records));
    }

    public function testSettingsThatTheTransportRefusesArePassedOver(): void
    {
        $registry = $this->fixture->registry();
        // A command that sendmail does not accept: only the factory knows (the fields are valid).
        $registry->save(new TransportConfig('site_a', 'sendmail', 'sendmail', ['command' => 'cat'], [], true), []);
        $resolver = $this->resolver($registry);

        self::assertStringContainsString('fallback.example.com', (string) $resolver->transportFor('site_a'));
        self::assertStringContainsString('Its settings cannot be used', (string) $resolver->resolve('site_a')->reason);
        self::assertCount(2, $this->logger->records);
    }

    public function testASavedChangeIsSeenAtOnceByATransportThatWasAlreadyMade(): void
    {
        $registry = $this->fixture->registry();
        $registry->save(RegistryFixture::smtp('site_a', ['host' => 'one.example.com']), []);
        $resolver = $this->resolver($registry);
        $first = $resolver->transportFor('site_a');

        self::assertSame($first, $resolver->transportFor('site_a'), 'Made once while nothing changes.');

        $registry->save(RegistryFixture::smtp('site_a', ['host' => 'two.example.com']), []);

        self::assertStringContainsString('two.example.com', (string) $resolver->transportFor('site_a'));
        self::assertNotSame($first, $resolver->transportFor('site_a'));
    }

    private function resolver(\Masilia\IbexaMailer\Persistence\DoctrineTransportRegistry $registry): TransportResolver
    {
        $builder = new TransportBuilder(iterator_to_array(Transport::getDefaultFactories(), false));

        return new TransportResolver($registry, $this->fixture->catalog, $this->fixture->dsnBuilder(), $builder, $this->logger, 'smtp://user:secret@fallback.example.com:25');
    }
}
