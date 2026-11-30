<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMailer\EventListener;

use Masilia\Bundle\IbexaMailer\Messenger\SiteScopeStamp;
use Masilia\IbexaMailer\Transport\CurrentSite;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Mailer\Event\MessageEvent;

/**
 * When a mail is queued, the scope it is sent for is added to it as a stamp. The stamps of this event are the only thing of it that
 * reaches the queue (Symfony Mailer gives the listeners a copy of the message), and the request, with its siteaccess, is gone when a
 * worker sends the mail.
 *
 * @internal
 */
final readonly class QueuedSiteScopeListener implements EventSubscriberInterface
{
    public function __construct(private CurrentSite $currentSite)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [MessageEvent::class => 'onMessage'];
    }

    public function onMessage(MessageEvent $event): void
    {
        if ($event->isQueued()) {
            $event->addStamp(new SiteScopeStamp($this->currentSite->scope()));
        }
    }
}
