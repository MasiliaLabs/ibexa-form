<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Contracts;

use Masilia\Contracts\IbexaFormBuilder\Definition\FormDefinition;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Masilia\Contracts\IbexaFormBuilder\Definition\Step;
use PHPUnit\Framework\TestCase;

final class FormDefinitionTest extends TestCase
{
    private function definition(): FormDefinition
    {
        return new FormDefinition(
            [new Step('s1', 'You'), new Step('s2', 'Your message')],
            [
                new FormField('f_name', 'text', 's1', 'Name', required: true),
                new FormField('f_mail', 'email', 's1', 'E-mail'),
                new FormField('f_text', 'textarea', 's2', 'Message'),
            ],
        );
    }

    public function testAFormWithoutQuestionIsEmpty(): void
    {
        self::assertTrue((new FormDefinition())->isEmpty());
        self::assertFalse($this->definition()->isEmpty());
    }

    public function testAQuestionIsFoundByItsId(): void
    {
        self::assertSame('email', $this->definition()->field('f_mail')?->kind);
        self::assertNull($this->definition()->field('missing'));
    }

    public function testTheQuestionsOfAStepKeepTheirOrder(): void
    {
        $ids = array_map(static fn (FormField $field): string => $field->id, $this->definition()->fieldsOf('s1'));

        self::assertSame(['f_name', 'f_mail'], $ids);
        self::assertSame([], $this->definition()->fieldsOf('s9'));
    }

    public function testTheDefaultsAreTheOnesOfAFormThatKeepsItsSubmissions(): void
    {
        $definition = new FormDefinition();

        self::assertTrue($definition->store);
        self::assertSame(FormDefinition::SCHEMA, $definition->schema);
        self::assertSame('message', $definition->confirmation->type);
        self::assertSame([], $definition->notifications->recipients);
    }
}
