<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Bundle;

use Masilia\Bundle\IbexaFormBuilder\Controller\FormMailsApiController;
use Masilia\Bundle\IbexaFormBuilder\EventListener\CsrfTokenSubscriber;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/** A write (or a preview) of the API of the mails carries the CSRF token of the admin; without it the controller never runs. */
final class CsrfTokenSubscriberTest extends TestCase
{
    private function event(string $method, ?string $token, string $action = 'save'): ControllerEvent
    {
        $request = Request::create('/api/masilia/form-mails/sites/x', $method);
        if ($token !== null) {
            $request->headers->set(CsrfTokenSubscriber::HEADER, $token);
        }
        $controller = (new ReflectionClass(FormMailsApiController::class))->newInstanceWithoutConstructor();

        return new ControllerEvent($this->createStub(HttpKernelInterface::class), [$controller, $action], $request, HttpKernelInterface::MAIN_REQUEST);
    }

    private function subscriber(): CsrfTokenSubscriber
    {
        $tokens = $this->createStub(CsrfTokenManagerInterface::class);
        $tokens->method('isTokenValid')->willReturnCallback(static fn (CsrfToken $t): bool => $t->getValue() === 'good');

        return new CsrfTokenSubscriber($tokens, 'rest');
    }

    public function testAWriteWithoutAValidTokenIsRefusedBeforeTheControllerRuns(): void
    {
        foreach (['PUT', 'DELETE', 'POST'] as $method) {
            foreach ([null, '', 'bad'] as $token) {
                $event = $this->event($method, $token);
                $this->subscriber()->onController($event);

                $response = ($event->getController())();
                self::assertInstanceOf(JsonResponse::class, $response, $method);
                self::assertSame(403, $response->getStatusCode());
                self::assertSame('csrf', json_decode((string) $response->getContent(), true)['error']['code']);
            }
        }
    }

    public function testAWriteWithTheTokenAndAnyReadGoThrough(): void
    {
        $write = $this->event('PUT', 'good');
        $this->subscriber()->onController($write);
        self::assertIsArray($write->getController(), 'the controller is left as it was');

        $read = $this->event('GET', null, 'read');
        $this->subscriber()->onController($read);
        self::assertIsArray($read->getController());
    }

    public function testAnotherControllerIsNotAskedForTheToken(): void
    {
        $event = new ControllerEvent($this->createStub(HttpKernelInterface::class), static fn (): string => 'other', Request::create('/x', 'POST'), HttpKernelInterface::MAIN_REQUEST);

        $this->subscriber()->onController($event);

        self::assertSame('other', ($event->getController())());
    }
}
