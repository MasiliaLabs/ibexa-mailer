<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMailer;

/** What carries the mail of a scope right now, and why. It never holds a secret. */
final readonly class ResolvedTransport
{
    /**
     * @param string      $scope    the scope asked for
     * @param string|null $provider key of the provider; for the fallback, the scheme of the DSN of the project
     * @param string|null $reason   why a higher level was passed over (not saved, disabled, bridge not installed, secret unreadable...)
     */
    public function __construct(
        public string $scope,
        public TransportSource $source,
        public ?string $provider,
        public ?string $reason = null,
    ) {
    }
}
