<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Form\Processor;

use Ibexa\ContentForms\Event\FormActionEvent;
use Ibexa\Core\MVC\Symfony\Routing\UrlAliasRouter;
use Masilia\Contracts\IbexaFormBuilder\Definition\Confirmation;
use Masilia\IbexaFormBuilder\Form\ActionDispatcher\SubmissionDispatcher;
use Masilia\IbexaFormBuilder\Form\RedirectAfterSubmission;
use Masilia\IbexaFormBuilder\Form\SubmissionData;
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
                $url = $this->urls->generate(UrlAliasRouter::URL_ALIAS_ROUTE_NAME, ['locationId' => $confirmation->locationId]);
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
