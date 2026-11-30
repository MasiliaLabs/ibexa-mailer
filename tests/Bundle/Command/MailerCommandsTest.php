<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Tests\Bundle\Command;

use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Core\Repository\Values\User\UserReference;
use Masilia\Bundle\IbexaMailer\Command\MailerStatusCommand;
use Masilia\Bundle\IbexaMailer\Command\MailerTestCommand;
use Masilia\Contracts\IbexaMailer\MailerStatus;
use Masilia\Contracts\IbexaMailer\ResolvedTransport;
use Masilia\Contracts\IbexaMailer\TestMailer;
use Masilia\Contracts\IbexaMailer\TransportSource;
use Masilia\Contracts\IbexaSites\Site;
use Masilia\Contracts\IbexaSites\SiteAccessDefinition;
use Masilia\Contracts\IbexaSites\SiteRegistry;
use Masilia\Contracts\IbexaSites\SiteStatus;
use Masilia\IbexaMailer\Tests\Support\RecordingLogger;
use Masilia\IbexaMailer\Tests\Support\RegistryFixture;
use Masilia\IbexaMailer\Transport\TransportBuilder;
use Masilia\IbexaMailer\Transport\TransportResolver;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mailer\Transport;

final class MailerCommandsTest extends TestCase
{
    public function testStatusTellsWhichTransportEachScopeUsesAndWhy(): void
    {
        $status = $this->createMock(MailerStatus::class);
        $status->method('resolve')->willReturnCallback(static fn (string $scope): ResolvedTransport => match ($scope) {
            'acme' => new ResolvedTransport('acme', TransportSource::Site, 'brevo'),
            default => new ResolvedTransport($scope, TransportSource::Fallback, 'smtp', 'The default transport is not set.'),
        });
        $tester = new CommandTester(new MailerStatusCommand($status, $this->sites()));

        self::assertSame(0, $tester->execute([]));

        $display = $tester->getDisplay();
        self::assertMatchesRegularExpression('/\(default\)\s+fallback\s+smtp\s+The default transport is not set\./', $display);
        self::assertMatchesRegularExpression('/acme\s+site\s+brevo/', $display);
        self::assertMatchesRegularExpression('/other\s+fallback\s+smtp/', $display);
    }

    public function testStatusShowsNoSecretNeitherOfASavedTransportNorOfTheDsnOfTheProject(): void
    {
        $permissions = $this->createMock(PermissionResolver::class);
        $permissions->method('getCurrentUserReference')->willReturn(new UserReference(14));
        $fixture = new RegistryFixture($permissions);
        $registry = $fixture->registry();
        $registry->save(RegistryFixture::smtp('acme', ['host' => 'acme.example.com', 'username' => 'login-of-acme']), ['password' => 'password-of-acme']);
        $resolver = new TransportResolver($registry, $fixture->catalog, $fixture->dsnBuilder(), new TransportBuilder(iterator_to_array(Transport::getDefaultFactories(), false)), new RecordingLogger(), 'smtp://fallback-user:password-of-the-project@fallback.example.com:25');
        $tester = new CommandTester(new MailerStatusCommand($resolver, $this->sites()));

        self::assertSame(0, $tester->execute([]));

        $display = $tester->getDisplay();
        self::assertMatchesRegularExpression('/acme\s+site\s+smtp/', $display);
        self::assertMatchesRegularExpression('/other\s+fallback\s+smtp/', $display);
        foreach (['password-of-acme', 'login-of-acme', 'password-of-the-project', 'fallback-user', 'fallback.example.com'] as $private) {
            self::assertStringNotContainsString($private, $display);
        }
    }

    public function testTheTestMailGoesFromTheEmailOfTheSiteAndSaysSo(): void
    {
        $sends = [];
        $mailer = $this->createMock(TestMailer::class);
        $mailer->method('send')->willReturnCallback(static function (string $scope, string $to, string $from) use (&$sends): void {
            $sends[] = [$scope, $to, $from];
        });
        $tester = new CommandTester(new MailerTestCommand($mailer, $this->sites()));

        self::assertSame(0, $tester->execute(['to' => 'me@example.com', '--site' => 'acme']));
        self::assertSame(0, $tester->execute(['to' => 'me@example.com', '--from' => 'noreply@example.com']));
        self::assertSame(0, $tester->execute(['to' => 'me@example.com', '--site' => 'acme', '--from' => 'other@example.com']));

        self::assertSame([['acme', 'me@example.com', 'hello@acme.test'], ['', 'me@example.com', 'noreply@example.com'], ['acme', 'me@example.com', 'other@example.com']], $sends);
        self::assertStringContainsString('A test mail was sent from other@example.com to me@example.com', $tester->getDisplay());
    }

    public function testWithoutASenderOrWithAnUnknownSiteItFailsBeforeSending(): void
    {
        $mailer = $this->createMock(TestMailer::class);
        $mailer->expects(self::never())->method('send');
        $tester = new CommandTester(new MailerTestCommand($mailer, $this->sites()));

        self::assertSame(1, $tester->execute(['to' => 'me@example.com']));
        self::assertStringContainsString('No sender', $tester->getDisplay());
        self::assertSame(1, $tester->execute(['to' => 'me@example.com', '--site' => 'other']));
        self::assertStringContainsString('No sender', $tester->getDisplay());
        self::assertSame(1, $tester->execute(['to' => 'me@example.com', '--site' => 'nope', '--from' => 'a@example.com']));
        self::assertStringContainsString('No site "nope"', $tester->getDisplay());
    }

    public function testTheErrorOfTheProviderIsShownAndTheCommandFails(): void
    {
        $mailer = $this->createMock(TestMailer::class);
        $mailer->method('send')->willThrowException(new RuntimeException('535 Authentication failed'));
        $tester = new CommandTester(new MailerTestCommand($mailer, $this->sites()));

        self::assertSame(1, $tester->execute(['to' => 'me@example.com', '--site' => 'acme']));
        self::assertStringContainsString('The mail was not sent: 535 Authentication failed', $tester->getDisplay());
    }

    private function sites(): SiteRegistry
    {
        $sites = [
            new Site('acme', 'Acme', SiteStatus::Active, 2, 'acme', [new SiteAccessDefinition('acme_fr', ['fre-FR'], 'acme.test')], email: 'hello@acme.test'),
            new Site('other', 'Other', SiteStatus::Active, 3, 'other', [new SiteAccessDefinition('other_en', ['eng-GB'], 'other.test')]),
        ];
        $registry = $this->createMock(SiteRegistry::class);
        $registry->method('list')->willReturn($sites);
        $registry->method('find')->willReturnCallback(static fn (string $identifier): ?Site => array_values(array_filter($sites, static fn (Site $s): bool => $s->identifier === $identifier))[0] ?? null);

        return $registry;
    }
}
