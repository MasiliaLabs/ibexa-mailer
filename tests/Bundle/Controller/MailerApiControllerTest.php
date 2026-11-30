<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Tests\Bundle\Controller;

use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Ibexa\Core\MVC\Symfony\Security\User;
use Ibexa\Core\Repository\Values\User\User as ApiUser;
use Ibexa\Core\Repository\Values\User\UserReference;
use Masilia\Bundle\IbexaMailer\Controller\MailerApiController;
use Masilia\Contracts\IbexaMailer\InvalidTransportConfig;
use Masilia\Contracts\IbexaMailer\MailerStatus;
use Masilia\Contracts\IbexaMailer\ResolvedTransport;
use Masilia\Contracts\IbexaMailer\TestMailer;
use Masilia\Contracts\IbexaMailer\TransportConfig;
use Masilia\Contracts\IbexaMailer\TransportSource;
use Masilia\Contracts\IbexaSites\Site;
use Masilia\Contracts\IbexaSites\SiteAccessDefinition;
use Masilia\Contracts\IbexaSites\SiteRegistry;
use Masilia\Contracts\IbexaSites\SiteStatus;
use Masilia\IbexaMailer\Tests\Support\RegistryFixture;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Throwable;

final class MailerApiControllerTest extends TestCase
{
    private RegistryFixture $fixture;

    /** @var list<string> what the current user may do with the mailer */
    private array $granted = ['view', 'manage'];

    /** @var list<array{string, string, string, TransportConfig|null, array<string, string>}> */
    private array $tests = [];
    private ?Throwable $testFails = null;
    private MailerApiController $controller;

    protected function setUp(): void
    {
        $permissions = $this->createMock(PermissionResolver::class);
        $permissions->method('getCurrentUserReference')->willReturn(new UserReference(14));
        $this->fixture = new RegistryFixture($permissions);
        $registry = $this->fixture->registry();

        $sites = $this->createMock(SiteRegistry::class);
        $acme = new Site('acme', 'Acme', SiteStatus::Active, 2, 'acme', [new SiteAccessDefinition('acme_fr', ['fre-FR'], 'acme.test')], email: 'hello@acme.test');
        $other = new Site('other', 'Other', SiteStatus::Active, 3, 'other', [new SiteAccessDefinition('other_en', ['eng-GB'], 'other.test')]);
        $sites->method('list')->willReturn([$acme, $other]);
        $sites->method('find')->willReturnCallback(static fn (string $id): ?Site => ['acme' => $acme, 'other' => $other][$id] ?? null);

        $status = $this->createMock(MailerStatus::class);
        $status->method('resolve')->willReturnCallback(static fn (string $scope): ResolvedTransport => $scope === 'acme'
            ? new ResolvedTransport($scope, TransportSource::Site, 'smtp')
            : new ResolvedTransport($scope, TransportSource::Fallback, 'smtp', 'The default transport is not set.'));

        $tester = $this->createMock(TestMailer::class);
        $tester->method('send')->willReturnCallback(function (string $scope, string $to, string $from, ?TransportConfig $draft = null, array $secrets = []): void {
            $this->tests[] = [$scope, $to, $from, $draft, $secrets];
            if ($this->testFails instanceof Throwable) {
                throw $this->testFails;
            }
        });

        $this->controller = new MailerApiController($registry, $this->fixture->catalog, $status, $tester, $sites);
        $this->controller->setContainer($this->container());
    }

