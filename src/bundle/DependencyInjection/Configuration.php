<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaFormBuilder\DependencyInjection;

use Ibexa\Bundle\Core\DependencyInjection\Configuration\SiteAccessAware;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;

/** @internal */
final class Configuration extends SiteAccessAware\Configuration
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $tree = new TreeBuilder('masilia_ibexa_form_builder');

        // What changes from one site to the next (under `system`: a siteaccess or a siteaccess group). No default in these nodes: a
        // scope that does not say a setting leaves it to the scope below (siteaccess, group, default), and the defaults are the ones of
        // `Masilia\IbexaFormBuilder\Settings\FormBuilderSettings`. The admin builds and reads the forms in its own scope: what it
        // needs to know of a site (the size of the files) is read there, so it goes in `default` or in the admin group.
        $this->generateScopeBaseNode($tree->getRootNode())
            ->booleanNode('enabled')
                ->info('The forms of the site are shown and accept submissions (default: true)')
            ->end()
            ->scalarNode('form_theme')
                ->info('The Twig form theme of the forms of the site (default: @ibexadesign/masilia_form/form_theme.html.twig)')
            ->end()
            ->scalarNode('from_address')
                ->info('The mails of the forms are sent from it')
            ->end()
            ->booleanNode('admin_notification')
                ->info('A submission also shows in the notifications of the admin, for the owner of the form (default: false)')
            ->end()
            ->arrayNode('limits')
                ->info('What a visitor may send')
                ->children()
                    ->integerNode('max_fields')->min(1)->info('The most values a submission may carry (default 60)')->end()
                    ->integerNode('max_length')->min(1)->info('The most characters in one value (default 5000)')->end()
                ->end()
            ->end()
            ->arrayNode('uploads')
                ->info('The files a visitor may send')
                ->children()
                    ->integerNode('max_size')->min(1)->info('In megabytes: a question can ask for less, never for more (default 5)')->end()
                    ->arrayNode('mime_types')
                        ->info('The types of file allowed (default: PDF, images, text, office documents)')
                        ->scalarPrototype()->end()
                    ->end()
                ->end()
            ->end()
            ->arrayNode('mail')
                ->children()
                    ->integerNode('attach_max_size')->min(0)->info('In megabytes: the files up to this size are attached to the mail, a larger one is only named in it (default 5)')->end()
                ->end()
            ->end()
            ->integerNode('retention_days')
                ->min(1)
                ->info('The submissions older than this many days are deleted by `masilia:form:purge` (default: they are kept)')
            ->end()
            ->arrayNode('pagination')
                ->children()
                    ->integerNode('limit')->min(1)->info('The submissions by page in the admin (default 25)')->end()
                ->end()
            ->end()
            ->arrayNode('rate_limit')
                ->info('How often a visitor may send a form (needs symfony/rate-limiter). Nothing is limited by default.')
                ->children()
                    ->integerNode('limit')->min(1)->info('The number of submissions allowed in the interval')->end()
                    ->scalarNode('interval')->info('The interval: "1 minute", "15 minutes", "1 hour"')->end()
                ->end()
            ->end()
        ->end();

        return $tree;
    }
}
