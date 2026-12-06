<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Form\Processor;

use Ibexa\ContentForms\Event\FormActionEvent;
use Masilia\Contracts\IbexaForm\Definition\Confirmation;
use Masilia\IbexaForm\Form\ActionDispatcher\SubmissionDispatcher;
use Masilia\IbexaForm\Form\RedirectAfterSubmission;
use Masilia\IbexaForm\Form\SubmissionData;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Throwable;

/**
 * The last one: it says where the visitor goes. Back to the page with the message of the form (`?masilia_form_sent=…`, at the
 * form), or to the page the editor chose. It runs even for a form a robot filled: that visitor is told it worked.
 *
 * @internal
 */
final readonly class ConfirmationProcessor implements EventSubscriberInterface
{
    /** The route of Ibexa that gives the address of a location (the name it documents, written here: it is a name of a route, not a class). */
    private const string URL_ALIAS_ROUTE = 'ibexa.url.alias';

    public function __construct(private RequestStack $requests, private UrlGeneratorInterface $urls)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [SubmissionDispatcher::EVENT => ['onSubmit', 10]];
    }

    public function onSubmit(FormActionEvent $event): void
    {
        $main = $this->requests->getMainRequest();
        $data = $event->getData();
        \assert($data instanceof SubmissionData);
        if ($main === null) {
            return;
        }

        $confirmation = $data->definition->confirmation;
        $url = null;
        if ($confirmation->type === Confirmation::LOCATION && $confirmation->locationId !== null) {
            try {
                $url = $this->urls->generate(self::URL_ALIAS_ROUTE, ['locationId' => $confirmation->locationId]);
            } catch (Throwable) {
                // the page is gone: the visitor is told on this page rather than sent nowhere
            }
        }

        $url ??= sprintf(
            '%s%s?%s#%s',
            $main->getBaseUrl(),
            $main->getPathInfo(),
            http_build_query([...$main->query->all(), RedirectAfterSubmission::QUERY_PARAMETER => $data->context->sentToken()]),
            $data->context->anchor(),
        );

        $main->attributes->set(RedirectAfterSubmission::ATTRIBUTE, $url);
    }
}
