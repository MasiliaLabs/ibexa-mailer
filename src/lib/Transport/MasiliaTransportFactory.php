<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Transport;

use Symfony\Component\Mailer\Exception\UnsupportedSchemeException;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mailer\Transport\TransportFactoryInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * Gives Symfony Mailer the scheme `masilia://default`: `framework.mailer.dsn` names it, and what the mail goes through is then set in
 * the admin.
 *
 * @internal
 */
final readonly class MasiliaTransportFactory implements TransportFactoryInterface
{
    private const string SCHEME = 'masilia';

    public function __construct(private MasiliaTransport $transport)
    {
    }

    public function create(Dsn $dsn): TransportInterface
    {
        if (!$this->supports($dsn)) {
            throw new UnsupportedSchemeException($dsn, self::SCHEME, [self::SCHEME]);
        }

        return $this->transport;
    }

    public function supports(Dsn $dsn): bool
    {
        return $dsn->getScheme() === self::SCHEME;
    }
}
