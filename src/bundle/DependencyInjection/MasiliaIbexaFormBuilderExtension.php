<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaFormBuilder\DependencyInjection;

use Ibexa\Bundle\Core\DependencyInjection\Configuration\SiteAccessAware\ConfigurationProcessor;
use Masilia\Contracts\IbexaAi\Os\Capability;
use Masilia\Contracts\IbexaFormBuilder\FieldKind\FieldKind;
use Masilia\IbexaFormBuilder\FieldType\Form\Type;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\Yaml\Yaml;

/** @internal */
final class MasiliaIbexaFormBuilderExtension extends Extension implements PrependExtensionInterface
{
    public function getAlias(): string
    {
        return 'masilia_ibexa_form_builder';
    }

    /** What the bundle gives to the other bundles: one key of `prepend.yaml` per extension, as the bundles of Ibexa do. */
    public function prepend(ContainerBuilder $container): void
    {
        $file = __DIR__.'/../Resources/config/prepend.yaml';
        $container->addResource(new FileResource($file));

        /** @var array<string, array<string, mixed>> $configs */
        $configs = Yaml::parseFile($file, Yaml::PARSE_CONSTANT);
        foreach ($configs as $extension => $config) {
            $container->prependExtensionConfig($extension, $config);
        }

        // masilia/ibexa-blocks renders every field of a block and refuses a type it has no renderer for. The definition of a form is
        // drawn by this package, from the content (ibexa_render_field), so for the blocks it is a field to leave alone.
        // It is said for the scope `default`: a scope that lists its own `ignored_types` replaces this one and must add the type.
        if ($container->hasExtension('masilia_ibexa_blocks')) {
            $container->prependExtensionConfig('masilia_ibexa_blocks', ['system' => ['default' => ['fields' => ['ignored_types' => [Type::IDENTIFIER]]]]]);
        }
    }

    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->processConfiguration(new Configuration(), $configs);

        // Every service that implements FieldKind is a kind of question, whoever writes it: the tag is given here, as an attribute on
        // the interface would only be read when the interface is in a directory the container loads, and the contracts are not.
        $container->registerForAutoconfiguration(FieldKind::class)->addTag(FieldKind::TAG);

        $container->setParameter('masilia_ibexa_form_builder.schema_file', __DIR__.'/../Resources/config/storage/schema.yaml');

        $loader = new YamlFileLoader($container, new FileLocator(__DIR__.'/../Resources/config'));
        $loader->load('services.yaml');
        // The capabilities of the assistant only when masilia/ibexa-ai is there to run them.
        if (interface_exists(Capability::class)) {
            $loader->load('capabilities.yaml');
        }

        // The settings that change from one site to the next: read with the ConfigResolver, in the "masilia_ibexa_form_builder"
        // namespace, setting by setting, so that a site that says one leaves the others to its group or to "default".
        $processor = new ConfigurationProcessor($container, 'masilia_ibexa_form_builder');
        foreach ((array) ($config['system'] ?? []) as $scope => $settings) {
            foreach (self::leaves((array) $settings, '') as $name => $value) {
                $processor->getContextualizer()->setContextualParameter($name, (string) $scope, $value);
            }
        }
    }

    /**
     * The settings of a scope, by their dotted names (`uploads.max_size`).
     *
     * @param array<string, mixed> $node
     *
     * @return array<string, mixed>
     */
    private static function leaves(array $node, string $prefix): array
    {
        $leaves = [];
        foreach ($node as $key => $value) {
            $name = $prefix === '' ? $key : $prefix.'.'.$key;
            if (is_array($value) && !array_is_list($value)) {
                $leaves += self::leaves($value, $name);
            } else {
                $leaves[$name] = $value;
            }
        }

        return $leaves;
    }
}
