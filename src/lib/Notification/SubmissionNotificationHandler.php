<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Notification;

use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Notification\CreateStruct;
use League\Flysystem\FilesystemOperator;
use Masilia\IbexaFormBuilder\Mail\MailLook;
use Masilia\IbexaFormBuilder\Mail\MailTexts;
use Masilia\IbexaFormBuilder\Mail\MailView;
use Masilia\IbexaFormBuilder\Settings\FormBuilderSettings;
use Masilia\IbexaFormBuilder\Site\SiteLocator;
use Masilia\IbexaFormBuilder\Tab\SubmissionsTab;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Email;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;
use Twig\Environment;

/**
 * Tells of a submission: a mail to the people the form names, a copy to the visitor who asked for one, and a notification in the admin
 * for the owner of the form. It runs in a worker, with the siteaccess the form was sent on (Ibexa's messenger restores it).
 *
 * The mail goes first and a failure of it makes the queue try again; the notification of the admin comes after, and is not tried again
 * (it would be doubled when the mail is sent twice): if it fails, that is logged.
 *
 * @internal
 */
#[AsMessageHandler]
final readonly class SubmissionNotificationHandler
{
    /**
     * The mails, by the name they have in the folder of a design: found through the design engine (`@ibexadesign`), as the design of
     * the siteaccess that the form was sent on (the worker restores it from the stamp that Ibexa puts on the message) says. A design
     * overrides one by writing this path in its folder.
     */
    public const string TEMPLATE = 'emails/masilia_form_submission.html.twig';
    public const string RECAP_TEMPLATE = 'emails/masilia_form_recap.html.twig';
    public const string DOMAIN = 'masilia_ibexa_form_builder';

    public function __construct(
        private MailerInterface $mailer,
        private Environment $twig,
        private FilesystemOperator $files,
        private Repository $repository,
        private TranslatorInterface $translator,
        private LoggerInterface $logger,
        private FormBuilderSettings $settings,
        private MailLook $look,
        private SiteLocator $sites,
        private MailTexts $texts,
        private LocaleSwitcher $locale,
    ) {
    }

    public function __invoke(SubmissionNotificationMessage $message): void
    {
        // A mail that fails is tried again by the queue, with its files: they go only once it has been sent.
        $this->mails($message);
        if (!$message->kept) {
            foreach ($message->files() as $path) {
                $this->files->delete($path);
            }
        }

        if ($message->adminNotification) {
            $this->tellTheAdmin($message);
        }
    }

    /** The mails are written in the language of the form, not in the one a worker happens to have. */
    private function mails(SubmissionNotificationMessage $message): void
    {
        $this->locale->runWithLocale($this->texts->locale($message->languageCode), function () use ($message): void {
            $this->send($message);
        });
    }

    private function send(SubmissionNotificationMessage $message): void
    {
        $subject = $message->subject !== '' ? $message->subject : $this->translator->trans('mail.subject', [], self::DOMAIN);

        if ($message->recipients !== []) {
            $email = $this->email($message, $subject, self::TEMPLATE)->to(...$message->recipients);
            if ($message->replyTo !== null) {
                $email->replyTo($message->replyTo);
            }
            $this->attach($email, $message);
            $this->mailer->send($email);
        }

        if ($message->copyToSubmitter && $message->replyTo !== null) {
            $this->mailer->send($this->email($message, $subject, self::RECAP_TEMPLATE)->to($message->replyTo));
        }
    }

    /** What the site of the form set for its mails (admin, then config, then defaults); the config alone for a site that is not in the registry. */
    private function viewOf(SubmissionNotificationMessage $message): MailView
    {
        $site = $this->sites->current();

        return $site === null ? new MailView($this->settings->mailTokens(), []) : $this->look->view($site, $message->languageCode, $this->sites->currentSiteaccess());
    }

    private function email(SubmissionNotificationMessage $message, string $subject, string $template): Email
    {
        $view = $this->viewOf($message);
        $email = (new Email())
            ->subject($subject)
            ->html($this->twig->render('@ibexadesign/'.$template, [
                'message' => $message,
                'answers' => $message->answers,
                'subject' => $subject,
                'mail' => $view->tokens,
                'texts' => $view->texts,
            ]))
            ->text($this->plain($message));
        if ($message->from !== null) {
            $email->from($message->from);
        }

        return $email;
    }

    /** The files up to the limit of the site go with the mail; a larger one is only named, and stays in the admin. */
    private function attach(Email $email, SubmissionNotificationMessage $message): void
    {
        foreach ($message->answers as $answer) {
            $file = $answer['value'];
            if (!is_array($file) || !is_string($file['path'] ?? null) || (int) ($file['size'] ?? 0) > $message->attachMaxSize) {
                continue;
            }
            if ($this->files->fileExists($file['path'])) {
                $email->attach($this->files->read($file['path']), is_string($file['name'] ?? null) ? $file['name'] : null, is_string($file['type'] ?? null) ? $file['type'] : null);
            }
        }
    }

    private function plain(SubmissionNotificationMessage $message): string
    {
        $lines = [];
        foreach ($message->answers as $answer) {
            $value = $answer['value'];
            $lines[] = $answer['label'].': '.match (true) {
                is_array($value) && isset($value['name']) => (string) $value['name'],
                is_array($value) => implode(', ', array_map(strval(...), $value)),
                is_bool($value) => $value ? 'yes' : 'no',
                default => (string) ($value ?? ''),
            };
        }

        return implode("\n", $lines);
    }

    private function tellTheAdmin(SubmissionNotificationMessage $message): void
    {
        try {
            // the notification of an Ibexa user: the native type "system", which the admin already draws
            $this->repository->sudo(function (Repository $repository) use ($message): void {
                $info = $repository->getContentService()->loadContentInfo($message->contentId);

                $struct = new CreateStruct();
                $struct->ownerId = $info->ownerId;
                $struct->type = 'system';
                $struct->data = [
                    'subject' => $this->translator->trans('notification.admin.subject', [], self::DOMAIN),
                    'content' => $this->translator->trans('notification.admin.content', ['%form%' => $info->name], self::DOMAIN),
                    'route_name' => 'ibexa.content.view',
                    // the view of the content, at its tab of the submissions
                    'route_params' => ['contentId' => $info->id, 'locationId' => $info->mainLocationId, '_fragment' => SubmissionsTab::URI_FRAGMENT],
                ];
                $repository->getNotificationService()->createNotification($struct);
            });
        } catch (Throwable $e) {
            $this->logger->error('The owner of a form could not be notified in the admin of a submission.', ['contentId' => $message->contentId, 'exception' => $e]);
        }
    }
}
