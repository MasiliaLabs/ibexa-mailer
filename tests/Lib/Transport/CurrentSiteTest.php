<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Tests\Lib\Transport;

use Ibexa\Core\MVC\Symfony\SiteAccess;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\Contracts\IbexaSites\Site;
use Masilia\Contracts\IbexaSites\SiteAccessDefinition;
use Masilia\Contracts\IbexaSites\SiteRegistry;
use Masilia\Contracts\IbexaSites\SiteStatus;
use Masilia\IbexaMailer\Transport\CurrentSite;
use Masilia\IbexaMailer\Transport\ScopeContext;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CurrentSiteTest extends TestCase
{
    public function testTheScopeIsTheSiteOfTheCurrentSiteaccessFrontOrAdmin(): void
    {
        $context = new ScopeContext();

        self::assertSame('acme', $this->current('acme_fr', $context)->scope());
        self::assertSame('acme', $this->current('acme_admin', $context)->scope());
        self::assertSame('other', $this->current('other_en', $context)->scope());
    }

    public function testASiteaccessOutsideTheRegistryOrNoSiteaccessIsTheDefaultScope(): void
    {
        $context = new ScopeContext();

        self::assertSame('', $this->current('unknown', $context)->scope());
        self::assertSame('', $this->current(null, $context)->scope());
    }

    public function testTheScopeGivenToAWorkerComesBeforeTheSiteaccess(): void
    {
        $context = new ScopeContext();
        $current = $this->current('acme_fr', $context);

        self::assertSame('other', $context->with('other', static fn (): string => $current->scope()));
        self::assertSame('', $context->with('', static fn (): string => $current->scope()), 'The default scope given to a worker is a scope, not an absence.');
        self::assertSame('acme', $current->scope());
    }

    public function testTheContextIsPutBackWhateverHappensAndNests(): void
    {
        $context = new ScopeContext();

        try {
            $context->with('a', static function (): void {
                throw new RuntimeException('sending failed');
            });
            self::fail('Swallowed.');
        } catch (RuntimeException) {
            self::assertNull($context->current());
        }
        self::assertSame('b', $context->with('a', static fn (): ?string => $context->with('b', static fn (): ?string => $context->current())));
        self::assertNull($context->current());
    }

    private function current(?string $siteaccess, ScopeContext $context): CurrentSite
    {
        $siteAccesses = $this->createMock(SiteAccessServiceInterface::class);
        $siteAccesses->method('getCurrent')->willReturn($siteaccess === null ? null : new SiteAccess($siteaccess));
        $sites = $this->createMock(SiteRegistry::class);
        $sites->method('list')->willReturn([
            new Site('acme', 'Acme', SiteStatus::Active, 2, 'acme', [new SiteAccessDefinition('acme_fr', ['fre-FR'], 'acme.test')], adminSiteaccesses: [new SiteAccessDefinition('acme_admin', ['eng-GB'], 'admin.acme.test')]),
            new Site('other', 'Other', SiteStatus::Active, 3, 'other', [new SiteAccessDefinition('other_en', ['eng-GB'], 'other.test')]),
        ]);

        return new CurrentSite($siteAccesses, $sites, $context);
    }
}
