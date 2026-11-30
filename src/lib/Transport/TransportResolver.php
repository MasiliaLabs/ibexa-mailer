<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Transport;

use Masilia\Contracts\IbexaMailer\MailerStatus;
use Masilia\Contracts\IbexaMailer\ProviderCatalog;
use Masilia\Contracts\IbexaMailer\ResolvedTransport;
use Masilia\Contracts\IbexaMailer\TransportConfig;
use Masilia\Contracts\IbexaMailer\TransportSource;
use Masilia\IbexaMailer\Persistence\DoctrineTransportRegistry;
use Masilia\IbexaMailer\Provider\DsnBuilder;
use Masilia\IbexaMailer\Security\SecretDecryptionException;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Throwable;

/**
 * Decides which transport carries the mail of a scope: the one saved for the site, else the default one, else the DSN of the project.
 * A level that cannot be used (disabled, a bridge that is not installed, secrets that cannot be decrypted, settings the transport refuses)
 * is passed over, and the reason is kept and logged, so that mail still goes out and someone can see why it is not by the expected way.
 * An error of the provider itself, when it sends, is not caught: it is raised as it would be without this package.
 *
 * The transports made are kept, and made again as soon as what they were made from changes (a long-running worker sees the admin).
 *
 * @internal
 */
final class TransportResolver implements MailerStatus
{
    /** @var array<string, array{fingerprint: string, transport: TransportInterface}> */
    private array $built = [];
    private ?TransportInterface $fallback = null;

    public function __construct(
        private readonly DoctrineTransportRegistry $registry,
        private readonly ProviderCatalog $catalog,
        private readonly DsnBuilder $dsnBuilder,
        private readonly TransportBuilder $builder,
        private readonly LoggerInterface $logger,
        #[SensitiveParameter]
        private readonly string $fallbackDsn,
    ) {
    }

    public function resolve(string $scope): ResolvedTransport
    {
        return $this->pick($scope)[0];
    }

    public function transportFor(string $scope): TransportInterface
    {
        [, $transport] = $this->pick($scope);

        return $transport ?? $this->fallback ??= $this->builder->fromString($this->fallbackDsn);
    }

    /** @return array{ResolvedTransport, TransportInterface|null} the transport is null for the fallback, which is only made when it is needed */
    private function pick(string $scope): array
    {
        $reasons = [];
        $levels = $scope === TransportConfig::DEFAULT_SCOPE ? [TransportConfig::DEFAULT_SCOPE] : [$scope, TransportConfig::DEFAULT_SCOPE];
        foreach ($levels as $level) {
            $who = $level === TransportConfig::DEFAULT_SCOPE ? 'The default transport' : 'The transport of this site';
            $config = $this->registry->find($level);
            if ($config === null) {
                $reasons[] = $who.' is not set.';

                continue;
            }
            if (!$config->enabled) {
                $reasons[] = $who.' is disabled.';

                continue;
            }

            $made = $this->make($level, $config, $who);
            if (is_string($made)) {
                $reasons[] = $made;

                continue;
            }

            $source = $level === TransportConfig::DEFAULT_SCOPE ? TransportSource::Default : TransportSource::Site;

            return [new ResolvedTransport($scope, $source, $config->provider, $reasons === [] ? null : implode(' ', $reasons)), $made];
        }

        // Every level has said why it was passed over: the fallback always has a reason.
        return [new ResolvedTransport($scope, TransportSource::Fallback, self::scheme($this->fallbackDsn), implode(' ', $reasons)), null];
    }

    /** @return TransportInterface|string the transport, or why there is none */
    private function make(string $level, TransportConfig $config, string $who): TransportInterface|string
    {
        $provider = $this->catalog->find($config->provider);
        if ($provider === null || !$provider->installed) {
            return $this->unusable($level, $who, sprintf('%s needs a bridge that is not installed (composer require %s).', $provider->label ?? $config->provider, $provider->package ?? $config->provider));
        }

        try {
            $secrets = $this->registry->secrets($level);
        } catch (SecretDecryptionException) {
            return $this->unusable($level, $who, 'Its secrets cannot be decrypted (the encryption key changed): enter them again.');
        }

        $fingerprint = sha1(json_encode([$config->provider, $config->variant, $config->options, $secrets], \JSON_THROW_ON_ERROR));
        if (($this->built[$level]['fingerprint'] ?? null) === $fingerprint) {
            return $this->built[$level]['transport'];
        }

        try {
            $transport = $this->builder->fromDsn($this->dsnBuilder->build($config, $secrets));
        } catch (Throwable $e) {
            return $this->unusable($level, $who, 'Its settings cannot be used: '.$e->getMessage());
        }
        $this->built[$level] = ['fingerprint' => $fingerprint, 'transport' => $transport];

        return $transport;
    }

    private function unusable(string $level, string $who, string $why): string
    {
        $this->logger->error('The mail transport of the scope "{scope}" is not used: {why}', ['scope' => $level === '' ? 'default' : $level, 'why' => $why]);

        return $who.' cannot be used. '.$why;
    }

    /** The scheme of a DSN, and nothing else: the rest holds the secrets of the project. */
    private static function scheme(#[SensitiveParameter] string $dsn): ?string
    {
        $scheme = strstr($dsn, ':', true);

        return $scheme === false || $scheme === '' ? null : $scheme;
    }
}
