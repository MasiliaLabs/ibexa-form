<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Support;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\Field;
use Ibexa\Contracts\Core\Repository\Values\Content\VersionInfo;
use Ibexa\Contracts\Core\Variation\Values\ImageVariation;
use Ibexa\Contracts\Core\Variation\VariationHandler;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Masilia\IbexaFormBuilder\Admin\MailImageInfo;
use Masilia\IbexaFormBuilder\Admin\MailPreview;
use Masilia\IbexaFormBuilder\Admin\MailSettingsEditor;
use Masilia\IbexaFormBuilder\Mail\MailTexts;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\Loader\XliffFileLoader;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Extra\CssInliner\CssInlinerExtension;
use Twig\Loader\FilesystemLoader;

/** The services of the admin API of the mails, wired as the container does but on fakes, with the real templates and translations of the package. */
trait BuildsMailAdmin
{
    use BuildsMailLook;

    private Translator $translator;

    /** @param list<int> $images the contents that exist and have an image */
    private function mailImageInfo(array $images = [3936, 4001]): MailImageInfo
    {
        $contents = $this->createMock(ContentService::class);
        $contents->method('loadContent')->willReturnCallback(function (int $id) use ($images): Content {
            if (!in_array($id, $images, true)) {
                throw new NotFoundException('content', $id);
            }
            $content = $this->createMock(Content::class);
            $content->method('getFields')->willReturn([new Field(['fieldDefIdentifier' => 'image', 'fieldTypeIdentifier' => 'ibexa_image', 'value' => (object) ['id' => 1], 'languageCode' => 'eng-GB'])]);
            $content->method('getName')->willReturn('Image '.$id);
            $content->method('getVersionInfo')->willReturn($this->createMock(VersionInfo::class));

            return $content;
        });
        $variations = $this->createMock(VariationHandler::class);
        $variations->method('getVariation')->willReturn(new ImageVariation(['uri' => '/var/site/thumb.png']));

        return new MailImageInfo($contents, $variations);
    }

    private function mailTranslator(): Translator
    {
        if (isset($this->translator)) {
            return $this->translator;
        }
        $translator = new Translator('en');
        $translator->addLoader('xlf', new XliffFileLoader());
        foreach (['masilia_ibexa_form_builder', 'masilia_ibexa_form_builder_front'] as $domain) {
            foreach (['en', 'fr'] as $locale) {
                $translator->addResource('xlf', __DIR__.'/../../src/bundle/Resources/translations/'.$domain.'.'.$locale.'.xlf', $locale, $domain);
            }
        }

        return $this->translator = $translator;
    }

    /** @param array<string, mixed> $config */
    private function mailEditor(InMemoryMailSettingsStore $store, array $config = [], ?MailImageInfo $images = null): MailSettingsEditor
    {
        return new MailSettingsEditor(
            $store,
            $images ?? $this->mailImageInfo(),
            ArrayConfigResolver::settings($config),
            new MailTexts($this->localeConverter()),
            $this->mailImages(),
            $this->translator ?? $this->mailTranslator(),
        );
    }

    /** @param array<string, mixed> $config */
    private function mailPreview(InMemoryMailSettingsStore $store, array $config = []): MailPreview
    {
        $translator = $this->translator ?? $this->mailTranslator();
        $files = new FilesystemLoader();
        $files->addPath(__DIR__.'/../../src/bundle/Resources/views/themes/standard', 'ibexadesign');
        $twig = new Environment($files, ['autoescape' => 'html', 'strict_variables' => true]);
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addExtension(new CssInlinerExtension());

        return new MailPreview($twig, $this->mailLook($store, $config), $this->mailEditor($store, $config), $this->siteScope(), new MailTexts($this->localeConverter()), new LocaleSwitcher('en', [$translator]));
    }
}
