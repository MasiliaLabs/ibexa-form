<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\FieldKind;

use LogicException;
use Masilia\Contracts\IbexaForm\Definition\FormField;
use Masilia\Contracts\IbexaForm\FieldKind\GuardKind;
use Masilia\IbexaForm\FieldKind\AntispamKind;
use Masilia\IbexaForm\Form\Type\ChallengeType;
use Symfony\Component\Validator\Validation;

final class AntispamKindTest extends KindTestCase
{
    private function field(array $settings = []): FormField
    {
        return new FormField('f_robot', 'antispam', 's1', 'Anti-spam', settings: $settings);
    }

    public function testItIsAKindThatGuardsTheFormAndIsNoAnswer(): void
    {
        $kind = new AntispamKind();

        self::assertSame('antispam', $kind->identifier());
        self::assertInstanceOf(GuardKind::class, $kind);
        self::assertFalse($kind->isInput());
    }

    public function testItAddsAnUnmappedHiddenFieldToTheForm(): void
    {
        $form = $this->build(new AntispamKind(), $this->field());

        self::assertTrue($form->has('f_robot'));
        self::assertSame(ChallengeType::class, $form->get('f_robot')->getConfig()->getType()->getInnerType()::class);
        self::assertFalse($form->get('f_robot')->getConfig()->getMapped());
        self::assertFalse($form->get('f_robot')->isRequired());
    }

    public function testTheFieldKnowsWhetherTheChallengeIsInvisible(): void
    {
        $visible = $this->build(new AntispamKind(), $this->field())->createView()->children['f_robot'];
        $invisible = $this->build(new AntispamKind(), $this->field(['invisible' => true]))->createView()->children['f_robot'];

        self::assertFalse($visible->vars['invisible']);
        self::assertTrue($invisible->vars['invisible']);
    }

    public function testTheOnlySettingIsWhetherTheChallengeIsInvisible(): void
    {
        $constraints = (new AntispamKind())->settingsConstraints();
        $validator = Validation::createValidator();

        self::assertCount(0, $validator->validate(['invisible' => true], $constraints));
        self::assertCount(0, $validator->validate([], $constraints));
        self::assertCount(1, $validator->validate(['invisible' => 'yes'], $constraints));
        self::assertCount(1, $validator->validate(['colour' => 'red'], $constraints));
    }

    public function testItIsDescribedToTheBuilderAsAKindThatIsNotAnInput(): void
    {
        $description = (new AntispamKind())->describe();

        self::assertSame('kind.antispam.label', $description['label']);
        self::assertSame('shield', $description['icon']);
        self::assertFalse($description['input']);
        self::assertSame([['name' => 'invisible', 'type' => 'boolean', 'default' => false, 'min' => null, 'max' => null]], $description['settings']);
    }

    public function testItHasNoAnswerToKeep(): void
    {
        $this->expectException(LogicException::class);

        (new AntispamKind())->toAnswer('anything', $this->field());
    }
}
