<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaForm\Controller;

use Ibexa\Contracts\AdminUi\Controller\Controller;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Masilia\Contracts\IbexaSites\Site;
use Masilia\IbexaForm\Admin\InvalidMailSettings;
use Masilia\IbexaForm\Admin\MailImageInfo;
use Masilia\IbexaForm\Admin\MailImageProblem;
use Masilia\IbexaForm\Admin\MailPreview;
use Masilia\IbexaForm\Admin\MailSettingsEditor;
use Masilia\IbexaForm\Site\SiteLocator;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Throwable;

/**
 * What the scripts of the page of the mails ask for, as JSON: the sites, the settings of a site, the writes (save, back to the defaults), the
 * preview of a mail with settings that are not saved, and the thumbnail of an image. Everything needs `masilia_form/manage_mails`. A write,
 * and the preview, carry the CSRF token of the page in the X-CSRF-Token header (see CsrfTokenSubscriber).
 *
 * @internal
 */
#[Route('/api/masilia/form-mails')]
final class FormMailsApiController extends Controller
{
    public const string ROUTE_PREFIX = 'masilia.form_mails.api.';

    public function __construct(
        private readonly SiteLocator $sites,
        private readonly MailSettingsEditor $editor,
        private readonly MailPreview $preview,
        private readonly MailImageInfo $images,
        private readonly LoggerInterface $logger,
        private readonly PermissionResolver $permissions,
    ) {
    }

    public function performAccessCheck(): void
    {
        parent::performAccessCheck();
        $this->denyAccessUnlessGranted(new Attribute('masilia_form', 'manage_mails'));
    }

    #[Route('/sites', name: self::ROUTE_PREFIX.'sites', methods: ['GET'])]
    public function sites(): JsonResponse
    {
        return new JsonResponse(['sites' => array_map(fn (Site $site): array => [
            'identifier' => $site->identifier,
            'name' => $site->name,
            'design' => $site->design,
            'saved' => $this->editor->hasSettings($site),
        ], $this->sites->all())]);
    }

    #[Route('/sites/{site}', name: self::ROUTE_PREFIX.'read', requirements: ['site' => '[^/]+'], methods: ['GET'])]
    public function read(string $site): JsonResponse
    {
        $found = $this->sites->find($site);

        return $found === null ? $this->unknownSite($site) : new JsonResponse($this->editor->document($found));
    }

    #[Route('/sites/{site}', name: self::ROUTE_PREFIX.'save', requirements: ['site' => '[^/]+'], methods: ['PUT'])]
    public function save(Request $request, string $site): JsonResponse
    {
        $found = $this->sites->find($site);
        if ($found === null) {
            return $this->unknownSite($site);
        }
        $body = $this->body($request);
        if ($body === null) {
            return $this->error('invalid_body', 'The body must be a JSON object.', Response::HTTP_BAD_REQUEST);
        }

        try {
            $this->editor->save($found, $body, $this->userId());
        } catch (InvalidMailSettings $e) {
            return $this->error('invalid_settings', $e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY, $e->problems);
        }

        return new JsonResponse($this->editor->document($found));
    }

    #[Route('/sites/{site}', name: self::ROUTE_PREFIX.'reset', requirements: ['site' => '[^/]+'], methods: ['DELETE'])]
    public function reset(string $site): JsonResponse
    {
        $found = $this->sites->find($site);
        if ($found === null) {
            return $this->unknownSite($site);
        }
        $this->editor->reset($found);

        return new JsonResponse($this->editor->document($found));
    }

    /** The mail of the site with the settings of the body (not saved): `{mail: team|recap, language: eng-GB, settings: {…}}` */
    #[Route('/sites/{site}/preview', name: self::ROUTE_PREFIX.'preview', requirements: ['site' => '[^/]+'], methods: ['POST'])]
    public function preview(Request $request, string $site): JsonResponse
    {
        $found = $this->sites->find($site);
        if ($found === null) {
            return $this->unknownSite($site);
        }
        $body = $this->body($request);
        $settings = $body['settings'] ?? null;
        $mail = $body['mail'] ?? MailPreview::TEAM;
        $language = $body['language'] ?? null;
        if ($body === null || !is_array($settings) || !in_array($mail, [MailPreview::TEAM, MailPreview::RECAP], true) || !is_string($language) || preg_match('/^[a-z]{3}-[A-Z]{2}$/', $language) !== 1) {
            return $this->error('invalid_body', 'Expected {"mail": "team"|"recap", "language": "eng-GB", "settings": {…}}.', Response::HTTP_BAD_REQUEST);
        }

        try {
            return new JsonResponse(['html' => $this->preview->html($found, $settings, $mail, $language)]);
        } catch (InvalidMailSettings $e) {
            return $this->error('invalid_settings', $e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY, $e->problems);
        } catch (Throwable $e) {
            $this->logger->error('The preview of the mails of the site {site} failed: {message}', ['site' => $site, 'message' => $e->getMessage(), 'exception' => $e]);

            return $this->error('preview_failed', 'The preview could not be drawn: see the logs.', Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /** The name and the thumbnail of a content that was picked, with the rights of the person who is logged in */
    #[Route('/images/{contentId}', name: self::ROUTE_PREFIX.'image', requirements: ['contentId' => '\d+'], methods: ['GET'])]
    public function image(int $contentId): JsonResponse
    {
        try {
            return new JsonResponse($this->images->of($contentId));
        } catch (MailImageProblem $e) {
            return $this->error('image', $e->getMessage(), $e->status);
        }
    }

    private function unknownSite(string $site): JsonResponse
    {
        return $this->error('unknown_site', sprintf('There is no site "%s".', $site), Response::HTTP_NOT_FOUND);
    }

    /** @return array<mixed>|null null when the body is not a JSON object */
    private function body(Request $request): ?array
    {
        $decoded = json_decode($request->getContent(), true);

        return is_array($decoded) && !array_is_list($decoded) ? $decoded : null;
    }

    /** Who saves: the access check of the controller has let a user in, so there is one; the reference of nobody (0) is only the one of a test. */
    private function userId(): ?int
    {
        $id = $this->permissions->getCurrentUserReference()->getUserId();

        return $id > 0 ? $id : null;
    }

    /** @param list<array{path: string, message: string}> $problems */
    private function error(string $code, string $message, int $status, array $problems = []): JsonResponse
    {
        return new JsonResponse(['error' => ['code' => $code, 'message' => $message], 'problems' => $problems], $status);
    }
}
