<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\EventListener;

use Masilia\Bundle\IbexaFormBuilder\EventListener\RedirectAfterSubmissionListener;
use Masilia\IbexaFormBuilder\Form\RedirectAfterSubmission;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

final class RedirectAfterSubmissionListenerTest extends TestCase
{
    private function event(Request $request, int $type = HttpKernelInterface::MAIN_REQUEST): ResponseEvent
    {
        return new ResponseEvent($this->createMock(HttpKernelInterface::class), $request, $type, new Response('the page'));
    }

    public function testAPageWhoseFormWasSentBecomesTheRedirection(): void
    {
        $request = Request::create('/contact', 'POST');
        $request->attributes->set(RedirectAfterSubmission::ATTRIBUTE, '/contact?masilia_form_sent=42-7#masilia-form-42-7');
        $event = $this->event($request);

        (new RedirectAfterSubmissionListener())->onResponse($event);

        self::assertInstanceOf(RedirectResponse::class, $event->getResponse());
        self::assertSame(303, $event->getResponse()->getStatusCode());
        self::assertSame('/contact?masilia_form_sent=42-7#masilia-form-42-7', $event->getResponse()->headers->get('Location'));
    }

    public function testAPageWithoutASentFormIsLeftAlone(): void
    {
        $event = $this->event(Request::create('/contact'));

        (new RedirectAfterSubmissionListener())->onResponse($event);

        self::assertSame('the page', $event->getResponse()->getContent());
    }

    public function testOnlyTheMainRequestIsTurnedIntoARedirection(): void
    {
        $request = Request::create('/_fragment');
        $request->attributes->set(RedirectAfterSubmission::ATTRIBUTE, '/elsewhere');
        $event = $this->event($request, HttpKernelInterface::SUB_REQUEST);

        (new RedirectAfterSubmissionListener())->onResponse($event);

        self::assertSame('the page', $event->getResponse()->getContent());
    }

    public function testItRunsBeforeTheListenersThatDressAResponse(): void
    {
        self::assertGreaterThan(0, RedirectAfterSubmissionListener::getSubscribedEvents()[KernelEvents::RESPONSE][1]);
    }
}
