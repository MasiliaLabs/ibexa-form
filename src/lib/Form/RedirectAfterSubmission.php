<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Form;

/**
 * Where the visitor goes once a form is sent. A form is drawn by a fragment, and a fragment cannot redirect: the processor leaves
 * the address in an attribute of the main request, and a listener of that request turns its response into the redirection.
 *
 * @internal
 */
final class RedirectAfterSubmission
{
    public const string ATTRIBUTE = '_masilia_form_redirect';

    /** The query parameter that makes the page show the confirmation of the form: `?masilia_form_sent=<contentId>-<fieldDefinitionId>`. */
    public const string QUERY_PARAMETER = 'masilia_form_sent';
}
