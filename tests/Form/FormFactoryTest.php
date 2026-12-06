<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\Form;

use Masilia\Contracts\IbexaForm\Definition\FormDefinition;
use Masilia\Contracts\IbexaForm\Definition\FormField;
use Masilia\Contracts\IbexaForm\Definition\Step;
use Masilia\Contracts\IbexaForm\Event\FormBuildEvent;
use Masilia\IbexaForm\Form\FormContext;
use Masilia\IbexaForm\Form\FormFactory;
use Masilia\IbexaForm\Tests\Support\ArrayConfigResolver;
use Masilia\IbexaForm\Tests\Support\TestForms;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\TextType;

final class FormFactoryTest extends TestCase
{
    private TestForms $forms;

    protected function setUp(): void
    {
        $this->forms = new TestForms();
    }

    private function definition(): FormDefinition
    {
        return new FormDefinition(
            [new Step('s1', 'You'), new Step('s2', 'Your message')],
            [
                new FormField('f_name', 'text', 's1', 'Name', required: true),
                new FormField('f_intro', 'paragraph', 's1', 'Tell us more.'),
                new FormField('f_mail', 'email', 's1', 'E-mail', required: true),
                new FormField('f_gone', 'a_kind_that_was_removed', 's2', 'Gone'),
                new FormField('f_text', 'textarea', 's2', 'Message'),
            ],
        );
    }

    private function context(): FormContext
    {
        return new FormContext(42, 7, 'eng-GB', 3);
    }

    public function testTheFormIsNamedAfterItsPlace(): void
    {
        $form = $this->forms->factory->create($this->definition(), $this->context());

        self::assertSame('mf_42_7', $form->getName());
        self::assertSame('masilia-form-42-7', $this->context()->anchor());
        self::assertSame('42-7', $this->context()->sentToken());
    }

    public function testTheQuestionsTheVisitorAnswersAreFieldsInTheOrderOfTheDefinition(): void
    {
        $form = $this->forms->factory->create($this->definition(), $this->context());

        // the text, the kind that is gone: no field ; the honeypot comes after the questions (the token is added when the form is shown)
        self::assertSame(['f_name', 'f_mail', 'f_text', FormFactory::HONEYPOT], array_keys($form->all()));
        self::assertTrue($form->get('f_name')->isRequired());
        self::assertFalse($form->get('f_text')->isRequired());
    }

    public function testTheAntispamQuestionAddsItsFieldWithoutBeingAnInput(): void
    {
        $definition = new FormDefinition(
            [new Step('s1')],
            [new FormField('f_name', 'text', 's1', 'Name'), new FormField('f_robot', 'antispam', 's1', 'Anti-spam')],
        );

        $form = $this->forms->factory->create($definition, $this->context());

        self::assertSame(['f_name', 'f_robot', FormFactory::HONEYPOT], array_keys($form->all()));
        self::assertFalse($this->forms->kinds()->get('antispam')->isInput());
    }

    public function testTheHoneypotIsAFieldNoQuestionCanHave(): void
    {
        $form = $this->forms->factory->create($this->definition(), $this->context());

        self::assertSame(TextType::class, $form->get(FormFactory::HONEYPOT)->getConfig()->getType()->getInnerType()::class);
        self::assertFalse($form->get(FormFactory::HONEYPOT)->isRequired());
        self::assertMatchesRegularExpression('/^[A-Za-z]/', 'f_name');
        self::assertStringStartsWith('_', FormFactory::HONEYPOT);
    }

    public function testAFormThatIsFilledAndCarriesItsTokenIsValid(): void
    {
        $form = $this->forms->factory->create($this->definition(), $this->context());

        $form->submit(['f_name' => 'Ada', 'f_mail' => 'ada@example.org', 'f_text' => 'Hello', '_token' => $this->forms->token()]);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        self::assertSame('Ada', $form->get('f_name')->getData());
    }

    private function antispamDefinition(): FormDefinition
    {
        return new FormDefinition(
            [new Step('s1')],
            [new FormField('f_text', 'textarea', 's1', 'Message'), new FormField('f_robot', 'antispam', 's1', 'Anti-spam')],
        );
    }

    public function testTheAntispamQuestionNeedsAChallengeThatWasSolved(): void
    {
        $form = $this->forms->factory->create($this->antispamDefinition(), $this->context());

        $form->submit(['f_text' => 'Hello', 'f_robot' => $this->forms->solvedChallenge(), '_token' => $this->forms->token()]);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
    }

    public function testAFormWhoseChallengeIsMissingOrFalseIsRefusedAndTheVisitorIsTold(): void
    {
        foreach ([['', 'spam.challenge.missing'], ['forged', 'spam.challenge.invalid']] as [$sent, $message]) {
            $form = $this->forms->factory->create($this->antispamDefinition(), $this->context());

            $form->submit(['f_text' => 'Hello', 'f_robot' => $sent, '_token' => $this->forms->token()]);

            self::assertFalse($form->isValid());
            self::assertSame([$message], array_map(static fn ($error): string => $error->getMessageTemplate(), iterator_to_array($form->get('f_robot')->getErrors())));
        }
    }

