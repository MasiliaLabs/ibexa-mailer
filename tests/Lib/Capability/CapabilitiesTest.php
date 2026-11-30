<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Tests\Lib\Capability;

use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Core\Repository\Values\User\UserReference;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\Contracts\IbexaMailer\MailerStatus;
use Masilia\Contracts\IbexaMailer\ResolvedTransport;
use Masilia\Contracts\IbexaMailer\TestMailer;
use Masilia\Contracts\IbexaMailer\TransportSource;
use Masilia\Contracts\IbexaSites\Site;
use Masilia\Contracts\IbexaSites\SiteAccessDefinition;
use Masilia\Contracts\IbexaSites\SiteRegistry;
use Masilia\Contracts\IbexaSites\SiteStatus;
use Masilia\IbexaMailer\Capability\MailerConfigureCapability;
use Masilia\IbexaMailer\Capability\MailerListCapability;
use Masilia\IbexaMailer\Capability\MailerTestCapability;
use Masilia\IbexaMailer\Capability\ScopeNames;
use Masilia\IbexaMailer\Tests\Support\RegistryFixture;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CapabilitiesTest extends TestCase
{
    private RegistryFixture $fixture;
    private ScopeNames $names;
    private SiteRegistry $sites;

    /** @var list<array{string, string, string}> */
    private array $sent = [];
    private ?RuntimeException $sendFails = null;

    protected function setUp(): void
    {
        $permissions = $this->createStub(PermissionResolver::class);
        $permissions->method('getCurrentUserReference')->willReturn(new UserReference(14));
        $this->fixture = new RegistryFixture($permissions);
        $acme = new Site('acme', 'Acme', SiteStatus::Active, 2, 'acme', [new SiteAccessDefinition('acme_fr', ['fre-FR'], 'acme.test')], email: 'hello@acme.test');
        $other = new Site('other', 'Other', SiteStatus::Active, 3, 'other', [new SiteAccessDefinition('other_en', ['eng-GB'], 'other.test')]);
        $this->sites = $this->createStub(SiteRegistry::class);
        $this->sites->method('list')->willReturn([$acme, $other]);
        $this->sites->method('find')->willReturnCallback(static fn (string $id): ?Site => ['acme' => $acme, 'other' => $other][$id] ?? null);
        $this->names = new ScopeNames($this->sites);
    }

    public function testListShowsEachScopeWithWhatItUsesAndNeverASecret(): void
    {
        $this->fixture->registry()->save(RegistryFixture::smtp('acme', ['host' => 'smtp.acme.test', 'username' => 'u']), ['password' => 'p@ss-secret-of-acme']);
        $status = $this->createStub(MailerStatus::class);
        $status->method('resolve')->willReturnCallback(static fn (string $scope): ResolvedTransport => new ResolvedTransport($scope, $scope === 'acme' ? TransportSource::Site : TransportSource::Fallback, 'smtp', $scope === 'acme' ? null : 'The default transport is not set.'));
        $capability = new MailerListCapability($this->fixture->registry(), $status, $this->fixture->catalog, $this->sites, $this->names);

        $result = $capability->execute(['providers' => true]);

        self::assertTrue($result->success);
        self::assertStringNotContainsString('p@ss-secret-of-acme', json_encode($result->toArray(), \JSON_THROW_ON_ERROR));
        self::assertSame(['default', 'acme', 'other'], array_column($result->data['scopes'], 'scope'));
        $acme = $result->data['scopes'][1];
        self::assertSame(['password'], $acme['transport']['secrets_set']);
        self::assertSame('site', $acme['in_use']['source']);
        self::assertNull($result->data['scopes'][0]['transport']);
        self::assertSame('The default transport is not set.', $result->data['scopes'][0]['in_use']['reason']);
        $providers = array_column($result->data['providers'], null, 'key');
        self::assertSame('composer require symfony/mailgun-mailer', $providers['mailgun']['install']);
        self::assertNull($providers['smtp']['install']);
        self::assertCount(1, $capability->execute(['scope' => 'acme'])->data['scopes']);
        self::assertArrayNotHasKey('providers', $capability->execute([])->data);
        self::assertNotNull($capability->validate(['scope' => 'nope']));
        self::assertNull($capability->validate(['scope' => 'default']));
        self::assertSame(Risk::READ, $capability->risk());
        self::assertSame([['masilia_mailer', 'view']], $capability->requires());
    }

    public function testConfigureSetsWhatIsNotSecretAndKeepsTheSecretsThatAreSaved(): void
    {
        $registry = $this->fixture->registry();
        $registry->save(RegistryFixture::smtp('acme', ['host' => 'old.example.com']), ['password' => 'saved-secret']);
        $capability = $this->configure();
        $arguments = ['scope' => 'acme', 'provider' => 'smtp', 'variant' => 'smtp', 'options' => ['host' => 'new.example.com', 'port' => 587]];

        self::assertNull($capability->validate($arguments));
        $result = $capability->execute($arguments);

        self::assertTrue($result->success);
        self::assertSame('new.example.com', $registry->find('acme')?->options['host']);
        self::assertSame('587', $registry->find('acme')?->options['port']);
        self::assertSame('saved-secret', $registry->secrets('acme')['password']);
        self::assertSame(['password'], $result->data['secrets_set']);
        self::assertStringNotContainsString('saved-secret', json_encode($result->toArray(), \JSON_THROW_ON_ERROR));
    }

    public function testConfigureRefusesASecretWhereverItComesFrom(): void
    {
        $capability = $this->configure();

        self::assertStringContainsString('cannot be given here', (string) $capability->validate(['scope' => 'acme', 'provider' => 'smtp', 'variant' => 'smtp', 'secrets' => ['password' => 'x'], 'options' => ['host' => 'h']]));
        $asOption = (string) $capability->validate(['scope' => 'acme', 'provider' => 'smtp', 'variant' => 'smtp', 'options' => ['host' => 'h', 'password' => 'x']]);
        self::assertStringContainsString('"password" is a secret', $asOption);
        self::assertStringContainsString('mailer page', $asOption);
        self::assertSame([], $this->fixture->registry()->list());
    }

    public function testConfigureTellsWhatOnlyAPersonCanDo(): void
    {
        $capability = $this->configure();

        // Gmail needs a password, which is not saved: only a person can type it.
        $secret = (string) $capability->validate(['scope' => 'acme', 'provider' => 'gmail', 'variant' => 'smtp', 'options' => ['username' => 'me@gmail.com']]);
        self::assertStringContainsString('needs "password", a secret that is not saved yet', $secret);
        // A bridge that is not installed: the command that installs it.
        self::assertStringContainsString('composer require symfony/mailgun-mailer', (string) $capability->validate(['scope' => 'acme', 'provider' => 'mailgun', 'variant' => 'api', 'options' => []]));
        self::assertStringContainsString('Unknown provider', (string) $capability->validate(['scope' => 'acme', 'provider' => 'nope', 'variant' => 'x']));
        self::assertStringContainsString('has no variant "api"', (string) $capability->validate(['scope' => 'acme', 'provider' => 'smtp', 'variant' => 'api']));
        self::assertStringContainsString('There is no site "nope"', (string) $capability->validate(['scope' => 'nope', 'provider' => 'smtp', 'variant' => 'smtp', 'options' => ['host' => 'h']]));
        self::assertStringContainsString('host: This field is required.', (string) $capability->validate(['scope' => 'default', 'provider' => 'smtp', 'variant' => 'smtp']));
    }

    public function testConfigureAsksForApprovalAndSaysWhatItWillDo(): void
    {
        $capability = $this->configure();
        $text = $capability->preview(['scope' => 'default', 'provider' => 'smtp', 'variant' => 'smtp', 'options' => ['host' => 'h'], 'enabled' => false])->toApprovalText(Risk::WRITE);

        self::assertSame(Risk::WRITE, $capability->risk());
        self::assertSame([['masilia_mailer', 'manage']], $capability->requires());
        self::assertStringContainsString('Scope: default', $text);
        self::assertStringContainsString('Provider: smtp (smtp)', $text);
        self::assertStringContainsString('Enabled: no', $text);
    }

    public function testTheTestMailGoesFromTheEmailOfTheSiteAndThePreviewSaysSo(): void
    {
        $capability = $this->test();

        self::assertNull($capability->validate(['scope' => 'acme', 'to' => 'me@example.com']));
        self::assertStringContainsString('From: hello@acme.test', $capability->preview(['scope' => 'acme', 'to' => 'me@example.com'])->toApprovalText(Risk::WRITE));
        $result = $capability->execute(['scope' => 'acme', 'to' => 'me@example.com']);

        self::assertTrue($result->success);
        self::assertSame([['acme', 'me@example.com', 'hello@acme.test']], $this->sent);
        self::assertSame(Risk::WRITE, $capability->risk());
        self::assertSame([['masilia_mailer', 'manage']], $capability->requires());
    }

    public function testTheTestMailChecksWhoAndFromWhomBeforeSending(): void
    {
        $capability = $this->test();

        self::assertSame('to must be an email address.', $capability->validate(['scope' => 'acme', 'to' => 'nope']));
        self::assertStringContainsString('no sender', (string) $capability->validate(['scope' => 'default', 'to' => 'me@example.com']));
        self::assertNull($capability->validate(['scope' => 'default', 'to' => 'me@example.com', 'from' => 'noreply@example.com']));
        self::assertSame('from must be an email address.', $capability->validate(['scope' => 'default', 'to' => 'me@example.com', 'from' => 'x']));
        self::assertStringContainsString('There is no site "nope"', (string) $capability->validate(['scope' => 'nope', 'to' => 'me@example.com']));
        self::assertSame([], $this->sent);
    }

    public function testTheAnswerOfTheProviderIsGivenAsItCame(): void
    {
        $this->sendFails = new RuntimeException('535 Authentication failed');

        $result = $this->test()->execute(['scope' => 'acme', 'to' => 'me@example.com']);

        self::assertFalse($result->success);
        self::assertSame('The mail was not sent: 535 Authentication failed', $result->message);
    }

    private function configure(): MailerConfigureCapability
    {
        $catalog = $this->fixture->catalog;

        return new MailerConfigureCapability($this->fixture->registry(), $catalog, $this->fixture->dsnBuilder(), $this->names);
    }

    private function test(): MailerTestCapability
    {
        $tester = $this->createStub(TestMailer::class);
        $tester->method('send')->willReturnCallback(function (string $scope, string $to, string $from): void {
            $this->sent[] = [$scope, $to, $from];
            if ($this->sendFails instanceof RuntimeException) {
                throw $this->sendFails;
            }
        });

        return new MailerTestCapability($tester, $this->sites, $this->names);
    }
}
