<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\FieldType;

use Ibexa\Contracts\Core\Repository\Values\Content\Field;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormDefinition;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Masilia\Contracts\IbexaFormBuilder\Definition\Step;
use Masilia\IbexaFormBuilder\FieldType\Form\Value;
use Masilia\IbexaFormBuilder\FieldType\Form\ViewParameterProvider;
use Masilia\IbexaFormBuilder\Tests\Support\ArrayConfigResolver;
use PHPUnit\Framework\TestCase;

final class ViewParameterProviderTest extends TestCase
{
    private function field(?FormDefinition $definition): Field
    {
        return new Field(['id' => 1, 'fieldDefIdentifier' => 'form', 'value' => new Value($definition), 'languageCode' => 'eng-GB']);
    }

    private function definition(): FormDefinition
    {
        return new FormDefinition([new Step('s1')], [new FormField('a', 'text', 's1', 'A')]);
    }

    public function testAFormWithQuestionsIsEnabled(): void
    {
        $provider = new ViewParameterProvider(ArrayConfigResolver::settings());

        self::assertSame(['enabled' => true], $provider->getViewParameters($this->field($this->definition())));
    }

    public function testAFormWithoutQuestionsIsNot(): void
    {
        $provider = new ViewParameterProvider(ArrayConfigResolver::settings());

        self::assertSame(['enabled' => false], $provider->getViewParameters($this->field(new FormDefinition([new Step('s1')]))));
        self::assertSame(['enabled' => false], $provider->getViewParameters($this->field(null)));
    }

    public function testASiteThatSwitchesTheFormsOffHasNone(): void
    {
        $provider = new ViewParameterProvider(ArrayConfigResolver::settings(['enabled' => false]));

        self::assertSame(['enabled' => false], $provider->getViewParameters($this->field($this->definition())));
    }

    public function testAValueThatIsNotAFormIsNotEnabled(): void
    {
        $provider = new ViewParameterProvider(ArrayConfigResolver::settings());

        self::assertSame(['enabled' => false], $provider->getViewParameters(new Field(['value' => null])));
    }
}
