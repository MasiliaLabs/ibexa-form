<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\Support;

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
            new HiddenKind(), new ParagraphKind(), new AntispamKind(),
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
