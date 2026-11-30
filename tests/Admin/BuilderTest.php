<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Admin;

use Ibexa\Contracts\ContentForms\Data\Content\FieldData;
use Ibexa\Contracts\Core\Repository\Values\Content\Field;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinition;
use Masilia\Contracts\IbexaFormBuilder\Definition\Confirmation;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormDefinition;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Masilia\Contracts\IbexaFormBuilder\Definition\Notifications;
use Masilia\Contracts\IbexaFormBuilder\Definition\Step;
use Masilia\IbexaFormBuilder\Admin\BuilderConfigProvider;
use Masilia\IbexaFormBuilder\FieldType\Form\Mapper\FormValueFormMapper;
use Masilia\IbexaFormBuilder\FieldType\Form\Serializer\FormDefinitionNormalizer;
use Masilia\IbexaFormBuilder\FieldType\Form\Value;
use Masilia\IbexaFormBuilder\Form\Type\FormDefinitionType;
use Masilia\IbexaFormBuilder\Tests\Support\TestForms;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\PreloadedExtension;

final class BuilderTest extends TestCase
{
    private function forms(): FormFactoryInterface
    {
        return Forms::createFormFactoryBuilder()
            ->addExtension(new PreloadedExtension([new FormDefinitionType(new FormDefinitionNormalizer())], []))
            ->getFormFactory();
    }

    private function value(): Value
    {
        return new Value(new FormDefinition(
            [new Step('s1', 'Vous')],
            [new FormField('f_nom', 'text', 's1', 'Nom « é »', required: true, settings: ['maxLength' => 80])],
            'Envoyer',
            new Confirmation(Confirmation::MESSAGE, 'Merci'),
            new Notifications(['a@example.org'], 'Sujet', null, false),
        ));
    }

    public function testTheDefinitionBecomesTheJsonTheBuilderReads(): void
    {
        $form = $this->forms()->create(FormDefinitionType::class, $this->value());

        $json = $form->createView()->vars['value'];

        self::assertJson($json);
        $hash = json_decode($json, true);
        self::assertSame(1, $hash['schema']);
        self::assertSame('Nom « é »', $hash['fields'][0]['label'], 'characters are not escaped');
        self::assertSame(['maxLength' => 80], $hash['fields'][0]['settings']);
    }

    public function testNoQuestionYetIsAnEmptyInput(): void
    {
        self::assertSame('', $this->forms()->create(FormDefinitionType::class, new Value())->createView()->vars['value']);
        self::assertSame('', $this->forms()->create(FormDefinitionType::class, null)->createView()->vars['value']);
        self::assertSame('', $this->forms()->create(FormDefinitionType::class, new Value(new FormDefinition([new Step('s1')])))->createView()->vars['value']);
    }

    public function testWhatTheBuilderWritesComesBackAsAValue(): void
    {
        $form = $this->forms()->create(FormDefinitionType::class, new Value());
        $json = json_encode((new FormDefinitionNormalizer())->normalize($this->value()), JSON_THROW_ON_ERROR);

        $form->submit($json);

        self::assertTrue($form->isSynchronized());
        self::assertEquals($this->value(), $form->getData());
    }

    public function testAnEmptyInputIsNoDefinition(): void
    {
        $form = $this->forms()->create(FormDefinitionType::class, $this->value());

        $form->submit('');

        self::assertEquals(new Value(), $form->getData());
    }

    public function testWhatIsNotJsonIsRefused(): void
    {
        $form = $this->forms()->create(FormDefinitionType::class, new Value());

        $form->submit('{not json');

        self::assertFalse($form->isSynchronized());
    }

    public function testWhatIsJsonButNotAnObjectIsRefused(): void
    {
        $form = $this->forms()->create(FormDefinitionType::class, new Value());

        $form->submit('"just a string"');

        self::assertFalse($form->isSynchronized());
    }

    public function testTheBlockIsNamedAsIbexaNamesTheFormTypesOfItsFieldTypes(): void
    {
        $form = $this->forms()->create(FormDefinitionType::class, new Value());

        self::assertContains('ezplatform_fieldtype_masilia_form', $form->createView()->vars['block_prefixes']);
        self::assertContains('hidden', $form->createView()->vars['block_prefixes']);
    }

    public function testTheMapperAddsTheBuilderAsTheValueOfTheField(): void
    {
        $factory = $this->forms();
        $fieldForm = $factory->createBuilder(FormType::class)->getForm();
        $data = new FieldData(['field' => new Field(['id' => 1, 'fieldDefIdentifier' => 'form']), 'fieldDefinition' => new FieldDefinition(['names' => ['eng-GB' => 'Form'], 'mainLanguageCode' => 'eng-GB', 'isRequired' => true]), 'value' => new Value()]);

        (new FormValueFormMapper())->mapFieldValueForm($fieldForm, $data);

        self::assertTrue($fieldForm->has('value'));
        self::assertInstanceOf(FormDefinitionType::class, $fieldForm->get('value')->getConfig()->getType()->getInnerType());
        self::assertTrue($fieldForm->get('value')->isRequired());
    }

    public function testTheBuilderIsToldOfEveryKindInTheOrderOfThePalette(): void
    {
        $config = (new BuilderConfigProvider((new TestForms())->kinds()))->getConfig();

        self::assertSame(1, $config['schema']);
        self::assertSame(
            ['text', 'textarea', 'email', 'tel', 'url', 'number', 'date', 'select', 'radio', 'checkboxes', 'checkbox', 'file', 'hidden', 'paragraph'],
            array_column($config['kinds'], 'id'),
        );
        $select = $config['kinds'][7];
        self::assertSame(['id', 'label', 'icon', 'position', 'input', 'options', 'settings'], array_keys($select));
        self::assertSame('kind.select.label', $select['label']);
        self::assertTrue($select['options']);
        self::assertJson(json_encode($config, JSON_THROW_ON_ERROR));
    }
}