    public function testAChallengeServesForOneSubmissionOnly(): void
    {
        $challenge = $this->forms->solvedChallenge();
        $first = $this->forms->factory->create($this->antispamDefinition(), $this->context());
        $first->submit(['f_text' => 'Hello', 'f_robot' => $challenge, '_token' => $this->forms->token()]);
        $second = $this->forms->factory->create($this->antispamDefinition(), $this->context());
        $second->submit(['f_text' => 'Hello again', 'f_robot' => $challenge, '_token' => $this->forms->token()]);

        self::assertTrue($first->isValid());
        self::assertFalse($second->isValid());
    }

    public function testAFormWithoutTheAntispamQuestionNeedsNoChallenge(): void
    {
        $form = $this->forms->factory->create($this->definition(), $this->context());

        $form->submit(['f_name' => 'Ada', 'f_mail' => 'ada@example.org', '_token' => $this->forms->token()]);

        self::assertTrue($form->isValid());
    }

    public function testTheTextAnswersAreLookedAtWhenTheSiteSaysSo(): void
    {
        $forms = new TestForms(ArrayConfigResolver::settings(['spam.max_links' => 1, 'spam.blocked_words' => ['casino']]));
        $definition = new FormDefinition([new Step('s1')], [new FormField('f_text', 'textarea', 's1', 'Message'), new FormField('f_site', 'url', 's1', 'Your site')]);

        $many = $forms->factory->create($definition, $this->context());
        $many->submit(['f_text' => 'See https://a.example and https://b.example', 'f_site' => 'https://c.example', '_token' => $forms->token()]);
        $word = $forms->factory->create($definition, $this->context());
        $word->submit(['f_text' => 'The best CASINO', '_token' => $forms->token()]);
        $fine = $forms->factory->create($definition, $this->context());
        $fine->submit(['f_text' => 'See https://a.example', 'f_site' => 'https://c.example', '_token' => $forms->token()]);

        self::assertFalse($many->isValid());
        self::assertSame('spam.too_many_links', $many->getErrors()[0]->getMessageTemplate());
        self::assertFalse($word->isValid());
        self::assertSame('spam.blocked_word', $word->getErrors()[0]->getMessageTemplate());
        self::assertTrue($fine->isValid(), 'the address of a question that asks for one is not counted');
    }

    public function testNothingIsLookedAtWhenTheSiteSaysNothing(): void
    {
        $form = $this->forms->factory->create($this->antispamDefinition(), $this->context());

        $form->submit(['f_text' => 'https://a.example https://b.example https://c.example casino', 'f_robot' => $this->forms->solvedChallenge(), '_token' => $this->forms->token()]);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
    }

    public function testTheRulesOfTheKindsApply(): void
    {
        $form = $this->forms->factory->create($this->definition(), $this->context());

        $form->submit(['f_name' => '', 'f_mail' => 'not-an-address', '_token' => $this->forms->token()]);

        self::assertFalse($form->isValid());
        self::assertFalse($form->get('f_name')->isValid());
        self::assertFalse($form->get('f_mail')->isValid());
    }

    public function testAFormWithoutItsTokenIsRefused(): void
    {
        $form = $this->forms->factory->create($this->definition(), $this->context());

        $form->submit(['f_name' => 'Ada', 'f_mail' => 'ada@example.org', '_token' => 'forged']);

        self::assertFalse($form->isValid());
        self::assertNotSame([], iterator_to_array($form->getErrors()));
    }

    public function testAProjectMayChangeTheFormBeforeItIsBuilt(): void
    {
        $seen = null;
        $this->forms->events->addListener(FormBuildEvent::class, static function (FormBuildEvent $event) use (&$seen): void {
            $seen = [$event->languageCode, count($event->definition->fields)];
            $event->builder->add('extra', TextType::class);
        });

        $form = $this->forms->factory->create($this->definition(), $this->context());

        self::assertSame(['eng-GB', 5], $seen);
        self::assertTrue($form->has('extra'));
    }

    public function testTheOptionsReplaceTheDefaultsAndADisabledFormDisablesItsQuestions(): void
    {
        $form = $this->forms->factory->create($this->definition(), $this->context(), ['disabled' => true, 'csrf_protection' => false]);

        self::assertTrue($form->isDisabled());
        foreach ($form->all() as $child) {
            self::assertTrue($child->isDisabled());
        }
        self::assertFalse($form->getConfig()->getOption('csrf_protection'));
        self::assertArrayNotHasKey('_token', $form->createView()->children, 'a preview needs no token');
        self::assertFalse($form->getConfig()->getOption('translation_domain'), 'what is not named keeps its default');
    }

    public function testWithoutOptionsTheFormKeepsItsTokenAndIsNotDisabled(): void
    {
        $form = $this->forms->factory->create($this->definition(), $this->context());

        self::assertFalse($form->isDisabled());
        self::assertTrue($form->getConfig()->getOption('csrf_protection'));
        self::assertArrayHasKey('_token', $form->createView()->children);
    }
}
