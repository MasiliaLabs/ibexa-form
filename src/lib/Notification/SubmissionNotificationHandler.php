<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Notification;

use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Notification\CreateStruct;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use League\Flysystem\FilesystemOperator;
use Masilia\IbexaFormBuilder\Tab\SubmissionsTab;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Email;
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
     * The mails, by the name they have in the folder of a design. They are rendered in the namespace of the design of the siteaccess that
     * the form was sent on (`@mattcch/emails/…`), not in `@ibexadesign`: the design engine remembers what `@ibexadesign/x` stands for
     * for as long as a process lives, and a worker handles the messages of every site. The name of the design is a variable of the
     * mails (`design`), which they use to name their layout and their parts.
     */
    public const string TEMPLATE = 'emails/masilia_form_submission.html.twig';
    public const string COPY_TEMPLATE = 'emails/masilia_form_copy.html.twig';
    public const string DOMAIN = 'masilia_ibexa_form_builder';

    public function __construct(
        private MailerInterface $mailer,
        private Environment $twig,
        private FilesystemOperator $files,
        private Repository $repository,
        private TranslatorInterface $translator,
        private LoggerInterface $logger,
        private ConfigResolverInterface $config,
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

    private function mails(SubmissionNotificationMessage $message): void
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
            $this->mailer->send($this->email($message, $subject, self::COPY_TEMPLATE)->to($message->replyTo));
        }
    }

    private function email(SubmissionNotificationMessage $message, string $subject, string $template): Email
    {
        $design = $this->design();
        $email = (new Email())
            ->subject($subject)
            ->html($this->twig->render('@'.$design.'/'.$template, [
                'message' => $message,
                'answers' => $message->answers,
                'subject' => $subject,
                'design' => $design,
            ]))
            ->text($this->plain($message));
        if ($message->from !== null) {
            $email->from($message->from);
        }

        return $email;
    }

    /** The design of the siteaccess that the worker has restored for this message. */
    private function design(): string
    {
        $design = $this->config->hasParameter('design') ? $this->config->getParameter('design') : null;

        return is_string($design) && $design !== '' ? $design : 'standard';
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
