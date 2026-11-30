<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Support;

use Masilia\IbexaFormBuilder\FieldKind\CheckboxesKind;
use Masilia\IbexaFormBuilder\FieldKind\CheckboxKind;
use Masilia\IbexaFormBuilder\FieldKind\DateKind;
use Masilia\IbexaFormBuilder\FieldKind\EmailKind;
use Masilia\IbexaFormBuilder\FieldKind\FileKind;
use Masilia\IbexaFormBuilder\FieldKind\HiddenKind;
use Masilia\IbexaFormBuilder\FieldKind\NumberKind;
use Masilia\IbexaFormBuilder\FieldKind\ParagraphKind;
use Masilia\IbexaFormBuilder\FieldKind\RadioKind;
use Masilia\IbexaFormBuilder\FieldKind\SelectKind;
use Masilia\IbexaFormBuilder\FieldKind\TaggedFieldKindRegistry;
use Masilia\IbexaFormBuilder\FieldKind\TelKind;
use Masilia\IbexaFormBuilder\FieldKind\TextareaKind;
use Masilia\IbexaFormBuilder\FieldKind\TextKind;
use Masilia\IbexaFormBuilder\FieldKind\UrlKind;
use Masilia\IbexaFormBuilder\Form\FormFactory;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Form\Extension\Csrf\CsrfExtension;
use Symfony\Component\Form\Extension\HttpFoundation\HttpFoundationExtension;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator;
use Symfony\Component\Validator\Validation;

/** The forms of the package as the application builds them: every kind, the validator, the CSRF protection, the events. */
final class TestForms
{
    public readonly FormFactory $factory;
    private readonly TaggedFieldKindRegistry $kinds;
    public readonly EventDispatcher $events;
    public readonly CsrfTokenManager $tokens;

    public function __construct()
    {
        $this->events = new EventDispatcher();
        $this->tokens = new CsrfTokenManager(new UriSafeTokenGenerator(), new ArrayTokenStorage());

        $symfony = Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->addExtension(new HttpFoundationExtension())
            ->addExtension(new CsrfExtension($this->tokens))
            ->getFormFactory();

        $this->kinds = new TaggedFieldKindRegistry([
            new TextKind(), new TextareaKind(), new EmailKind(), new TelKind(), new UrlKind(), new NumberKind(), new DateKind(),
            new SelectKind(), new RadioKind(), new CheckboxesKind(), new CheckboxKind(), new FileKind(ArrayConfigResolver::settings()),
            new HiddenKind(), new ParagraphKind(),
        ]);
        $this->factory = new FormFactory($symfony, $this->kinds, $this->events);
    }

    public function kinds(): TaggedFieldKindRegistry
    {
        return $this->kinds;
    }

    /** A valid CSRF token for the forms of the package. */
    public function token(): string
    {
        return $this->tokens->getToken(FormFactory::CSRF_TOKEN_ID)->getValue();
    }
}
