<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Transport;

use SensitiveParameter;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * Makes a transport of a DSN with the factories of Symfony Mailer: the ones of the framework and of the bridges, all but the one of
 * this package (its scheme is not a real transport, and a DSN of the project that named it would loop).
 *
 * @internal
 */
final class TransportBuilder
{
    private ?Transport $transport = null;

    /** @param iterable<Transport\TransportFactoryInterface> $factories */
    public function __construct(private readonly iterable $factories)
    {
    }

    public function fromDsn(Dsn $dsn): TransportInterface
    {
        return $this->transport()->fromDsnObject($dsn);
    }

    public function fromString(#[SensitiveParameter] string $dsn): TransportInterface
    {
        return $this->transport()->fromString($dsn);
    }

    private function transport(): Transport
    {
        return $this->transport ??= new Transport($this->factories);
    }
}