    public function testThePageDataHoldsTheScopesTheirTransportAndTheProvidersButNoSecret(): void
    {
        $this->fixture->registry()->save(RegistryFixture::smtp('acme', ['host' => 'smtp.acme.test', 'username' => 'u']), ['password' => 'p@ss-secret-of-acme']);

        $response = $this->controller->data();
        $data = $this->json($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringNotContainsString('p@ss-secret-of-acme', (string) $response->getContent());
        self::assertTrue($data['canManage']);
        self::assertSame('editor@example.com', $data['userEmail']);
        self::assertSame(['', 'acme', 'other'], array_column($data['scopes'], 'scope'));
        self::assertSame(['_default', 'acme', 'other'], array_column($data['scopes'], 'segment'));
        $acme = $data['scopes'][1];
        self::assertSame('hello@acme.test', $acme['email']);
        self::assertSame(['password'], $acme['transport']['secretsSet']);
        self::assertSame('smtp.acme.test', $acme['transport']['options']['host']);
        self::assertSame('site', $acme['status']['source']);
        self::assertNull($data['scopes'][0]['transport']);
        self::assertSame('fallback', $data['scopes'][0]['status']['source']);
        $providers = array_column($data['providers'], null, 'key');
        self::assertTrue($providers['smtp']['installed']);
        self::assertFalse($providers['mailgun']['installed']);
        self::assertSame('symfony/mailgun-mailer', $providers['mailgun']['package']);
        self::assertContains('password', array_column(array_filter($providers['smtp']['fields'], static fn (array $f): bool => $f['secret']), 'key'));
    }

    public function testSomeoneWhoMayOnlyViewCannotChangeAnything(): void
    {
        $this->granted = ['view'];

        self::assertFalse($this->json($this->controller->data())['canManage']);
        foreach ([
            fn () => $this->controller->save($this->request(['provider' => 'smtp', 'variant' => 'smtp', 'options' => ['host' => 'h']]), 'acme'),
            fn () => $this->controller->remove('acme'),
            fn () => $this->controller->test($this->request(['to' => 'me@example.com']), 'acme'),
        ] as $write) {
            try {
                $write();
                self::fail('Allowed without the permission to manage.');
            } catch (AccessDeniedException) {
                $this->addToAssertionCount(1);
            }
        }
        self::assertSame([], $this->fixture->registry()->list());
        self::assertSame([], $this->tests);
    }

    public function testSomeoneWhoMayNotEvenViewIsRefusedTheWholeApi(): void
    {
        $this->granted = [];

        $this->expectException(AccessDeniedException::class);
        $this->controller->performAccessCheck();
    }

    public function testATransportIsSavedForASiteAndForTheDefaultScope(): void
    {
        $body = ['provider' => 'smtp', 'variant' => 'smtp', 'options' => ['host' => 'smtp.acme.test', 'port' => 587], 'secrets' => ['password' => 'p@ss-secret'], 'enabled' => true];

        $site = $this->controller->save($this->request($body), 'acme');
        $default = $this->controller->save($this->request($body), '_default');

        self::assertSame(200, $site->getStatusCode());
        self::assertStringNotContainsString('p@ss-secret', (string) $site->getContent());
        self::assertSame(['password'], $this->json($site)['transport']['secretsSet']);
        self::assertSame('587', $this->json($site)['transport']['options']['port']);
        self::assertSame('', $this->json($default)['scope']);
        $scopes = array_map(static fn (TransportConfig $c): string => $c->scope, $this->fixture->registry()->list());
        sort($scopes);
        self::assertSame(['', 'acme'], $scopes);
    }

    public function testWhatIsWrongIsAnsweredWithTheProblemsByField(): void
    {
        $response = $this->controller->save($this->request(['provider' => 'smtp', 'variant' => 'smtp', 'options' => ['port' => 'abc']]), 'acme');

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('invalid_transport', $this->json($response)['error']['code']);
        self::assertSame(['host', 'port'], array_column($this->json($response)['problems'], 'path'));

        $badBody = $this->controller->save($this->request(['provider' => 'smtp', 'variant' => 'smtp', 'options' => ['host' => ['x']]]), 'acme');
        self::assertSame(422, $badBody->getStatusCode());
        self::assertSame(['options.host'], array_column($this->json($badBody)['problems'], 'path'));

        $notObject = $this->controller->save(new Request(content: '[1, 2]'), 'acme');
        self::assertSame(400, $notObject->getStatusCode());
        self::assertSame([], $this->fixture->registry()->list());
    }

    public function testAScopeThatIsNotASiteIsNotFound(): void
    {
        $body = ['provider' => 'smtp', 'variant' => 'smtp', 'options' => ['host' => 'h']];

        self::assertSame(404, $this->controller->save($this->request($body), 'nope')->getStatusCode());
        self::assertSame(404, $this->controller->remove('nope')->getStatusCode());
        self::assertSame(404, $this->controller->test($this->request(['to' => 'me@example.com', 'from' => 'a@example.com']), 'nope')->getStatusCode());
        self::assertSame([], $this->fixture->registry()->list());
        self::assertSame([], $this->tests);
    }

    public function testATransportIsDeleted(): void
    {
        $this->fixture->registry()->save(RegistryFixture::smtp('acme', ['host' => 'h']), []);

        $response = $this->controller->remove('acme');

        self::assertSame(200, $response->getStatusCode());
        self::assertNull($this->json($response)['transport']);
        self::assertSame([], $this->fixture->registry()->list());
    }

    public function testATestMailGoesFromTheEmailOfTheSiteByTheTransportOfTheScope(): void
    {
        $response = $this->controller->test($this->request(['to' => 'me@example.com']), 'acme');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['ok' => true, 'to' => 'me@example.com', 'from' => 'hello@acme.test'], $this->json($response));
        self::assertSame([['acme', 'me@example.com', 'hello@acme.test', null, []]], $this->tests);
    }

