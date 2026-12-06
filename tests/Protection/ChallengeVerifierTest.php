<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\Protection;

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\CreateChallengeOptions;
use AltchaOrg\Altcha\Payload;
use AltchaOrg\Altcha\SolveChallengeOptions;
use DateTimeImmutable;
use Masilia\IbexaForm\Protection\ChallengeSecret;
use Masilia\IbexaForm\Protection\ChallengeVerdict;
use Masilia\IbexaForm\Tests\Support\ArrayConfigResolver;
use Masilia\IbexaForm\Tests\Support\TestForms;
use PHPUnit\Framework\TestCase;

/** The challenge of the anti-spam question, given and checked with the real library: signed, in time, solved, used once. */
final class ChallengeVerifierTest extends TestCase
{
    private const string APPLICATION_SECRET = 'the secret of the application';

    /** @param array<string, mixed> $settings */
    private function forms(array $settings = []): TestForms
    {
        return new TestForms(ArrayConfigResolver::settings($settings + ['spam.challenge.cost' => 1, 'spam.challenge.min_seconds' => 0]));
    }

    /** @return array{challenge: array{parameters: array<string, mixed>, signature: string}, solution: array<string, mixed>} */
    private function decode(string $payload): array
    {
        /** @var array{challenge: array{parameters: array<string, mixed>, signature: string}, solution: array<string, mixed>} $decoded */
        $decoded = json_decode((string) base64_decode($payload, true), true, flags: JSON_THROW_ON_ERROR);

        return $decoded;
    }

    private function encode(array $payload): string
    {
        return base64_encode(json_encode($payload, JSON_THROW_ON_ERROR));
    }

    public function testASolvedChallengeIsValid(): void
    {
        $forms = $this->forms();

        self::assertSame(ChallengeVerdict::Valid, $forms->verifier->verify($forms->solvedChallenge()));
    }

    public function testTheChallengeSaysWhenItWasGivenAndWhenItExpires(): void
    {
        $forms = $this->forms(['spam.challenge.expires' => 600]);
        $given = $forms->clock->now()->getTimestamp();

        $parameters = $this->decode($forms->solvedChallenge())['challenge']['parameters'];

        self::assertSame('PBKDF2/SHA-256', $parameters['algorithm']);
        self::assertSame(['issued' => $given], $parameters['data']);
        self::assertSame($given + 600, $parameters['expiresAt']);
        self::assertSame(1, $parameters['cost']);
    }

    public function testNothingIsMissing(): void
    {
        self::assertSame(ChallengeVerdict::Missing, $this->forms()->verifier->verify(''));
        self::assertSame(ChallengeVerdict::Missing, $this->forms()->verifier->verify("  \n"));
    }

    public function testWhatIsNotAChallengeIsInvalid(): void
    {
        $verifier = $this->forms()->verifier;

        self::assertSame(ChallengeVerdict::Invalid, $verifier->verify('not base64 at all !'));
        self::assertSame(ChallengeVerdict::Invalid, $verifier->verify(base64_encode('not json')));
        self::assertSame(ChallengeVerdict::Invalid, $verifier->verify($this->encode(['challenge' => 'x', 'solution' => []])));
    }

    public function testAChallengeWhoseSignatureWasChangedIsInvalid(): void
    {
        $forms = $this->forms();
        $payload = $this->decode($forms->solvedChallenge());
        $payload['challenge']['signature'] = str_repeat('0', 64);

        self::assertSame(ChallengeVerdict::Invalid, $forms->verifier->verify($this->encode($payload)));
    }

    public function testAChallengeWhoseMomentWasChangedIsInvalid(): void
    {
        // the moment it was given is signed with the rest: a robot cannot make a challenge look old
        $forms = $this->forms();
        $payload = $this->decode($forms->solvedChallenge());
        $payload['challenge']['parameters']['data']['issued'] = 1;

        self::assertSame(ChallengeVerdict::Invalid, $forms->verifier->verify($this->encode($payload)));
    }

    public function testAChallengeThatWasNotSolvedIsInvalid(): void
    {
        $forms = $this->forms();
        $payload = $this->decode($forms->solvedChallenge());
        $payload['solution']['derivedKey'] = str_repeat('ff', 32);

        self::assertSame(ChallengeVerdict::Invalid, $forms->verifier->verify($this->encode($payload)));
    }

    public function testAChallengeOfAnotherSiteIsInvalid(): void
    {
        $other = $this->forms(['spam.secret' => 'the secret of another site']);

        self::assertSame(ChallengeVerdict::Invalid, $this->forms()->verifier->verify($other->solvedChallenge()));
    }

    public function testTheSecretOfTheSiteReplacesTheOneDerivedFromTheApplication(): void
    {
        $derived = (new ChallengeSecret(ArrayConfigResolver::settings(), self::APPLICATION_SECRET))->value();
        $site = (new ChallengeSecret(ArrayConfigResolver::settings(['spam.secret' => 'mine']), self::APPLICATION_SECRET))->value();

        self::assertSame(64, strlen($derived));
        self::assertSame('mine', $site);
        self::assertNotSame($derived, (new ChallengeSecret(ArrayConfigResolver::settings(), 'another application'))->value());
    }

    public function testAChallengeThatExpiredIsTold(): void
    {
        $forms = $this->forms();
        $secret = (new ChallengeSecret(ArrayConfigResolver::settings(), self::APPLICATION_SECRET))->value();
        $altcha = new Altcha(hmacSignatureSecret: $secret);
        $challenge = $altcha->createChallenge(new CreateChallengeOptions(algorithm: new Pbkdf2(), cost: 1, expiresAt: time() - 10, data: ['issued' => time() - 100]));
        $solution = $altcha->solveChallenge(new SolveChallengeOptions(algorithm: new Pbkdf2(), challenge: $challenge, timeout: 30.0));
        self::assertNotNull($solution);

        self::assertSame(ChallengeVerdict::Expired, $forms->verifier->verify(base64_encode(json_encode(new Payload($challenge, $solution), JSON_THROW_ON_ERROR))));
    }

    public function testAChallengeServesOnlyOnce(): void
    {
        $forms = $this->forms();
        $payload = $forms->solvedChallenge();

        self::assertSame(ChallengeVerdict::Valid, $forms->verifier->verify($payload));
        self::assertSame(ChallengeVerdict::Replayed, $forms->verifier->verify($payload));
    }

    public function testASubmissionThatComesTooSoonIsToldToWaitAndKeepsItsChallenge(): void
    {
        $forms = $this->forms(['spam.challenge.min_seconds' => 2]);
        $payload = $forms->solvedChallenge();

        self::assertSame(ChallengeVerdict::TooFast, $forms->verifier->verify($payload));

        $forms->clock->at('+3 seconds');
        self::assertSame(ChallengeVerdict::Valid, $forms->verifier->verify($payload), 'a person who waited is let through with the same challenge');
    }

    public function testTheMinimumDelayMayBeTurnedOff(): void
    {
        $forms = $this->forms(['spam.challenge.min_seconds' => 0]);

        self::assertSame(ChallengeVerdict::Valid, $forms->verifier->verify($forms->solvedChallenge()));
    }

    public function testTheClockOfTheTestsIsNow(): void
    {
        $forms = $this->forms();

        self::assertEqualsWithDelta(time(), $forms->clock->now()->getTimestamp(), 5);
        self::assertInstanceOf(DateTimeImmutable::class, $forms->clock->now());
    }
}
