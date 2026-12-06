<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Twig;

use DOMDocument;
use Masilia\IbexaFormBuilder\Tests\Support\BuildsMailLook;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\IdentityTranslator;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

/**
 * The page of the mails is a page of the admin kit's skeleton: it sets what the skeleton asks for (a title, breadcrumbs, an entry, a root,
 * the actions of the context menu). The skeleton itself is tested in the kit; here it is replaced by a stand-in that shows what it was given.
 */
final class FormMailsPageTemplateTest extends TestCase
{
    use BuildsMailLook;

    /** @return array<string, string> what the skeleton was given, by name */
    private function given(string $view): array
    {
        $skeleton = <<<'TWIG'
            {% block kit_before_root %}{% endblock %}
            <skeleton
                title="{{ kit_title }}"
                crumbs="{% for crumb in kit_breadcrumbs %}{{ crumb.value }}{% if crumb.url is defined %}({{ crumb.url }}){% endif %}{% if not loop.last %}>{% endif %}{% endfor %}"
                entry="{{ kit_entry }}"
                body-class="{{ kit_body_class }}"
                container="{{ kit_container ? 'yes' : 'no' }}"
                actions="{{ kit_actions|join(',') }}"
                root="{{ kit_root.id }}"
                data="{% for name, value in kit_root.data %}{{ name }}={{ value }};{% endfor %}"
            ></skeleton>
            TWIG;
        $stubs = new ArrayLoader(['@ibexadesign/masilia_kit/page.html.twig' => $skeleton]);
        $views = new FilesystemLoader(dirname(__DIR__, 2).'/src/bundle/Resources/views/themes/admin');
        $twig = new Environment(new ChainLoader([$stubs, $views]), ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension(new IdentityTranslator()));
        $twig->addFunction(new TwigFunction('path', static fn (string $route): string => '/'.$route));
        $twig->addFunction(new TwigFunction('ibexa_udw_config', static fn (string $name): string => '{"config":"'.$name.'"}', ['is_safe' => ['json']]));

        $html = $twig->render('form_mails/page.html.twig', ['view' => $view, 'site' => $view === 'edit' ? $this->site() : null]);

        $document = new DOMDocument();
        $document->loadHTML('<!doctype html><meta charset="utf-8">'.$html, LIBXML_NOERROR);
        $node = $document->getElementsByTagName('skeleton')->item(0);
        self::assertNotNull($node);
        $given = [];
        foreach ($node->attributes ?? [] as $attribute) {
            $given[$attribute->name] = $attribute->value;
        }

        return $given;
    }

    public function testTheListIsInTheContainerOfTheAdminListsWithoutActions(): void
    {
        $given = $this->given('list');

        self::assertSame('mails.ui.title', $given['title']);
        self::assertSame('mails.ui.title', $given['crumbs']);
        self::assertSame('masilia-form-mails-react', $given['entry']);
        self::assertSame('yes', $given['container']);
        self::assertSame('', $given['actions']);
        self::assertSame('masilia-form-mails-root', $given['root']);
        self::assertStringContainsString('view=list;', $given['data']);
        self::assertStringContainsString('api=/masilia.form_mails.api.sites;', $given['data']);
        self::assertStringContainsString('list-url=/masilia.form_mails.page;', $given['data']);
        self::assertStringNotContainsString('udw=', $given['data'], 'the list has no image picker');
    }

    public function testTheEditorIsTheSiteWithItsActionsInTheContextMenuAndTheImagePicker(): void
    {
        $given = $this->given('edit');

        self::assertSame('Example Site', $given['title']);
        self::assertSame('mails.ui.title(/masilia.form_mails.page)>Example Site', $given['crumbs']);
        self::assertSame('no', $given['container']);
        self::assertSame('reset,save', $given['actions']);
        self::assertStringContainsString('view=edit;', $given['data']);
        self::assertStringContainsString('site=example_group;', $given['data']);
        self::assertStringContainsString('{"config":"image_asset"}', $given['data'], 'the native configuration of the picker of images');
    }

    public function testTheActionsAreTheOnesTheAppDrawsInTheContextMenu(): void
    {
        $app = (string) file_get_contents(dirname(__DIR__, 2).'/src/bundle/Resources/public/admin/form-mails/FormMailsApp.tsx');
        preg_match_all('/<ContextSlot name="([a-z]+)"/', $app, $slots);

        self::assertSame(['reset', 'save'], $slots[1], 'the slots of the app are the actions of the page, in order');
    }
}
