<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\Support;

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\Payload;
use AltchaOrg\Altcha\SolveChallengeOptions;
use DateTimeImmutable;
use LogicException;
use Masilia\IbexaForm\FieldKind\AntispamKind;
use Masilia\IbexaForm\FieldKind\CheckboxesKind;
use Masilia\IbexaForm\FieldKind\CheckboxKind;
use Masilia\IbexaForm\FieldKind\DateKind;
use Masilia\IbexaForm\FieldKind\EmailKind;
use Masilia\IbexaForm\FieldKind\FileKind;
use Masilia\IbexaForm\FieldKind\HiddenKind;
use Masilia\IbexaForm\FieldKind\NumberKind;
use Masilia\IbexaForm\FieldKind\ParagraphKind;
use Masilia\IbexaForm\FieldKind\RadioKind;
use Masilia\IbexaForm\FieldKind\SelectKind;
use Masilia\IbexaForm\FieldKind\TaggedFieldKindRegistry;
use Masilia\IbexaForm\FieldKind\TelKind;
use Masilia\IbexaForm\FieldKind\TextareaKind;
use Masilia\IbexaForm\FieldKind\TextKind;
use Masilia\IbexaForm\FieldKind\UrlKind;
use Masilia\IbexaForm\Form\FormFactory;
use Masilia\IbexaForm\Protection\ChallengeIssuer;
use Masilia\IbexaForm\Protection\ChallengeSecret;
use Masilia\IbexaForm\Protection\ChallengeVerifier;
use Masilia\IbexaForm\Protection\SpamFree;
use Masilia\IbexaForm\Protection\SpamFreeValidator;
use Masilia\IbexaForm\Protection\ValidChallenge;
use Masilia\IbexaForm\Protection\ValidChallengeValidator;
use Masilia\IbexaForm\Settings\FormSettings;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Form\Extension\Csrf\CsrfExtension;
use Symfony\Component\Form\Extension\HttpFoundation\HttpFoundationExtension;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator;
use Symfony\Component\Validator\Validation;

/** The forms of the package as the application builds them: every kind, the validator, the CSRF protection, the events. */
final readonly class TestForms
{
    public FormFactory $factory;
    private TaggedFieldKindRegistry $kinds;
    public EventDispatcher $events;
    public CsrfTokenManager $tokens;
    public FixedClock $clock;
    public ChallengeIssuer $issuer;
    public ChallengeVerifier $verifier;

    /** @param FormSettings|null $settings What the site says (the `spam.*` settings, for the challenge and the signals); nothing by default */
    public function __construct(?FormSettings $settings = null)
    {
        $settings ??= ArrayConfigResolver::settings(['spam.challenge.cost' => 1, 'spam.challenge.min_seconds' => 0]);
        $this->clock = new FixedClock(new DateTimeImmutable());
        $secret = new ChallengeSecret($settings, 'the secret of the application');
        $this->issuer = new ChallengeIssuer($secret, $settings, $this->clock);
        $this->verifier = new ChallengeVerifier($secret, $settings, $this->clock, new ArrayAdapter());
        $this->events = new EventDispatcher();
        $this->tokens = new CsrfTokenManager(new UriSafeTokenGenerator(), new ArrayTokenStorage());

        $symfony = Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidatorBuilder()->setConstraintValidatorFactory(new TestValidatorFactory([
                ValidChallenge::class => new ValidChallengeValidator($this->verifier),
                SpamFree::class => new SpamFreeValidator($settings),
            ]))->getValidator()))
            ->addExtension(new HttpFoundationExtension())
            ->addExtension(new CsrfExtension($this->tokens))
            ->getFormFactory();

        $this->kinds = new TaggedFieldKindRegistry([
            new TextKind(), new TextareaKind(), new EmailKind(), new TelKind(), new UrlKind(), new NumberKind(), new DateKind(),
            new SelectKind(), new RadioKind(), new CheckboxesKind(), new CheckboxKind(), new FileKind(ArrayConfigResolver::settings()),
            new HiddenKind(), new ParagraphKind(), new AntispamKind(),
        ]);
        $this->factory = new FormFactory($symfony, $this->kinds, $this->events);
    }

    public function kinds(): TaggedFieldKindRegistry
    {
        return $this->kinds;
    }

    /** What the widget of a visitor would send for a challenge given now: the challenge and its solution, in base64. */
    public function solvedChallenge(): string
    {
        $challenge = $this->issuer->issue();
        $solution = (new Altcha(hmacSignatureSecret: ''))->solveChallenge(new SolveChallengeOptions(algorithm: new Pbkdf2(), challenge: $challenge, timeout: 30.0));
        self::assertSolved($solution);

        return base64_encode(json_encode(new Payload($challenge, $solution), JSON_THROW_ON_ERROR));
    }

    private static function assertSolved(mixed $solution): void
    {
        if ($solution === null) {
            throw new LogicException('The challenge of the tests could not be solved.');
        }
    }

    /** A valid CSRF token for the forms of the package. */
    public function token(): string
    {
        return $this->tokens->getToken(FormFactory::CSRF_TOKEN_ID)->getValue();
    }
}
