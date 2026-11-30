<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\FieldKind;

use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Masilia\Contracts\IbexaFormBuilder\Submission\Answer;
use Masilia\IbexaFormBuilder\Settings\FormBuilderSettings;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A file the visitor sends. The editor may lower the size, never go over what the site allows (`uploads.max_size`), and the types are the
 * ones the site allows (`uploads.mime_types`). The answer keeps what is known of the file; the file itself is written by the one who stores the submission.
 *
 * @internal
 */
final class FileKind extends AbstractKind
{
    private const int MEGABYTE = 1024 * 1024;

    /** What a visitor may send unless the project says otherwise. */
    public const array DEFAULT_MIME_TYPES = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
        'text/plain',
        'text/csv',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.oasis.opendocument.text',
        'application/vnd.oasis.opendocument.spreadsheet',
    ];

    public function __construct(private readonly FormBuilderSettings $settings)
    {
    }

    public function identifier(): string
    {
        return 'file';
    }

    protected function formType(FormField $field): string
    {
        return FileType::class;
    }

    public function settingsConstraints(): Assert\Collection
    {
        return self::settingsOf(['maxSize' => self::wholeNumber(1, $this->maxMegabytes())]);
    }

    protected function typeOptions(FormField $field): array
    {
        return ['attr' => ['accept' => implode(',', $this->settings->uploadMimeTypes())]];
    }

    protected function constraints(FormField $field): array
    {
        $chosen = self::limitSetting($field, 'maxSize');
        $bytes = $chosen === null ? $this->settings->uploadMaxSize() : min($chosen * self::MEGABYTE, $this->settings->uploadMaxSize());

        return [new Assert\File(maxSize: max(1, $bytes), mimeTypes: $this->settings->uploadMimeTypes())];
    }

    public function toAnswer(mixed $data, FormField $field): Answer
    {
        $file = $data instanceof UploadedFile ? $data : null;

        return new Answer($field->id, $field->kind, $field->label, $file === null ? null : [
            'name' => $file->getClientOriginalName(),
            'size' => $file->getSize(),
            'type' => $file->getMimeType(),
            'path' => null,
        ]);
    }

    /** What the site allows, in whole megabytes (a question can always ask for one). */
    private function maxMegabytes(): int
    {
        return max(1, intdiv($this->settings->uploadMaxSize(), self::MEGABYTE));
    }

    public function describe(): array
    {
        return $this->description(120, 'upload', settings: [
            self::setting('maxSize', 'integer', null, 1, $this->maxMegabytes()),
        ]);
    }
}
