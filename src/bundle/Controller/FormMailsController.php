<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaFormBuilder\Controller;

use Ibexa\Contracts\AdminUi\Controller\Controller;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Masilia\IbexaFormBuilder\Site\SiteLocator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The pages of the mails of the forms in the admin: the list of the sites, and the editor of the mails of one. Each is a shell that loads a
 * React application, which reads and writes through FormMailsApiController. Needs `masilia_form/manage_mails`.
 *
 * @internal
 */
final class FormMailsController extends Controller
{
    public const string ROUTE_LIST = 'masilia.form_mails.page';
    public const string ROUTE_EDIT = 'masilia.form_mails.edit';
    public const string TEMPLATE = '@ibexadesign/form_mails/page.html.twig';

    public function __construct(private readonly SiteLocator $sites)
    {
    }

    public function performAccessCheck(): void
    {
        parent::performAccessCheck();
        $this->denyAccessUnlessGranted(new Attribute('masilia_form', 'manage_mails'));
    }

    #[Route('/form-mails', name: self::ROUTE_LIST, methods: ['GET'])]
    public function page(): Response
    {
        return $this->render(self::TEMPLATE, ['view' => 'list', 'site' => null]);
    }

    /** The editor of the mails of a site; a site that does not exist is a 404. */
    #[Route('/form-mails/{site}', name: self::ROUTE_EDIT, requirements: ['site' => '[A-Za-z0-9_\-]+'], methods: ['GET'])]
    public function edit(string $site): Response
    {
        $found = $this->sites->find($site);
        if ($found === null) {
            throw $this->createNotFoundException(sprintf('The site "%s" does not exist.', $site));
        }

        return $this->render(self::TEMPLATE, ['view' => 'edit', 'site' => $found]);
    }
}
