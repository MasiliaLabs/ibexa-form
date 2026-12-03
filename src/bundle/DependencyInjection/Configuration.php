<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaFormBuilder\DependencyInjection;

use Ibexa\Bundle\Core\DependencyInjection\Configuration\SiteAccessAware;
use Symfony\Component\Config\Definition\Builder\ScalarNodeDefinition;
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
                    ->arrayNode('tokens')
                        ->info('How the mails look on this site. Each key is optional; what is not said is the default of the package.')
                        ->children()
                            ->append(self::text('name', 'The name of the site, in the band at the top of the mail', '/^.{0,100}$/u', 'The name of the site is a text of 100 characters at most.'))
                            ->append(self::text('logo', 'The address (http or https) of an image for the band: it replaces the name', '/^(?:https?:\/\/[^\s"\'<>]+)?$/', 'The logo is the address (http or https) of an image.'))
                            ->append(self::text('hero', 'The address (http or https) of the image behind the title: the package has one (public/mail/hero-rings.png). The primary colour is behind it', '/^(?:https?:\/\/[A-Za-z0-9._~:\/?#\[\]@!$&*+,=%-]+)?$/', 'The hero is the address (http or https) of an image.'))
                            ->append(self::colour('primary', 'The colour of the band and of the marks: #rgb or #rrggbb'))
                            ->append(self::colour('contrast', 'The colour of the text on the primary colour'))
                            ->append(self::colour('accent', 'The colour of the ring of the logo and of the rule in the footer (white ring and no rule when it is not said)', mayBeEmpty: true))
                            ->append(self::colour('text', 'The colour of the text'))
                            ->append(self::colour('muted', 'The colour of the small text'))
                            ->append(self::colour('background', 'The colour behind the mail'))
                            ->append(self::colour('surface', 'The colour of the mail itself'))
                            ->append(self::text('font', 'The font of the mail, as in CSS: "Inter, Arial, sans-serif"', '/^(?:[A-Za-z0-9 ,._-]|\'[A-Za-z0-9 ,._-]*\'|"[A-Za-z0-9 ,._-]*")+$/', 'The font is names of fonts separated by commas.'))
                            ->append(self::text('heading_font', 'The font of the title, as in CSS: "\'Playfair Display\', Georgia, serif" (a mail client shows it only when it has it)', '/^(?:[A-Za-z0-9 ,._-]|\'[A-Za-z0-9 ,._-]*\'|"[A-Za-z0-9 ,._-]*")+$/', 'The heading font is names of fonts separated by commas.'))
                            ->append(self::text('radius', 'The corners of the mail: 8px, 0.5rem', '/^\d{1,3}(?:\.\d+)?(?:px|rem|em)$/', 'The radius is a size: 8px or 0.5rem.'))
                        ->end()
                    ->end()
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

    /** A colour as it is written in a mail: #rgb or #rrggbb, nothing a stylesheet could be made to do with it. */
    private static function colour(string $name, string $info, bool $mayBeEmpty = false): ScalarNodeDefinition
    {
        return self::text($name, $info, $mayBeEmpty ? '/^(?:#(?:[0-9a-fA-F]{3}){1,2})?$/' : '/^#(?:[0-9a-fA-F]{3}){1,2}$/', 'The colour of "'.$name.'" is written #rgb or #rrggbb.');
    }

    /** A setting that is a text of a known shape: it goes into the style of a mail, so it is checked when the configuration is read. */
    private static function text(string $name, string $info, string $pattern, string $message): ScalarNodeDefinition
    {
        $node = new ScalarNodeDefinition($name);
        $node->info($info)->validate()->ifTrue(static fn (mixed $value): bool => !is_string($value) || preg_match($pattern.'D', $value) !== 1)->thenInvalid($message)->end();

        return $node;
    }
}
