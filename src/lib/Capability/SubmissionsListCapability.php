<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Capability;

use Ibexa\Core\Base\Exceptions\UnauthorizedException;
use Masilia\Contracts\IbexaAi\Os\AbstractCapability;
use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Preview;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\Contracts\IbexaFormBuilder\Submission\Submission;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionQuery;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionService;
use Masilia\IbexaFormBuilder\Export\SubmissionExport;

/**
 * What visitors typed: personal data, so it is the card of an access that says so, and the policy of the module `masilia_form` is asked.
 * A file is named, never given.
 *
 * @internal
 */
final class SubmissionsListCapability extends AbstractCapability
{
    public const int DEFAULT_LIMIT = 20;

    public function __construct(private readonly SubmissionService $submissions)
    {
    }

    public function name(): string
    {
        return 'form.submissions.list';
    }

    public function summary(): string
    {
        return 'The latest submissions of a form, with the answers.';
    }

    public function description(): string
    {
        return 'Lists the latest submissions of the form held by a content, with each answer (the question and what the visitor typed). Personal data: only for who may read the submissions of that form, and not to be repeated beyond what is asked. A file is named, its content is not given.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'content' => ['type' => 'integer', 'minimum' => 1, 'description' => 'The id of the content that holds the form'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => 'How many of the latest (default 20)'],
                'language' => ['type' => 'string', 'description' => 'Only the submissions in this language (a language code such as eng-GB)'],
            ],
            'required' => ['content'],
        ];
    }

    public function risk(): Risk
    {
        return Risk::ACCESS;
    }

    public function requires(): array
    {
        return [['masilia_form', 'read_submissions']];
    }

    public function examples(): array
    {
        return [['description' => 'The 5 latest submissions of the form of the content 42', 'arguments' => ['content' => 42, 'limit' => 5]]];
    }

    public function preview(array $arguments): Preview
    {
        return new Preview(
            'Read the submissions of a form',
            [['Content', (string) (int) $arguments['content']], ['Latest', (string) (int) ($arguments['limit'] ?? self::DEFAULT_LIMIT)]],
            ['What the visitors typed is shown: personal data.'],
        );
    }

    public function execute(array $arguments): CapabilityResult
    {
        $language = isset($arguments['language']) && $arguments['language'] !== '' ? (string) $arguments['language'] : null;
        $limit = max(1, min(100, (int) ($arguments['limit'] ?? self::DEFAULT_LIMIT)));

        try {
            $list = $this->submissions->findSubmissions(SubmissionQuery::forForm((int) $arguments['content'], null, $language, limit: $limit));
        } catch (UnauthorizedException) {
            return CapabilityResult::error('The current user may not read the submissions of this form.');
        }

        return CapabilityResult::ok(
            sprintf('%d submission(s), the latest %d shown.', $list->totalCount, count($list->items)),
            ['total' => $list->totalCount, 'submissions' => array_map($this->row(...), $list->items)],
        );
    }

    /** @return array<string, mixed> */
    private function row(Submission $submission): array
    {
        return [
            'id' => $submission->id,
            'created' => $submission->created->format(DATE_ATOM),
            'language' => $submission->languageCode,
            'answers' => array_map(static fn ($answer): array => ['question' => $answer->label, 'answer' => SubmissionExport::value($answer->value)], $submission->answers),
        ];
    }
}
