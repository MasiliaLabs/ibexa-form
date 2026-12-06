<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Protection;

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\VerifySolutionOptions;
use Masilia\IbexaForm\Settings\FormSettings;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Throwable;

/**
 * Tells what the answer of a visitor to a challenge is worth: signed by us, not expired, solved, not sent too soon, and never used before
 * (the signatures that were used are remembered in the cache until the challenge would have expired).
 *
 * @internal
 */
final readonly class ChallengeVerifier
{
    private const string CACHE_PREFIX = 'masilia_form.challenge.';
    /** A used challenge is remembered a little longer than it could be answered. */
    private const int MARGIN = 60;

    public function __construct(
        private ChallengeSecret $secret,
        private FormSettings $settings,
        private ClockInterface $clock,
        private CacheItemPoolInterface $cache,
    ) {
    }

    /** @param string $payload What the widget put in the field: the challenge and its solution, in base64 */
    public function verify(string $payload): ChallengeVerdict
    {
        $payload = trim($payload);
        if ($payload === '') {
            return ChallengeVerdict::Missing;
        }

        try {
            $result = (new Altcha(hmacSignatureSecret: $this->secret->value()))->verifySolution(new VerifySolutionOptions(algorithm: new Pbkdf2(), payload: $payload));
        } catch (Throwable) {
            return ChallengeVerdict::Invalid;
        }
        if ($result->expired) {
            return ChallengeVerdict::Expired;
        }
        if (!$result->verified) {
            return ChallengeVerdict::Invalid;
        }

        $challenge = self::challengeOf($payload);
        if ($challenge === null) {
            return ChallengeVerdict::Invalid;
        }
        [$signature, $issued, $expiresAt] = $challenge;

        $now = $this->clock->now()->getTimestamp();
        if ($now - $issued < $this->settings->challengeMinSeconds()) {
            return ChallengeVerdict::TooFast;
        }

        $item = $this->cache->getItem(self::CACHE_PREFIX.hash('sha256', $signature));
        if ($item->isHit()) {
            return ChallengeVerdict::Replayed;
        }
        $this->cache->save($item->set(true)->expiresAfter(max(self::MARGIN, $expiresAt - $now + self::MARGIN)));

        return ChallengeVerdict::Valid;
    }

    /** @return array{string, int, int}|null The signature, the moment the challenge was given and the moment it expires */
    private static function challengeOf(string $payload): ?array
    {
        $decoded = base64_decode($payload, true);
        $data = is_string($decoded) ? json_decode($decoded, true) : null;
        $challenge = is_array($data) ? ($data['challenge'] ?? null) : null;
        $parameters = is_array($challenge) ? ($challenge['parameters'] ?? null) : null;
        if (!is_array($parameters) || !is_string($challenge['signature'] ?? null) || !is_array($parameters['data'] ?? null)) {
            return null;
        }
        $issued = $parameters['data']['issued'] ?? null;
        $expiresAt = $parameters['expiresAt'] ?? null;

        return is_int($issued) && is_numeric($expiresAt) ? [$challenge['signature'], $issued, (int) $expiresAt] : null;
    }
}
