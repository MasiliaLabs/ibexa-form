<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Twig;

use DateTimeImmutable;
use DOMDocument;
use Masilia\Contracts\IbexaFormBuilder\Submission\Submission;
use Pagerfanta\Adapter\ArrayAdapter;
use Pagerfanta\Pagerfanta;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\Loader\ArrayLoader as MessageLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\TwigFunction;

/** The list of the submissions is rendered for real (the page around it is replaced by an empty one): what is in it is what the admin gets. */
final class ListTemplateTest extends TestCase
{
    private function render(string $deleteConfirm): string
    {
        $source = (string) file_get_contents(__DIR__.'/../../src/bundle/Resources/views/themes/admin/masilia_form/list.html.twig');
        $twig = new Environment(new ArrayLoader([
            'list.html.twig' => $source,
            '@ibexadesign/ui/layout.html.twig' => '{% block body_class %}{% endblock %}{% block breadcrumbs %}{% endblock %}{% block header %}{% endblock %}{% block content %}{% endblock %}',
            '@ibexadesign/ui/breadcrumbs.html.twig' => '',
            '@ibexadesign/ui/page_title.html.twig' => '',
            '@ibexadesign/ui/pagination.html.twig' => '',
        ]), ['autoescape' => 'html']);

        $translator = new Translator('en');
        $translator->addLoader('array', new MessageLoader());
        $translator->addResource('array', ['list.delete_confirm' => $deleteConfirm], 'en', 'masilia_ibexa_form_builder');
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addFunction(new TwigFunction('path', static fn (string $name): string => '/'.$name));
        $twig->addFunction(new TwigFunction('csrf_token', static fn (string $id): string => 'token-'.$id));

        $submission = new Submission(5, 42, 7, 'eng-GB', 1, 'site', null, new DateTimeImmutable('2026-06-15 10:00:00 UTC'), []);

        return $twig->render('list.html.twig', [
            'content' => ['id' => 42, 'name' => 'Contact', 'contentInfo' => ['mainLocationId' => 99]],
            'field' => ['id' => 7],
            'pager' => new Pagerfanta(new ArrayAdapter([$submission])),
            'languages' => ['eng-GB'],
            'filters' => ['language' => '', 'from' => '', 'to' => ''],
            'delete_token' => 'masilia_form_delete',
            'can_export' => true,
            'can_delete' => true,
        ]);
    }

    public function testTheConfirmationOfTheDeletionIsAScriptThatRunsEvenWhenItsTextHasQuotes(): void
    {
        $html = $this->render('Delete "these" submissions? It\'s final.');

        $page = new DOMDocument();
        @$page->loadHTML('<?xml encoding="utf-8"?>'.$html);
        $button = null;
        foreach ($page->getElementsByTagName('button') as $candidate) {
            if ($candidate->hasAttribute('onclick')) {
                $button = $candidate;
            }
        }

        self::assertNotNull($button, 'the button that deletes has its confirmation');
        // the attribute, as the browser reads it, is a call with a string that JavaScript can read back as the text
        self::assertSame('return confirm("Delete \"these\" submissions? It\'s final.");', $button->getAttribute('onclick'));
    }

    public function testTheListHasItsFormAndItsToken(): void
    {
        $html = $this->render('Sure?');

        self::assertStringContainsString('action="/masilia.form_builder.submission.delete"', $html);
        self::assertStringContainsString('value="token-masilia_form_delete"', $html);
        self::assertStringContainsString('name="ids[]" value="5"', $html);
    }
}
