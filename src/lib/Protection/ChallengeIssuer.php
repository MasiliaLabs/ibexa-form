<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Protection;

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\Challenge;
use AltchaOrg\Altcha\CreateChallengeOptions;
use Masilia\IbexaForm\Settings\FormSettings;
use Psr\Clock\ClockInterface;

/**
 * Gives a challenge to the browser of a visitor: a proof of work (a key derivation to repeat until its result starts with a given prefix),
 * signed with the secret of the site. The moment it was given is part of what is signed, so that the delay before the submission can be
 * checked without anything written in the page (which a cache serves to everyone).
 *
 * @internal
 */
final readonly class ChallengeIssuer
{
    public function __construct(
        private ChallengeSecret $secret,
        private FormSettings $settings,
        private ClockInterface $clock,
    ) {
    }

    public function issue(): Challenge
    {
        $now = $this->clock->now()->getTimestamp();

        return (new Altcha(hmacSignatureSecret: $this->secret->value()))->createChallenge(new CreateChallengeOptions(
            algorithm: new Pbkdf2(),
            cost: $this->settings->challengeCost(),
            expiresAt: $now + $this->settings->challengeLifetime(),
            data: ['issued' => $now],
        ));
    }
}
