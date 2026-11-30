<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Security;

use RuntimeException;

/**
 * The key that encrypts the secrets of the transports is missing or not usable.
 *
 * @internal
 */
final class SecretConfigurationException extends RuntimeException
{
}
