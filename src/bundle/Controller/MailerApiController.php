<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMailer\Controller;

use Ibexa\Contracts\AdminUi\Controller\Controller;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Ibexa\Core\MVC\Symfony\Security\UserInterface as IbexaUser;
use Masilia\Contracts\IbexaAi\Os\Capability;
use Masilia\Contracts\IbexaMailer\InvalidTransportConfig;
use Masilia\Contracts\IbexaMailer\MailerStatus;
use Masilia\Contracts\IbexaMailer\Provider;
use Masilia\Contracts\IbexaMailer\ProviderCatalog;
use Masilia\Contracts\IbexaMailer\TestMailer;
use Masilia\Contracts\IbexaMailer\TransportConfig;
use Masilia\Contracts\IbexaMailer\TransportRegistry;
use Masilia\Contracts\IbexaSites\Site;
use Masilia\Contracts\IbexaSites\SiteRegistry;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Throwable;

/**
 * What the scripts of the mailer page ask for, as JSON: the scopes (the default one and each site) with their transport and the one they
 * really use, the providers to choose from, and the writes (save, delete, send a test mail). Seen with masilia_mailer/view, changed with
 * masilia_mailer/manage. A write carries the CSRF token of the page in the X-CSRF-Token header (see CsrfTokenSubscriber).
 *
 * No answer holds a secret: a transport says which of its secrets are set, never what they are.
 *
 * @internal
 */
#[Route('/api/masilia/mailer')]
final class MailerApiController extends Controller
{
    public const string ROUTE_PREFIX = 'masilia.ibexa_mailer.api.';

    /** What the path says for the default scope, which is empty and cannot be a segment of a path. */
    public const string DEFAULT_SEGMENT = '_default';

    public function __construct(
        private readonly TransportRegistry $registry,
        private readonly ProviderCatalog $catalog,
        private readonly MailerStatus $status,
        private readonly TestMailer $tester,
        private readonly SiteRegistry $sites,
    ) {
    }

    public function performAccessCheck(): void
    {
        parent::performAccessCheck();
        $this->denyAccessUnlessGranted(new Attribute('masilia_mailer', 'view'));
    }

    #[Route('/data', name: self::ROUTE_PREFIX.'data', methods: ['GET'])]
    public function data(): JsonResponse
    {
        $user = $this->getUser();

        return new JsonResponse([
            'canManage' => $this->isGranted(new Attribute('masilia_mailer', 'manage')),
            'assistant' => interface_exists(Capability::class),
            'userEmail' => $user instanceof IbexaUser ? $user->getAPIUser()->email : null,
            'defaultSegment' => self::DEFAULT_SEGMENT,
            'scopes' => $this->scopes(),
            'providers' => array_map(self::provider(...), $this->catalog->list()),
        ]);
    }

    #[Route('/transports/{scope}', name: self::ROUTE_PREFIX.'save', requirements: ['scope' => '[^/]+'], methods: ['PUT'])]
    public function save(Request $request, string $scope): JsonResponse
    {
        $this->denyAccessUnlessGranted(new Attribute('masilia_mailer', 'manage'));
        $site = $this->site($scope);
        if ($site === false) {
            return $this->unknownScope($scope);
        }
        $draft = $this->draft($request, self::scopeOf($scope));
        if ($draft instanceof JsonResponse) {
            return $draft;
        }

        try {
            $saved = $this->registry->save($draft[0], $draft[1]);
        } catch (InvalidTransportConfig $e) {
            return $this->error('invalid_transport', $e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY, $e->problems);
        }

        return new JsonResponse(['scope' => self::scopeOf($scope), 'transport' => self::transport($saved), 'status' => $this->statusOf(self::scopeOf($scope))]);
    }

