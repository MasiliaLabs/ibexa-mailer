<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMailer\Messenger;

use Masilia\IbexaMailer\Transport\ScopeContext;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;

/**
 * Around the sending of a queued mail: the scope it was queued for is the scope of the transport, for the time of the sending.
 *
 * @internal
 */
final readonly class SiteScopeMiddleware implements MiddlewareInterface
{
    public function __construct(private ScopeContext $context)
    {
    }

    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $stamp = $envelope->last(SiteScopeStamp::class);
        if (!$envelope->getMessage() instanceof SendEmailMessage || !$stamp instanceof SiteScopeStamp) {
            return $stack->next()->handle($envelope, $stack);
        }

        return $this->context->with($stamp->scope, static fn (): Envelope => $stack->next()->handle($envelope, $stack));
    }
}
