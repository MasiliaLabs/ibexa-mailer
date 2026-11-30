<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMailer\Messenger;

use Symfony\Component\Messenger\Stamp\StampInterface;

/**
 * The scope (site) a mail was queued for. It is added when the message is queued, travels with it through the queue, and tells the
 * worker which transport to use: the worker has no siteaccess of its own.
 *
 * @internal
 */
final readonly class SiteScopeStamp implements StampInterface
{
    public function __construct(public string $scope)
    {
    }
}
