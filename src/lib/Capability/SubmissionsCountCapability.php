<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Capability;

use Ibexa\Core\Base\Exceptions\UnauthorizedException;
use Masilia\Contracts\IbexaAi\Os\AbstractCapability;
use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Preview;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionQuery;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionService;

/**
 * How many times a form was sent: a number, no personal data.
 *
 * @internal
 */
final class SubmissionsCountCapability extends AbstractCapability
{
    public function __construct(private readonly SubmissionService $submissions)
    {
    }

    public function name(): string
    {
        return 'form.submissions.count';
    }

    public function summary(): string
    {
        return 'How many submissions a form has received.';
    }

    public function description(): string
    {
        return 'Counts the submissions of the form held by a content, optionally in one language. A number only: nothing a visitor typed is shown.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'content' => ['type' => 'integer', 'minimum' => 1, 'description' => 'The id of the content that holds the form'],
                'language' => ['type' => 'string', 'description' => 'Only the submissions in this language (a language code such as eng-GB)'],
            ],
            'required' => ['content'],
        ];
    }

    public function risk(): Risk
    {
        return Risk::READ;
    }

    public function requires(): array
    {
        return [['masilia_form', 'read_submissions']];
    }

    public function examples(): array
    {
        return [['description' => 'How many people sent the form of the content 42', 'arguments' => ['content' => 42]]];
    }

    public function preview(array $arguments): Preview
    {
        return new Preview('Count the submissions of the form of the content '.(int) $arguments['content']);
    }

    public function execute(array $arguments): CapabilityResult
    {
        $language = isset($arguments['language']) && $arguments['language'] !== '' ? (string) $arguments['language'] : null;

        try {
            $count = $this->submissions->countSubmissions(SubmissionQuery::forForm((int) $arguments['content'], null, $language));
        } catch (UnauthorizedException) {
            return CapabilityResult::error('The current user may not read the submissions of this form.');
        }

        return CapabilityResult::ok(sprintf('%d submission(s).', $count), ['count' => $count]);
    }
}
