<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\Bundle;

use Masilia\Bundle\IbexaForm\DependencyInjection\MasiliaIbexaFormExtension;
use Masilia\Contracts\IbexaForm\FieldKind\FieldKind;
use Masilia\IbexaForm\FieldKind\TaggedFieldKindRegistry;
use Masilia\IbexaForm\FieldKind\TextKind;
use Masilia\IbexaForm\Tests\Support\StubKind;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\Extension;

final class ExtensionTest extends TestCase
{
    private function container(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.debug', false);
        (new MasiliaIbexaFormExtension())->load([], $container);

        return $container;
    }

    public function testEveryKindIsTaggedWhoeverWritesIt(): void
    {
        $instanceof = $this->container()->getAutoconfiguredInstanceof();

        self::assertArrayHasKey(FieldKind::class, $instanceof);
        self::assertArrayHasKey(FieldKind::TAG, $instanceof[FieldKind::class]->getTags());
    }

    public function testTheKindsOfThePackageAreServicesAndTheRegistryIsOne(): void
    {
        $container = $this->container();

        self::assertTrue($container->hasDefinition(TextKind::class));
        self::assertTrue($container->hasDefinition(TaggedFieldKindRegistry::class));
        self::assertFalse($container->hasDefinition(StubKind::class));
        self::assertInstanceOf(Definition::class, $container->getDefinition(TextKind::class));
    }

    public function testTheSettingsOfASiteBecomeParametersOfItsScope(): void
    {
        $container = new ContainerBuilder();
        (new MasiliaIbexaFormExtension())->load([['system' => ['site' => ['uploads' => ['max_size' => 8], 'admin_notification' => true]]]], $container);

        self::assertSame(8, $container->getParameter('masilia_ibexa_form.site.uploads.max_size'));
        self::assertTrue($container->getParameter('masilia_ibexa_form.site.admin_notification'));
    }

    public function testTheBlocksLeaveTheDefinitionOfAFormAlone(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new class extends Extension {
            public function getAlias(): string
            {
                return 'masilia_ibexa_blocks';
            }

            public function load(array $configs, ContainerBuilder $container): void
            {
            }
        });

        (new MasiliaIbexaFormExtension())->prepend($container);

        self::assertSame(
            [['system' => ['default' => ['fields' => ['ignored_types' => ['masilia_form']]]]]],
            $container->getExtensionConfig('masilia_ibexa_blocks'),
        );
    }

    public function testNothingIsSaidToTheBlocksWhenTheyAreNotThere(): void
    {
        $container = new ContainerBuilder();

        (new MasiliaIbexaFormExtension())->prepend($container);

        self::assertFalse($container->hasExtension('masilia_ibexa_blocks'));
        self::assertSame([], $container->getExtensionConfig('masilia_ibexa_blocks'));
    }

    public function testTheFieldTypeHasItsViewParameterProvider(): void
    {
        $definition = $this->container()->getDefinition(\Masilia\IbexaForm\FieldType\Form\ViewParameterProvider::class);

        self::assertSame([['alias' => 'masilia_form']], $definition->getTag('ibexa.field_type.view.parameter.provider'));
    }

    public function testTheFormIsDrawnByAControllerThePageCanCall(): void
    {
        $definition = $this->container()->getDefinition(\Masilia\Bundle\IbexaForm\Controller\FormController::class);

        self::assertTrue($definition->isPublic());
        self::assertTrue($definition->hasTag('controller.service_arguments'));
    }

    public function testTheBlockOfTheFieldAndItsCsrfTokenAreGivenToTheOtherBundles(): void
    {
        $container = new ContainerBuilder();

        (new MasiliaIbexaFormExtension())->prepend($container);

        self::assertSame(
            [['template' => '@ibexadesign/masilia_form/field.html.twig', 'priority' => 0]],
            $container->getExtensionConfig('ibexa')[0]['system']['default']['field_templates'],
        );
        self::assertSame([['csrf_protection' => ['stateless_token_ids' => ['masilia_form']]]], $container->getExtensionConfig('framework'));
    }

    public function testTheBuilderIsWiredIntoTheEditionOfAContent(): void
    {
        $container = $this->container();

        self::assertSame(
            [['fieldType' => 'masilia_form']],
            $container->getDefinition(\Masilia\IbexaForm\FieldType\Form\Mapper\FormValueFormMapper::class)->getTag('ibexa.admin_ui.field_type.form.mapper.value'),
        );
        self::assertSame(
            [['key' => 'masiliaFormBuilder']],
            $container->getDefinition(\Masilia\IbexaForm\Admin\BuilderConfigProvider::class)->getTag('ibexa.admin_ui.config.provider'),
        );
    }

    public function testTheTemplateOfTheBuilderAndItsPickerAreGivenToIbexa(): void
    {
        $container = new ContainerBuilder();

        (new MasiliaIbexaFormExtension())->prepend($container);

        $ibexa = $container->getExtensionConfig('ibexa')[0]['system'];
        self::assertSame(
            [['template' => '@ibexadesign/masilia_form/content_edit_form_fields.html.twig', 'priority' => 1]],
            $ibexa['admin_group']['admin_ui_forms']['content_edit']['form_templates'],
        );
        self::assertArrayHasKey('masilia_form_confirmation', $ibexa['default']['universal_discovery_widget_module']['configuration']);
    }
}
