<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\Twig;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Bridge\Twig\Extension\AssetExtension;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Extension\HttpKernelExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Asset\Packages;
use Twig\Environment;
use Twig\Extra\CssInliner\CssInlinerExtension;
use Twig\Loader\ArrayLoader;
use Twig\Source;
use Twig\TwigFunction;

/** A template of the package that Twig cannot read must not reach a page: each one is parsed with the tags and functions the application has. */
final class TemplatesTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function templates(): iterable
    {
        $root = __DIR__.'/../../src/bundle/Resources/views';
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'twig') {
                yield substr($file->getPathname(), strlen($root) + 1) => [$file->getPathname()];
            }
        }
    }

    #[DataProvider('templates')]
    public function testTheTemplateIsValidTwig(string $path): void
    {
        $twig = new Environment(new ArrayLoader());
        $twig->addExtension(new TranslationExtension());
        $twig->addExtension(new CssInlinerExtension());
        $twig->addExtension(new FormExtension());
        $twig->addExtension(new AssetExtension(new Packages()));
        $twig->addExtension(new HttpKernelExtension());
        // the function of the admin that gives the configuration of the Universal Discovery Widget
        // the routing and the CSRF of the application
        $twig->addFunction(new TwigFunction('path', static fn (string $name, array $parameters = []): string => '/'.$name));
        $twig->addFunction(new TwigFunction('csrf_token', static fn (string $id): string => $id));
        $twig->addFunction(new TwigFunction('ibexa_icon_path', static fn (string $name): string => $name));
        $twig->addFunction(new TwigFunction('encore_entry_link_tags', static fn (string $entry): string => $entry));
        $twig->addFunction(new TwigFunction('encore_entry_script_tags', static fn (string $entry): string => $entry));
        $twig->addFunction(new TwigFunction('ibexa_udw_config', static fn (string $name, array $context = []): array => []));

        $source = new Source((string) file_get_contents($path), basename($path));

        // parse() throws a SyntaxError that names the line and the column
        self::assertNotNull($twig->parse($twig->tokenize($source)));
    }

    public function testThePackageHasTheTemplatesTheCodeAsksFor(): void
    {
        $names = array_map(static fn (array $row): string => basename($row[0]), iterator_to_array(self::templates(), false));
        sort($names);

        self::assertSame(
            ['challenge.html.twig', 'confirmation.html.twig', 'content_edit_form_fields.html.twig', 'field.html.twig', 'form.html.twig', 'form_theme.html.twig', 'list.html.twig', 'masilia_form_layout.html.twig', 'masilia_form_recap.html.twig', 'masilia_form_submission.html.twig', 'page.html.twig', 'preview.html.twig', 'preview_form.html.twig', 'tab.html.twig', 'view.html.twig'],
            $names,
        );
    }
}
