<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Form;

use Masilia\Contracts\IbexaForm\Definition\FormDefinition;
use Masilia\Contracts\IbexaForm\Definition\FormField;
use Masilia\Contracts\IbexaForm\Event\FormBuildEvent;
use Masilia\Contracts\IbexaForm\FieldKind\FieldKindRegistry;
use Masilia\Contracts\IbexaForm\FieldKind\GuardKind;
use Masilia\IbexaForm\Protection\SpamFree;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * The Symfony form of a definition: a field for each question the visitor answers, each built by its kind, and the honeypot.
 *
 * @internal
 */
final readonly class FormFactory
{
    /**
     * The field a visitor does not see and a robot fills. Its name starts with an underscore, and the id of a question never does
     * (it starts with a letter): no question can have this name.
     */
    public const string HONEYPOT = '_website';

    /** The token id of the CSRF protection of the forms (stateless: it needs no session, the page stays cacheable). */
    public const string CSRF_TOKEN_ID = 'masilia_form';

    public function __construct(
        private FormFactoryInterface $forms,
        private FieldKindRegistry $kinds,
        private EventDispatcherInterface $events,
    ) {
    }

    /**
     * @param array<string, mixed> $options Options of the form that replace the defaults: the preview of the admin asks for a form
     *                                      that is disabled and has no token
     */
    public function create(FormDefinition $definition, FormContext $context, array $options = []): FormInterface
    {
        // what the visitor wrote in the questions that take a text, looked at as a whole (see the settings `spam.*`)
        $texts = array_values(array_map(
            static fn (FormField $field): string => $field->id,
            array_filter($definition->fields, static fn (FormField $field): bool => in_array($field->kind, SpamFree::KINDS, true)),
        ));

        $builder = $this->forms->createNamedBuilder($context->formName(), FormType::class, null, array_replace([
            'csrf_protection' => true,
            'csrf_token_id' => self::CSRF_TOKEN_ID,
            'constraints' => $texts === [] ? [] : [new SpamFree($texts)],
            // the labels and the help are what the editor typed: shown as they are
            'translation_domain' => false,
        ], $options));

        foreach ($definition->fields as $field) {
            // a kind that is gone (a project removed it) leaves its question out rather than break the page
            if (!$this->kinds->has($field->kind)) {
                continue;
            }
            $kind = $this->kinds->get($field->kind);
            // a kind that guards the form (the anti-spam question) adds its field without being an answer
            if ($kind->isInput() || $kind instanceof GuardKind) {
                $kind->buildFormField($builder, $field, $field->id);
            }
        }

        $builder->add(self::HONEYPOT, TextType::class, [
            'required' => false,
            'label' => false,
            'mapped' => false,
            'attr' => ['autocomplete' => 'off', 'tabindex' => '-1'],
        ]);

        $this->events->dispatch(new FormBuildEvent($builder, $definition, $context->languageCode));

        return $builder->getForm();
    }
}
