<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaFormBuilder\EventListener;

use Masilia\IbexaFormBuilder\Form\RedirectAfterSubmission;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * A form is drawn by a fragment, and a fragment cannot redirect. Once the page is done, if a form of it was sent, the response of the
 * page (the main request) is replaced by the redirection that the processors asked for: the visitor does not send the form again by
 * reloading the page. The page that was drawn is thrown away, which costs little: a form is sent rarely.
 *
 * @internal
 */
final class RedirectAfterSubmissionListener implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        // before the listeners that dress a response, so that they dress the redirection
        return [KernelEvents::RESPONSE => ['onResponse', 10]];
    }

    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $url = $event->getRequest()->attributes->get(RedirectAfterSubmission::ATTRIBUTE);
        if (is_string($url) && $url !== '') {
            $event->setResponse(new RedirectResponse($url, RedirectResponse::HTTP_SEE_OTHER));
        }
    }
}
