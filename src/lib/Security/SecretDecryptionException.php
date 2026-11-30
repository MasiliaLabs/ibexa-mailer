<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Security;

use RuntimeException;

/**
 * A stored secret cannot be read: it was written with another key, or it was altered.
 *
 * @internal
 */
final class SecretDecryptionException extends RuntimeException
{
}