    #[Route('/transports/{scope}', name: self::ROUTE_PREFIX.'remove', requirements: ['scope' => '[^/]+'], methods: ['DELETE'])]
    public function remove(string $scope): JsonResponse
    {
        $this->denyAccessUnlessGranted(new Attribute('masilia_mailer', 'manage'));
        if ($this->site($scope) === false) {
            return $this->unknownScope($scope);
        }
        $this->registry->delete(self::scopeOf($scope));

        return new JsonResponse(['scope' => self::scopeOf($scope), 'transport' => null, 'status' => $this->statusOf(self::scopeOf($scope))]);
    }

    /**
     * Sends a test mail by the transport the scope uses, or by the one in the form (`transport`, not saved yet: the secrets it leaves
     * empty are the saved ones).
     */
    #[Route('/transports/{scope}/test', name: self::ROUTE_PREFIX.'test', requirements: ['scope' => '[^/]+'], methods: ['POST'])]
    public function test(Request $request, string $scope): JsonResponse
    {
        $this->denyAccessUnlessGranted(new Attribute('masilia_mailer', 'manage'));
        $site = $this->site($scope);
        if ($site === false) {
            return $this->unknownScope($scope);
        }
        $body = $this->body($request);
        if ($body === null) {
            return $this->error('invalid_body', 'The body must be a JSON object.', Response::HTTP_BAD_REQUEST);
        }

        $to = is_string($body['to'] ?? null) ? trim($body['to']) : '';
        $from = is_string($body['from'] ?? null) && trim($body['from']) !== '' ? trim($body['from']) : ($site->email ?? '');
        $problems = [];
        if (filter_var($to, \FILTER_VALIDATE_EMAIL) === false) {
            $problems[] = ['path' => 'to', 'message' => 'A valid email address is expected.'];
        }
        if (filter_var($from, \FILTER_VALIDATE_EMAIL) === false) {
            $problems[] = ['path' => 'from', 'message' => $from === '' ? 'No sender: give one, or set the email of the site.' : 'A valid email address is expected.'];
        }
        $draft = null;
        if (isset($body['transport'])) {
            $draft = $this->draft($request, self::scopeOf($scope), 'transport');
            if ($draft instanceof JsonResponse) {
                return $draft;
            }
        }
        if ($problems !== []) {
            return $this->error('invalid_test', 'The test mail cannot be sent.', Response::HTTP_UNPROCESSABLE_ENTITY, $problems);
        }

        try {
            $this->tester->send(self::scopeOf($scope), $to, $from, $draft[0] ?? null, $draft[1] ?? []);
        } catch (InvalidTransportConfig $e) {
            return $this->error('invalid_transport', $e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY, $e->problems);
        } catch (Throwable $e) {
            // What the provider answered, as it came: it is what the administrator needs to read.
            return $this->error('send_failed', $e->getMessage(), Response::HTTP_BAD_GATEWAY);
        }

        return new JsonResponse(['ok' => true, 'to' => $to, 'from' => $from]);
    }

    /** @return list<array<string, mixed>> */
    private function scopes(): array
    {
        $saved = [];
        foreach ($this->registry->list() as $config) {
            $saved[$config->scope] = $config;
        }

        $scopes = [['scope' => TransportConfig::DEFAULT_SCOPE, 'segment' => self::DEFAULT_SEGMENT, 'name' => null, 'email' => null]];
        foreach ($this->sites->list() as $site) {
            $scopes[] = ['scope' => $site->identifier, 'segment' => $site->identifier, 'name' => $site->name, 'email' => $site->email];
        }

        return array_map(fn (array $scope): array => $scope + [
            'transport' => isset($saved[$scope['scope']]) ? self::transport($saved[$scope['scope']]) : null,
            'status' => $this->statusOf($scope['scope']),
        ], $scopes);
    }

    /** @return array{source: string, provider: string|null, reason: string|null} */
    private function statusOf(string $scope): array
    {
        $resolved = $this->status->resolve($scope);

        return ['source' => $resolved->source->value, 'provider' => $resolved->provider, 'reason' => $resolved->reason];
    }

    /**
     * The site of a scope of the path: null for the default scope, false when there is no such site.
     */
    private function site(string $scope): Site|false|null
    {
        if ($scope === self::DEFAULT_SEGMENT) {
            return null;
        }

        return $this->sites->find($scope) ?? false;
    }

