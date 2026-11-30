<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMailer;

use InvalidArgumentException;

/** A transport that cannot be saved: the problems say why, by path of field. */
final class InvalidTransportConfig extends InvalidArgumentException
{
    /** @param list<array{path: string, message: string}> $problems */
    public function __construct(public readonly array $problems)
    {
        parent::__construct(implode(' ', array_map(static fn (array $problem): string => $problem['message'], $problems)));
    }
}
