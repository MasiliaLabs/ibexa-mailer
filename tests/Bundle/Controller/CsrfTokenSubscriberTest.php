<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Tests\Bundle\Controller;

use Masilia\Bundle\IbexaMailer\Controller\MailerApiController;
use Masilia\Bundle\IbexaMailer\Controller\MailerController;
use Masilia\Bundle\IbexaMailer\EventListener\CsrfTokenSubscriber;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/** A write of the mailer API needs the CSRF token of the admin: it is refused before the controller runs. */
final class CsrfTokenSubscriberTest extends TestCase
{
    public function testAWriteWithoutAValidTokenIsRefusedWith403(): void
    {
        foreach ([null, 'wrong'] as $token) {
            $event = $this->event('PUT', $token);

            $this->subscriber()->onController($event);

            $response = ($event->getController())();
            self::assertInstanceOf(Response::class, $response);
            self::assertSame(403, $response->getStatusCode());
            self::assertStringContainsString('"code":"csrf"', (string) $response->getContent());
        }
    }

    public function testAWriteWithTheTokenOfTheAdminIsLeftAlone(): void
    {
        $event = $this->event('DELETE', 'good');
        $before = $event->getController();

        $this->subscriber()->onController($event);

        self::assertSame($before, $event->getController());
    }

    public function testAReadAndAnotherControllerAreLeftAlone(): void
    {
        $read = $this->event('GET', null);
        $page = $this->event('PUT', null, new MailerController());
        $readBefore = $read->getController();
        $pageBefore = $page->getController();

        $this->subscriber()->onController($read);
        $this->subscriber()->onController($page);

        self::assertSame($readBefore, $read->getController());
        self::assertSame($pageBefore, $page->getController());
    }

    private function subscriber(): CsrfTokenSubscriber
    {
        $tokens = $this->createMock(CsrfTokenManagerInterface::class);
        $tokens->method('isTokenValid')->willReturnCallback(static fn (CsrfToken $token): bool => $token->getId() === 'rest-intention' && $token->getValue() === 'good');

        return new CsrfTokenSubscriber($tokens, 'rest-intention');
    }

    private function event(string $method, ?string $token, ?object $controller = null): ControllerEvent
    {
        $request = Request::create('/api/masilia/mailer/transports/acme', $method);
        if ($token !== null) {
            $request->headers->set('X-CSRF-Token', $token);
        }
        $controller ??= (new ReflectionClass(MailerApiController::class))->newInstanceWithoutConstructor();

        return new ControllerEvent($this->createStub(HttpKernelInterface::class), [$controller, $controller instanceof MailerController ? 'list' : 'save'], $request, HttpKernelInterface::MAIN_REQUEST);
    }
}
