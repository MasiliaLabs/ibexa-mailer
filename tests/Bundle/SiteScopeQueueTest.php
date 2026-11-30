<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Tests\Bundle;

use Ibexa\Core\MVC\Symfony\SiteAccess;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\Bundle\IbexaMailer\EventListener\QueuedSiteScopeListener;
use Masilia\Bundle\IbexaMailer\Messenger\SiteScopeMiddleware;
use Masilia\Bundle\IbexaMailer\Messenger\SiteScopeStamp;
use Masilia\Contracts\IbexaSites\Site;
use Masilia\Contracts\IbexaSites\SiteAccessDefinition;
use Masilia\Contracts\IbexaSites\SiteRegistry;
use Masilia\Contracts\IbexaSites\SiteStatus;
use Masilia\IbexaMailer\Transport\CurrentSite;
use Masilia\IbexaMailer\Transport\ScopeContext;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Mailer\Transport\NullTransport;
use Symfony\Component\Messenger\Envelope as BusEnvelope;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/** The scope of a queued mail: put on it when it is queued, and given back to the worker that sends it. */
final class SiteScopeQueueTest extends TestCase
{
    private ScopeContext $context;
    private QueuedSiteScopeListener $listener;

    protected function setUp(): void
    {
        $this->context = new ScopeContext();
        $siteAccesses = $this->createMock(SiteAccessServiceInterface::class);
        $siteAccesses->method('getCurrent')->willReturn(new SiteAccess('acme_fr'));
        $sites = $this->createMock(SiteRegistry::class);
        $sites->method('list')->willReturn([new Site('acme', 'Acme', SiteStatus::Active, 2, 'acme', [new SiteAccessDefinition('acme_fr', ['fre-FR'], 'acme.test')])]);
        $this->listener = new QueuedSiteScopeListener(new CurrentSite($siteAccesses, $sites, $this->context));
    }

    public function testAQueuedMailGetsTheStampOfTheCurrentScope(): void
    {
        $event = $this->event(queued: true);

        $this->listener->onMessage($event);

        self::assertEquals([new SiteScopeStamp('acme')], $event->getStamps());
    }

    public function testAMailThatIsNotQueuedGetsNone(): void
    {
        $event = $this->event(queued: false);

        // Symfony Mailer refuses a stamp on a message that is not queued (it raises): none must be added.
        $this->listener->onMessage($event);

        self::assertFalse($event->isQueued());
    }

    public function testTheMiddlewareGivesTheScopeToTheHandlerAndTakesItBack(): void
    {
        $seen = [];
        $bus = $this->bus($seen);

        $bus->dispatch(new SendEmailMessage(new RawMessage('x')), [new SiteScopeStamp('acme')]);
        $bus->dispatch(new SendEmailMessage(new RawMessage('x')), [new SiteScopeStamp('')]);

        self::assertSame(['acme', ''], $seen);
        self::assertNull($this->context->current());
    }

    public function testTheMiddlewareDoesNothingWithoutAStampOrForAnotherMessage(): void
    {
        $seen = [];
        $bus = $this->bus($seen);

        $bus->dispatch(new SendEmailMessage(new RawMessage('x')));
        $bus->dispatch(new stdClass(), [new SiteScopeStamp('acme')]);

        self::assertSame([null, null], $seen);
    }

    public function testTheScopeIsTakenBackWhenTheSendingFails(): void
    {
        $bus = new MessageBus([
            new SiteScopeMiddleware($this->context),
            new class implements MiddlewareInterface {
                public function handle(BusEnvelope $envelope, StackInterface $stack): BusEnvelope
                {
                    throw new RuntimeException('the provider refused');
                }
            },
        ]);

        try {
            $bus->dispatch(new SendEmailMessage(new RawMessage('x')), [new SiteScopeStamp('acme')]);
            self::fail('Swallowed.');
        } catch (RuntimeException) {
            self::assertNull($this->context->current());
        }
    }

    public function testTheStampOfARealMailerReachesTheWorkerThroughTheBus(): void
    {
        // What Symfony Mailer does for real: the listeners get a copy of the message, and the bus only gets the stamps of the event.
        $seen = [];
        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber($this->listener);
        $mailer = new Mailer(new NullTransport(), $this->bus($seen), $dispatcher);

        $mailer->send((new Email())->from('a@example.com')->to('b@example.com')->subject('s')->text('t'));

        self::assertSame(['acme'], $seen);
    }

    /** @param list<string|null> $seen the scope each handled mail was handled with */
    private function bus(array &$seen): MessageBus
    {
        $context = $this->context;

        return new MessageBus([
            new SiteScopeMiddleware($context),
            new class($context, $seen) implements MiddlewareInterface {
                /** @param list<string|null> $seen */
                public function __construct(private readonly ScopeContext $context, private array &$seen)
                {
                }

                public function handle(BusEnvelope $envelope, StackInterface $stack): BusEnvelope
                {
                    $this->seen[] = $this->context->current();

                    return $envelope;
                }
            },
        ]);
    }

    private function event(bool $queued): MessageEvent
    {
        $message = (new Email())->from('a@example.com')->to('b@example.com')->subject('s')->text('t');

        return new MessageEvent($message, Envelope::create($message), 'masilia://default', $queued);
    }
}
