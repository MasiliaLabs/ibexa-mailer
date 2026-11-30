<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Test;

use Masilia\Contracts\IbexaMailer\InvalidTransportConfig;
use Masilia\Contracts\IbexaMailer\TestMailer;
use Masilia\Contracts\IbexaMailer\TransportConfig;
use Masilia\IbexaMailer\Persistence\DoctrineTransportRegistry;
use Masilia\IbexaMailer\Provider\DsnBuilder;
use Masilia\IbexaMailer\Security\SecretDecryptionException;
use Masilia\IbexaMailer\Transport\TransportBuilder;
use Masilia\IbexaMailer\Transport\TransportResolver;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Sends one plain mail through the transport that a scope really uses, or through a transport that is only a draft in a form (the
 * secrets it leaves empty are the saved ones). An error of the provider is raised as it came: it is what the administrator is after.
 *
 * @internal
 */
final readonly class TransportTester implements TestMailer
{
    public function __construct(
        private TransportResolver $resolver,
        private DoctrineTransportRegistry $registry,
        private DsnBuilder $dsnBuilder,
        private TransportBuilder $builder,
    ) {
    }

    public function send(string $scope, string $to, string $from, ?TransportConfig $draft = null, array $draftSecrets = []): void
    {
        $transport = $draft === null
            ? $this->resolver->transportFor($scope)
            : $this->builder->fromDsn($this->dsnBuilder->build($draft, $this->withSavedSecrets($scope, $draft, $draftSecrets)));

        $transport->send(
            (new Email())
                ->from(new Address($from))
                ->to(new Address($to))
                ->subject('Test mail')
                ->text(sprintf("This is a test mail.\n\nIt was sent by the transport of %s. If you read it, the mail of this site works.\n", $scope === TransportConfig::DEFAULT_SCOPE ? 'the default scope' : 'the site "'.$scope.'"')),
        );
    }

    /**
     * @param array<string, string> $secrets
     *
     * @return array<string, string>
     *
     * @throws InvalidTransportConfig never: the draft is checked when the DSN is built
     */
    private function withSavedSecrets(string $scope, TransportConfig $draft, array $secrets): array
    {
        $saved = $this->registry->find($scope);
        if ($saved === null || $saved->provider !== $draft->provider) {
            return $secrets;
        }
        try {
            $before = $this->registry->secrets($scope);
        } catch (SecretDecryptionException) {
            return $secrets;
        }
        foreach ($before as $key => $value) {
            if (($secrets[$key] ?? '') === '') {
                $secrets[$key] = $value;
            }
        }

        return $secrets;
    }
}
