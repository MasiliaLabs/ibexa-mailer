<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Transport;

use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\Contracts\IbexaMailer\TransportConfig;
use Masilia\Contracts\IbexaSites\SiteRegistry;

/**
 * The scope of the mail being sent: the one a worker was given, else the site of the current siteaccess, else the default scope (a
 * siteaccess that is not in the registry of sites, a command without siteaccess).
 *
 * @internal
 */
final readonly class CurrentSite
{
    public function __construct(
        private SiteAccessServiceInterface $siteAccesses,
        private SiteRegistry $sites,
        private ScopeContext $context,
    ) {
    }

    public function scope(): string
    {
        $given = $this->context->current();
        if ($given !== null) {
            return $given;
        }

        $name = $this->siteAccesses->getCurrent()?->name;
        if ($name === null) {
            return TransportConfig::DEFAULT_SCOPE;
        }
        foreach ($this->sites->list() as $site) {
            if ($site->siteaccess($name) !== null) {
                return $site->identifier;
            }
        }

        return TransportConfig::DEFAULT_SCOPE;
    }
}
