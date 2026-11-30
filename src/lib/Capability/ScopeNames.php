<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Capability;

use Masilia\Contracts\IbexaMailer\TransportConfig;
use Masilia\Contracts\IbexaSites\SiteRegistry;

/**
 * How the assistant names a scope: "default", or the identifier of a site.
 *
 * @internal
 */
final readonly class ScopeNames
{
    public const string DEFAULT = 'default';

    public function __construct(private SiteRegistry $sites)
    {
    }

    /** The scope a name stands for (empty for the default scope), or null when there is no such site. */
    public function scopeOf(string $name): ?string
    {
        $name = trim($name);
        if ($name === self::DEFAULT || $name === TransportConfig::DEFAULT_SCOPE) {
            return TransportConfig::DEFAULT_SCOPE;
        }

        return $this->sites->find($name)?->identifier;
    }

    /** What the assistant is told for a scope. */
    public static function nameOf(string $scope): string
    {
        return $scope === TransportConfig::DEFAULT_SCOPE ? self::DEFAULT : $scope;
    }

    /** @return list<string> */
    public function all(): array
    {
        return [self::DEFAULT, ...array_map(static fn ($site): string => $site->identifier, $this->sites->list())];
    }
}
