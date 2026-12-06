<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaForm\Controller;

use Masilia\IbexaForm\Protection\ChallengeIssuer;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Gives a challenge to the widget of the anti-spam question, each time a page with the question is shown. The page may be served from a
 * cache, which gives the same page to everyone: so the challenge does not come with the page, and this answer is never cached. It reads
 * nothing of the visitor and keeps nothing: a challenge is a signed value, checked when the form is sent.
 *
 * @internal
 */
final readonly class ChallengeController
{
    public const string ROUTE = 'masilia.form.challenge';

    public function __construct(private ChallengeIssuer $challenges)
    {
    }

    #[Route('/masilia-form/challenge', name: self::ROUTE, methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        $response = new JsonResponse($this->challenges->issue());
        $response->headers->set('Cache-Control', 'no-store, private, max-age=0');

        return $response;
    }
}
