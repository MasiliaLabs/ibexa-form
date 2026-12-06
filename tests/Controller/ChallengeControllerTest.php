<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\Controller;

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\SolveChallengeOptions;
use Masilia\Bundle\IbexaForm\Controller\ChallengeController;
use Masilia\IbexaForm\Protection\ChallengeVerdict;
use Masilia\IbexaForm\Tests\Support\TestForms;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Symfony\Component\Routing\Attribute\Route;

final class ChallengeControllerTest extends TestCase
{
    private function controller(TestForms $forms): ChallengeController
    {
        return new ChallengeController($forms->issuer);
    }

    public function testItGivesAChallengeInTheShapeTheWidgetReads(): void
    {
        $response = $this->controller(new TestForms())();

        self::assertSame(200, $response->getStatusCode());
        /** @var array{parameters: array<string, mixed>, signature: string} $challenge */
        $challenge = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('PBKDF2/SHA-256', $challenge['parameters']['algorithm']);
        self::assertIsString($challenge['parameters']['keyPrefix']);
        self::assertIsInt($challenge['parameters']['cost']);
        self::assertIsInt($challenge['parameters']['expiresAt']);
        self::assertArrayHasKey('issued', $challenge['parameters']['data']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $challenge['signature']);
    }

    public function testItIsNeverCached(): void
    {
        $headers = $this->controller(new TestForms())()->headers;

        self::assertStringContainsString('no-store', (string) $headers->get('Cache-Control'));
        self::assertStringContainsString('private', (string) $headers->get('Cache-Control'));
    }

    public function testEachVisitorGetsAChallengeOfItsOwn(): void
    {
        $controller = $this->controller(new TestForms());

        self::assertNotSame($controller()->getContent(), $controller()->getContent());
    }

    public function testWhatItGivesCanBeSolvedAndSentBack(): void
    {
        $forms = new TestForms();
        /** @var array{parameters: array<string, mixed>, signature: string} $given */
        $given = json_decode((string) $this->controller($forms)()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $challenge = \AltchaOrg\Altcha\Challenge::fromArray($given);
        $solution = (new Altcha(hmacSignatureSecret: ''))->solveChallenge(new SolveChallengeOptions(algorithm: new Pbkdf2(), challenge: $challenge, timeout: 30.0));
        self::assertNotNull($solution);

        // what the widget posts: the challenge as it was given and the solution
        $payload = base64_encode(json_encode(['challenge' => $given, 'solution' => $solution], JSON_THROW_ON_ERROR));

        self::assertSame(ChallengeVerdict::Valid, $forms->verifier->verify($payload));
    }

    public function testTheRouteIsAGetOnTheFrontOffice(): void
    {
        $route = (new ReflectionMethod(ChallengeController::class, '__invoke'))->getAttributes(Route::class)[0]->newInstance();

        self::assertSame('/masilia-form/challenge', $route->path);
        self::assertSame('masilia.form.challenge', $route->name);
        self::assertSame(['GET'], $route->methods);
    }
}
