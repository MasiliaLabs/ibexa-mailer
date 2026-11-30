<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Tests\Lib\Transport;

use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Core\MVC\Symfony\SiteAccess;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Ibexa\Core\Repository\Values\User\UserReference;
use Masilia\Contracts\IbexaSites\Site;
use Masilia\Contracts\IbexaSites\SiteAccessDefinition;
use Masilia\Contracts\IbexaSites\SiteRegistry;
use Masilia\Contracts\IbexaSites\SiteStatus;
use Masilia\IbexaMailer\Tests\Support\RecordingLogger;
use Masilia\IbexaMailer\Tests\Support\RegistryFixture;
use Masilia\IbexaMailer\Transport\CurrentSite;
use Masilia\IbexaMailer\Transport\MasiliaTransport;
use Masilia\IbexaMailer\Transport\MasiliaTransportFactory;
use Masilia\IbexaMailer\Transport\ScopeContext;
use Masilia\IbexaMailer\Transport\TransportBuilder;
use Masilia\IbexaMailer\Transport\TransportResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnsupportedSchemeException;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mime\Email;

/**
 * The mail goes out by the transport of the site it is sent for. The transports are SMTP servers that do not exist (nothing listens on
 * the ports), which tell their address in the error: that is how the test sees which one was used.
 */
final class MasiliaTransportTest extends TestCase
{
    private ScopeContext $context;
    private MasiliaTransport $transport;

    protected function setUp(): void
    {
        $permissions = $this->createMock(PermissionResolver::class);
        $permissions->method('getCurrentUserReference')->willReturn(new UserReference(14));
        $fixture = new RegistryFixture($permissions);
        $registry = $fixture->registry();
        $registry->save(RegistryFixture::smtp('', ['host' => '127.0.0.1', 'port' => '3']), []);
        $registry->save(RegistryFixture::smtp('acme', ['host' => '127.0.0.1', 'port' => '2']), []);

        $siteAccesses = $this->createMock(SiteAccessServiceInterface::class);
        $siteAccesses->method('getCurrent')->willReturn(new SiteAccess('acme_fr'));
        $sites = $this->createMock(SiteRegistry::class);
        $sites->method('list')->willReturn([new Site('acme', 'Acme', SiteStatus::Active, 2, 'acme', [new SiteAccessDefinition('acme_fr', ['fre-FR'], 'acme.test')])]);
        $this->context = new ScopeContext();
        $resolver = new TransportResolver($registry, $fixture->catalog, $fixture->dsnBuilder(), new TransportBuilder(iterator_to_array(Transport::getDefaultFactories(), false)), new RecordingLogger(), 'null://null');
        $this->transport = new MasiliaTransport($resolver, new CurrentSite($siteAccesses, $sites, $this->context));
    }

    public function testAMessageGoesOutByTheTransportOfTheCurrentSite(): void
    {
        self::assertStringContainsString('127.0.0.1:2', $this->sendError());
    }

    public function testAMessageSentByAWorkerGoesOutByTheTransportOfTheScopeItWasQueuedFor(): void
    {
        self::assertStringContainsString('127.0.0.1:3', $this->context->with('', fn (): string => $this->sendError()));
        self::assertStringContainsString('127.0.0.1:2', $this->context->with('acme', fn (): string => $this->sendError()));
    }

    public function testTheErrorOfTheProviderIsNotCaught(): void
    {
        $this->expectException(TransportException::class);
        $this->transport->send((new Email())->from('a@example.com')->to('b@example.com')->subject('s')->text('t'));
    }

    public function testTheFactoryGivesTheTransportForItsSchemeOnly(): void
    {
        $factory = new MasiliaTransportFactory($this->transport);

        self::assertTrue($factory->supports(Dsn::fromString('masilia://default')));
        self::assertFalse($factory->supports(Dsn::fromString('smtp://localhost')));
        self::assertSame($this->transport, $factory->create(Dsn::fromString('masilia://default')));
        self::assertSame('masilia://default', (string) $this->transport);
        $this->expectException(UnsupportedSchemeException::class);
        $factory->create(Dsn::fromString('smtp://localhost'));
    }

    private function sendError(): string
    {
        try {
            $this->transport->send((new Email())->from('a@example.com')->to('b@example.com')->subject('s')->text('t'));
        } catch (TransportException $e) {
            return $e->getMessage();
        }

        self::fail('Nothing listens on these ports: the message cannot have been sent.');
    }
}
