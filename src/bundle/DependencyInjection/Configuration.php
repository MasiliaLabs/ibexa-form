<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaForm\DependencyInjection;

use Ibexa\Bundle\Core\DependencyInjection\Configuration\SiteAccessAware;
use Masilia\IbexaForm\Settings\MailTokenRules;
use Symfony\Component\Config\Definition\Builder\ScalarNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;

/** @internal */
final class Configuration extends SiteAccessAware\Configuration
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $tree = new TreeBuilder('masilia_ibexa_form');

        // What changes from one site to the next (under `system`: a siteaccess or a siteaccess group). No default in these nodes: a
        // scope that does not say a setting leaves it to the scope below (siteaccess, group, default), and the defaults are the ones of
        // `Masilia\IbexaForm\Settings\FormSettings`. The admin builds and reads the forms in its own scope: what it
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
                    ->scalarNode('logo_variation')
                        ->info('The image variation of the logo that the admin picks for the mails of a site (default: large)')
                        ->validate()->ifTrue(static fn (mixed $value): bool => !is_string($value) || preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $value) !== 1)->thenInvalid('A variation is named with letters, digits, - and _.')->end()
                    ->end()
                    ->scalarNode('hero_variation')
                        ->info('The image variation of the image behind the title (default: original). A variation 600 pixels wide or more makes a lighter mail')
                        ->validate()->ifTrue(static fn (mixed $value): bool => !is_string($value) || preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $value) !== 1)->thenInvalid('A variation is named with letters, digits, - and _.')->end()
                    ->end()
                    ->arrayNode('tokens')
                        ->info('How the mails look on this site. Each key is optional; what is not said is the default of the package.')
                        ->children()
                            ->append(self::token('name', 'The name of the site, in the band at the top of the mail'))
                            ->append(self::token('logo', 'The address (http or https) of an image for the band: it replaces the name'))
                            ->append(self::token('hero', 'The address (http or https) of the image behind the title: the package has one (public/mail/hero-rings.png). The primary colour is behind it'))
                            ->append(self::token('primary', 'The colour of the band and of the marks: #rgb or #rrggbb'))
                            ->append(self::token('contrast', 'The colour of the text on the primary colour'))
                            ->append(self::token('accent', 'The colour of the ring of the logo and of the rule in the footer (white ring and no rule when it is not said)'))
                            ->append(self::token('text', 'The colour of the text'))
                            ->append(self::token('muted', 'The colour of the small text'))
                            ->append(self::token('background', 'The colour behind the mail'))
                            ->append(self::token('surface', 'The colour of the mail itself'))
                            ->append(self::token('font', 'The font of the mail, as in CSS: "Inter, Arial, sans-serif"'))
                            ->append(self::token('heading_font', 'The font of the title, as in CSS: "\'Playfair Display\', Georgia, serif" (a mail client shows it only when it has it)'))
                            ->append(self::token('radius', 'The corners of the mail: 8px, 0.5rem'))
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
            ->arrayNode('spam')
                ->info('What protects the forms of the site from robots, on top of the honeypot and the rate limit. Nothing here is on by default.')
                ->children()
                    ->scalarNode('secret')->info('Signs the challenges of the anti-spam question. Default: derived from the secret of the application (set one to share it between servers that do not share it)')->end()
                    ->arrayNode('challenge')
                        ->children()
                            ->integerNode('cost')->min(1000)->info('How hard the challenge is, in iterations of the key derivation (default 5000)')->end()
                            ->integerNode('expires')->min(60)->info('For how many seconds a challenge may be answered (default 3600)')->end()
                            ->integerNode('min_seconds')->min(0)->info('The seconds that must pass between the challenge and the submission (default 2; 0 turns it off)')->end()
                        ->end()
                    ->end()
                    ->integerNode('max_links')->min(0)->info('The most links the text answers of a form may hold (default: not counted)')->end()
                    ->arrayNode('blocked_words')->scalarPrototype()->end()->info('The words and phrases that a text answer may not hold (case and accents do not matter)')->end()
                ->end()
            ->end()
        ->end();

        return $tree;
    }

    /** A value of `mail.tokens`: the shape it must have is in `MailTokenRules`, shared with the admin that writes it. */
    private static function token(string $name, string $info): ScalarNodeDefinition
    {
        $node = new ScalarNodeDefinition($name);
        $node->info($info)->validate()->ifTrue(static fn (mixed $value): bool => !MailTokenRules::valid($name, $value))->thenInvalid(MailTokenRules::message($name))->end();

        return $node;
    }
}
