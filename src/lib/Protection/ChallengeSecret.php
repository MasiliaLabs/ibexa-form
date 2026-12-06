<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Protection;

use Masilia\IbexaForm\Settings\FormSettings;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** The secret that signs the challenges: the one of the site, else one derived from the secret of the application. @internal */
final readonly class ChallengeSecret
{
    public function __construct(
        private FormSettings $settings,
        #[Autowire(param: 'kernel.secret')]
        private string $applicationSecret,
    ) {
    }

    public function value(): string
    {
        return $this->settings->spamSecret() ?? hash_hmac('sha256', 'masilia_form.challenge', $this->applicationSecret);
    }
}