    private static function scopeOf(string $segment): string
    {
        return $segment === self::DEFAULT_SEGMENT ? TransportConfig::DEFAULT_SCOPE : $segment;
    }

    /** @return array<string, mixed>|null null when the body is not a JSON object */
    private function body(Request $request): ?array
    {
        $body = json_decode($request->getContent(), true);

        return is_array($body) && !array_is_list($body) ? $body : null;
    }

    /**
     * The transport and its secrets from the body of the request (or from its `$key` object).
     *
     * @return array{TransportConfig, array<string, string>}|JsonResponse the problems, when the body is not what is expected
     */
    private function draft(Request $request, string $scope, ?string $key = null): array|JsonResponse
    {
        $body = $this->body($request);
        $body = $key === null ? $body : ($body[$key] ?? null);
        if (!is_array($body) || array_is_list($body)) {
            return $this->error('invalid_body', 'The body must be a JSON object.', Response::HTTP_BAD_REQUEST);
        }

        $problems = [];
        $options = self::strings($body['options'] ?? [], 'options', $problems);
        $secrets = self::strings($body['secrets'] ?? [], 'secrets', $problems);
        $provider = is_string($body['provider'] ?? null) ? $body['provider'] : '';
        $variant = is_string($body['variant'] ?? null) ? $body['variant'] : '';
        if ($problems !== []) {
            return $this->error('invalid_body', 'The transport is not what is expected.', Response::HTTP_UNPROCESSABLE_ENTITY, $problems);
        }

        return [new TransportConfig($scope, $provider, $variant, $options, [], ($body['enabled'] ?? true) !== false), $secrets];
    }

    /**
     * The texts of an object of the body (options, secrets). A switch is the text the transports read ("1" or "0"); what is neither is a problem.
     *
     * @param list<array{path: string, message: string}> $problems
     *
     * @return array<string, string>
     */
    private static function strings(mixed $values, string $name, array &$problems): array
    {
        if (!is_array($values) || ($values !== [] && array_is_list($values))) {
            $problems[] = ['path' => $name, 'message' => 'An object is expected.'];

            return [];
        }

        $texts = [];
        foreach ($values as $field => $value) {
            if (is_string($value) || is_int($value)) {
                $texts[(string) $field] = (string) $value;
            } elseif (is_bool($value)) {
                $texts[(string) $field] = $value ? '1' : '0';
            } elseif ($value !== null) {
                $problems[] = ['path' => $name.'.'.$field, 'message' => 'A text is expected.'];
            }
        }

        return $texts;
    }

    /** @return array<string, mixed> */
    private static function transport(TransportConfig $config): array
    {
        return [
            'provider' => $config->provider,
            'variant' => $config->variant,
            'options' => $config->options,
            'secretsSet' => $config->secretsSet,
            'enabled' => $config->enabled,
            'updatedAt' => $config->updatedAt?->format(\DATE_ATOM),
        ];
    }

    /** @return array<string, mixed> */
    private static function provider(Provider $provider): array
    {
        return [
            'key' => $provider->key,
            'label' => $provider->label,
            'package' => $provider->package,
            'installed' => $provider->installed,
            'variants' => $provider->variants,
            'fields' => array_map(static fn ($field): array => [
                'key' => $field->key,
                'role' => $field->role,
                'type' => $field->type,
                'secret' => $field->secret,
                'required' => $field->required,
                'variants' => $field->variants,
                'default' => $field->default,
            ], $provider->fields),
        ];
    }

    private function unknownScope(string $scope): JsonResponse
    {
        return $this->error('not_found', sprintf('There is no site "%s" in the registry.', $scope), Response::HTTP_NOT_FOUND);
    }

    /** @param list<array{path: string, message: string}> $problems */
    private function error(string $code, string $message, int $status, array $problems = []): JsonResponse
    {
        return new JsonResponse(['error' => ['code' => $code, 'message' => $message], 'problems' => $problems], $status);
    }
}
