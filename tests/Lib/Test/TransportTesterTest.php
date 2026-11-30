<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Tests\Lib\Test;

use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Core\Repository\Values\User\UserReference;
use Masilia\Contracts\IbexaMailer\InvalidTransportConfig;
use Masilia\Contracts\IbexaMailer\TransportConfig;
use Masilia\IbexaMailer\Test\TransportTester;
use Masilia\IbexaMailer\Tests\Support\RecordingLogger;
use Masilia\IbexaMailer\Tests\Support\RegistryFixture;
use Masilia\IbexaMailer\Transport\TransportBuilder;
use Masilia\IbexaMailer\Transport\TransportResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mailer\Transport\TransportFactoryInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

final class TransportTesterTest extends TestCase
{
    private RegistryFixture $fixture;
    private TransportTester $tester;

    /** @var list<Dsn> the DSN each transport of the test was made of */
    private array $made = [];

    /** @var list<RawMessage> */
    private array $sent = [];

    protected function setUp(): void
    {
        $permissions = $this->createMock(PermissionResolver::class);
        $permissions->method('getCurrentUserReference')->willReturn(new UserReference(14));
        $this->fixture = new RegistryFixture($permissions);
        $registry = $this->fixture->registry();
        $test = $this;
        // An SMTP factory that does not connect: it keeps the DSN it was given and the mail it was asked to send.
        $factory = new readonly class($test) implements TransportFactoryInterface {
            public function __construct(private TransportTesterTest $test)
            {
            }

            public function supports(Dsn $dsn): bool
            {
                return $dsn->getScheme() === 'smtp';
            }

            public function create(Dsn $dsn): TransportInterface
            {
                return $this->test->record($dsn);
            }
        };
        $builder = new TransportBuilder([$factory]);
        $resolver = new TransportResolver($registry, $this->fixture->catalog, $this->fixture->dsnBuilder(), $builder, new RecordingLogger(), 'smtp://fallback.example.com');
        $this->tester = new TransportTester($resolver, $registry, $this->fixture->dsnBuilder(), $builder);
        $registry->save(RegistryFixture::smtp('acme', ['host' => 'acme.example.com', 'username' => 'u']), ['password' => 'saved-password']);
    }

    public function record(Dsn $dsn): TransportInterface
    {
        $this->made[] = $dsn;

        return new readonly class($this) implements TransportInterface {
            public function __construct(private TransportTesterTest $test)
            {
            }

            public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
            {
                $this->test->keep($message);

                return null;
            }

            public function __toString(): string
            {
                return 'recording://';
            }
        };
    }

    public function keep(RawMessage $message): void
    {
        $this->sent[] = $message;
    }

    public function testAMailIsSentThroughTheTransportTheScopeReallyUses(): void
    {
        $this->tester->send('acme', 'to@example.com', 'from@example.com');
        $this->tester->send('other', 'to@example.com', 'from@example.com');

        self::assertSame(['acme.example.com', 'fallback.example.com'], array_map(static fn (Dsn $dsn): string => $dsn->getHost(), $this->made));
        self::assertCount(2, $this->sent);
        $mail = $this->sent[0];
        self::assertInstanceOf(Email::class, $mail);
        self::assertSame('from@example.com', $mail->getFrom()[0]->getAddress());
        self::assertSame('to@example.com', $mail->getTo()[0]->getAddress());
        self::assertSame('Test mail', $mail->getSubject());
    }

    public function testADraftIsTriedInsteadOfTheSavedTransportWithTheSavedSecretsItLeavesEmpty(): void
    {
        $draft = RegistryFixture::smtp('acme', ['host' => 'new.example.com', 'username' => 'u'], enabled: false);

        $this->tester->send('acme', 'to@example.com', 'from@example.com', $draft, ['password' => '']);

        self::assertCount(1, $this->made);
        self::assertSame('new.example.com', $this->made[0]->getHost());
        self::assertSame('saved-password', $this->made[0]->getPassword());

        $this->tester->send('acme', 'to@example.com', 'from@example.com', $draft, ['password' => 'typed']);

        self::assertSame('typed', $this->made[1]->getPassword());
    }

    public function testASecretOfAnotherProviderIsNotBorrowedByTheDraft(): void
    {
        $draft = new TransportConfig('acme', 'gmail', 'smtp', ['username' => 'me@gmail.com'], [], true);

        $this->expectException(InvalidTransportConfig::class);
        $this->tester->send('acme', 'to@example.com', 'from@example.com', $draft);
    }

    public function testAnInvalidDraftIsRefusedByFieldBeforeAnythingIsSent(): void
    {
        try {
            $this->tester->send('acme', 'to@example.com', 'from@example.com', RegistryFixture::smtp('acme', ['port' => 'x']));
            self::fail('Sent.');
        } catch (InvalidTransportConfig $e) {
            self::assertSame(['host', 'port'], array_column($e->problems, 'path'));
        }
        self::assertSame([], $this->sent);
    }
}
