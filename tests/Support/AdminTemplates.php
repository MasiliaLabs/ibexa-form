<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Support;

use DOMDocument;
use DOMXPath;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\Loader\XliffFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Extension\CoreExtension;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Twig\TwigTest;

/**
 * The admin templates of the package, rendered with the real components of the admin of Ibexa (ibexa/admin-ui is in the vendor of the
 * package): its table, its table header, its modal, its dropdown, its details. What belongs to the application and not to a component is
 * replaced: the layout of the page (menus, scripts), the breadcrumbs, the title, the pagination, the context menu, and the functions and
 * filters of the kernel. The translations of the package are the real ones.
 */
final class AdminTemplates
{
    private const ADMIN_UI = __DIR__.'/../../vendor/ibexa/admin-ui/src/bundle/Resources/views/themes/admin';
    private const PACKAGE = __DIR__.'/../../src/bundle/Resources/views/themes/admin';
    private const TRANSLATIONS = __DIR__.'/../../src/bundle/Resources/translations/';

    public static function twig(): Environment
    {
        $filesystem = new FilesystemLoader();
        // the package first: `@ibexadesign/masilia_form/...` is a template of the package, the rest are the components of Ibexa
        $filesystem->addPath(self::PACKAGE, 'ibexadesign');
        $filesystem->addPath(self::ADMIN_UI, 'ibexadesign');

        $twig = new Environment(new ChainLoader([
            new ArrayLoader([
                '@ibexadesign/ui/layout.html.twig' => '<main class="{% block body_class %}{% endblock %}">{% block stylesheets %}{% endblock %}'
                    .'{% block breadcrumbs %}{% endblock %}{% block header %}{% endblock %}{% block context_menu %}{% endblock %}'
                    .'{% block content %}{% endblock %}{% block javascripts %}{% endblock %}</main>',
                '@ibexadesign/ui/breadcrumbs.html.twig' => '<nav data-breadcrumbs>{{ items|map(item => item.value)|join(" > ") }}</nav>',
                '@ibexadesign/ui/page_title.html.twig' => '<h1>{{ title }}</h1>',
                '@ibexadesign/ui/pagination.html.twig' => '<div data-pagination></div>',
                '@ibexadesign/ui/component/context_menu/context_menu.html.twig' => '<ul data-context-menu>{{ menu_items }}</ul>',
            ]),
            $filesystem,
        ]), ['autoescape' => 'html', 'strict_variables' => true]);

        $twig->getExtension(CoreExtension::class)->setTimezone('UTC');

        $translator = new Translator('en');
        $translator->addLoader('xlf', new XliffFileLoader());
        $translator->addResource('xlf', self::TRANSLATIONS.'masilia_ibexa_form_builder.en.xlf', 'en', 'masilia_ibexa_form_builder');
        $translator->addResource('array', ['headline.list' => 'List (%count%)', 'headline.results' => 'Results (%count%)'], 'en', 'ibexa_headline');
        $translator->addLoader('array', new \Symfony\Component\Translation\Loader\ArrayLoader());
        $twig->addExtension(new TranslationExtension($translator));

        $twig->addFunction(new TwigFunction('ibexa_icon_path', static fn (string $name): string => '/icons.svg#'.$name));
        $twig->addFunction(new TwigFunction('asset', static fn (string $path): string => $path));
        $twig->addFunction(new TwigFunction('path', static fn (string $name, array $parameters = []): string => '/'.$name.($parameters === [] ? '' : '?'.http_build_query($parameters))));
        $twig->addFunction(new TwigFunction('csrf_token', static fn (string $id): string => 'token-'.$id));
        $twig->addFunction(new TwigFunction('encore_entry_link_tags', static fn (string $entry): string => '<link data-entry="'.$entry.'">', ['is_safe' => ['html']]));
        $twig->addFunction(new TwigFunction('encore_entry_script_tags', static fn (string $entry): string => '<script data-entry="'.$entry.'"></script>', ['is_safe' => ['html']]));
        $twig->addFilter(new TwigFilter('desc', static fn (string $text): string => $text));
        $twig->addTest(new TwigTest('selectedchoice', static fn (mixed $choice, mixed $value): bool => (string) ($choice->value ?? $choice['value'] ?? '') === (string) $value));

        return $twig;
    }

    /** @param array<string, mixed> $context */
    public static function render(string $template, array $context): string
    {
        return self::twig()->render('@ibexadesign/masilia_form/'.$template, $context);
    }

    /** The XPath test for an element that has the class as a whole word (`contains(@class, ...)` also finds `ibexa-details__item`). */
    public static function cls(string $class): string
    {
        return 'contains(concat(" ", normalize-space(@class), " "), " '.$class.' ")';
    }

    public static function dom(string $html): DOMXPath
    {
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8"?>'.$html);

        return new DOMXPath($document);
    }
}
