<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Admin;

use Masilia\Contracts\IbexaSites\Site;
use Masilia\IbexaFormBuilder\Mail\MailLook;
use Masilia\IbexaFormBuilder\Mail\MailTexts;
use Masilia\IbexaFormBuilder\Notification\SubmissionNotificationHandler;
use Masilia\IbexaFormBuilder\Notification\SubmissionNotificationMessage;
use Masilia\IbexaFormBuilder\Site\SiteScope;
use Symfony\Component\Translation\LocaleSwitcher;
use Twig\Environment;

/**
 * The real mail of a site, drawn with settings that are not saved yet and a submission made up for the occasion. It is rendered as the
 * worker renders it (the same templates, through `@ibexadesign`, in the scope of the site, in the language chosen), so what the page shows is
 * what the visitors are sent.
 *
 * @internal
 */
final readonly class MailPreview
{
    public const string TEAM = 'team';
    public const string RECAP = 'recap';
    private const string SUBJECT = 'New message from the contact form';

    public function __construct(
        private Environment $twig,
        private MailLook $look,
        private MailSettingsEditor $editor,
        private SiteScope $scope,
        private MailTexts $texts,
        private LocaleSwitcher $locale,
    ) {
    }

    /**
     * @param array<mixed> $body the settings of the page, as it would save them
     *
     * @throws InvalidMailSettings
     */
    public function html(Site $site, array $body, string $mail, string $languageCode): string
    {
        $draft = $this->editor->parse($site, $body);
        $message = self::message($languageCode);

        return $this->locale->runWithLocale($this->texts->locale($languageCode), fn (): string => $this->scope->run($site, function () use ($site, $draft, $mail, $languageCode, $message): string {
            $view = $this->look->view($site, $languageCode, null, $draft);

            return $this->twig->render('@ibexadesign/'.($mail === self::RECAP ? SubmissionNotificationHandler::RECAP_TEMPLATE : SubmissionNotificationHandler::TEMPLATE), [
                'message' => $message,
                'answers' => $message->answers,
                'subject' => self::SUBJECT,
                'mail' => $view->tokens,
                'texts' => $view->texts,
                // the mail is drawn to be edited: its parts can be clicked (the real mails are not)
                'preview' => true,
            ]);
        }));
    }

    /** A submission such as a contact form makes: what the people see to judge the look of the mail */
    private static function message(string $languageCode): SubmissionNotificationMessage
    {
        return new SubmissionNotificationMessage(
            0,
            0,
            $languageCode,
            128,
            [
                ['fieldId' => 'name', 'kind' => 'text', 'label' => 'Full name', 'value' => 'Ada Lovelace'],
                ['fieldId' => 'email', 'kind' => 'email', 'label' => 'E-mail', 'value' => 'ada@example.org'],
                ['fieldId' => 'phone', 'kind' => 'tel', 'label' => 'Phone', 'value' => null],
                ['fieldId' => 'topic', 'kind' => 'select', 'label' => 'Topic', 'value' => 'Press'],
                ['fieldId' => 'interests', 'kind' => 'checkboxes', 'label' => 'Interests', 'value' => ['Climate', 'Energy']],
                ['fieldId' => 'message', 'kind' => 'textarea', 'label' => 'Message', 'value' => "Hello,\nWe are preparing a piece on grid storage and would like to ask your team two questions before Friday."],
                ['fieldId' => 'file', 'kind' => 'file', 'label' => 'Attachment', 'value' => ['name' => 'brief-grid-storage.pdf', 'size' => 217088, 'type' => 'application/pdf', 'path' => 'preview/brief.pdf']],
                ['fieldId' => 'agree', 'kind' => 'checkbox', 'label' => 'I agree to be contacted', 'value' => true],
            ],
            [],
            self::SUBJECT,
            'ada@example.org',
            true,
            null,
            0,
            false,
            true,
        );
    }
}
