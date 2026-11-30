<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Form\Processor;

use Ibexa\ContentForms\Event\FormActionEvent;
use Masilia\IbexaFormBuilder\Form\ActionDispatcher\SubmissionDispatcher;
use Masilia\IbexaFormBuilder\Form\FormFactory;
use Masilia\IbexaFormBuilder\Form\SubmissionRateLimiter;
use Masilia\IbexaFormBuilder\Form\TooManySubmissions;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The first to see a valid submission: it stops the visitor that sends too many, and sets aside what a robot sent. A form with its
 * honeypot filled is "sent" as far as the visitor can tell, and nothing is kept or mailed: the next processors are told to skip.
 *
 * @internal
 */
final readonly class GuardProcessor implements EventSubscriberInterface
{
    /** The payload the processors that keep and tell look at: when it is set, they do nothing. */
    public const string PAYLOAD_SKIP = 'skip';

    public function __construct(private SubmissionRateLimiter $limits, private RequestStack $requests)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [SubmissionDispatcher::EVENT => ['onSubmit', 100]];
    }

    public function onSubmit(FormActionEvent $event): void
    {
        $request = $this->requests->getMainRequest();
        if ($request !== null && ($wait = $this->limits->check($request)) !== null) {
            throw new TooManySubmissions($wait);
        }

        $honeypot = $event->getForm()->get(FormFactory::HONEYPOT)->getData();
        if (is_string($honeypot) && trim($honeypot) !== '') {
            $event->setPayload(self::PAYLOAD_SKIP, true);
        }
    }
}