    public function testADraftIsTriedWithItsSecretsAndNothingIsSaved(): void
    {
        $body = ['to' => 'me@example.com', 'from' => 'noreply@example.com', 'transport' => ['provider' => 'smtp', 'variant' => 'smtp', 'options' => ['host' => 'h'], 'secrets' => ['password' => 'typed']]];

        $response = $this->controller->test($this->request($body), '_default');

        self::assertSame(200, $response->getStatusCode());
        self::assertCount(1, $this->tests);
        [$scope, , $from, $draft, $secrets] = $this->tests[0];
        self::assertSame('', $scope);
        self::assertSame('noreply@example.com', $from);
        self::assertSame('h', $draft?->options['host']);
        self::assertSame(['password' => 'typed'], $secrets);
        self::assertSame([], $this->fixture->registry()->list());
    }

    public function testATestMailNeedsARecipientAndASender(): void
    {
        $response = $this->controller->test($this->request(['to' => 'not an email']), '_default');

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['to', 'from'], array_column($this->json($response)['problems'], 'path'));
        self::assertSame([], $this->tests);
    }

    public function testTheErrorOfTheProviderIsGivenAsItCame(): void
    {
        $this->testFails = new RuntimeException('535 Authentication failed');

        $response = $this->controller->test($this->request(['to' => 'me@example.com']), 'acme');

        self::assertSame(502, $response->getStatusCode());
        self::assertSame('send_failed', $this->json($response)['error']['code']);
        self::assertSame('535 Authentication failed', $this->json($response)['error']['message']);
    }

    public function testADraftThatIsInvalidIsAnsweredByField(): void
    {
        $this->testFails = new InvalidTransportConfig([['path' => 'host', 'message' => 'This field is required.']]);

        $response = $this->controller->test($this->request(['to' => 'me@example.com', 'transport' => ['provider' => 'smtp', 'variant' => 'smtp']]), 'acme');

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['host'], array_column($this->json($response)['problems'], 'path'));
    }

    /** @param array<string, mixed> $body */
    private function request(array $body): Request
    {
        return new Request(content: json_encode($body, \JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    private function json(JsonResponse $response): array
    {
        $data = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    private function container(): ContainerInterface
    {
        $authorization = $this->createMock(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')->willReturnCallback(fn (mixed $attribute): bool => !$attribute instanceof Attribute || in_array($attribute->function, $this->granted, true));
        // The user of the repository is a whole content item: only the email is of interest here.
        $apiUser = $this->createMock(ApiUser::class);
        $apiUser->method('__get')->with('email')->willReturn('editor@example.com');
        $user = new User($apiUser, ['ROLE_USER']);
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($user, 'admin', $user->getRoles()));

        return new ServiceLocator([
            'security.authorization_checker' => static fn (): AuthorizationCheckerInterface => $authorization,
            'security.token_storage' => static fn (): TokenStorage => $tokens,
        ]);
    }
}
