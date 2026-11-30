<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Transport;

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

/**
 * The transport behind `masilia://default`: it hands each message to the transport of the scope it is sent for, chosen at the moment
 * it is sent.
 *
 * @internal
 */
final readonly class MasiliaTransport implements TransportInterface
{
    public function __construct(private TransportResolver $resolver, private CurrentSite $currentSite)
    {
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        return $this->resolver->transportFor($this->currentSite->scope())->send($message, $envelope);
    }

    public function __toString(): string
    {
        return 'masilia://default';
    }
}
