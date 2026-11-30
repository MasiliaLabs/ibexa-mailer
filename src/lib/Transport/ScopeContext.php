<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Transport;

/**
 * The scope a message was queued for, while a worker sends it: the worker has no request, so no siteaccess, and the scope travels with
 * the message (see SiteScopeStamp). Empty outside of that.
 *
 * @internal
 */
final class ScopeContext
{
    private ?string $scope = null;

    public function current(): ?string
    {
        return $this->scope;
    }

    /**
     * Runs the callback with the scope set, and puts back what was there before, whatever happens.
     *
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function with(string $scope, callable $callback): mixed
    {
        $before = $this->scope;
        $this->scope = $scope;
        try {
            return $callback();
        } finally {
            $this->scope = $before;
        }
    }
}
