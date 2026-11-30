<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Skill;

use Masilia\Contracts\IbexaAi\Os\Skill;

/**
 * What the form builder lets the assistant do, told to it.
 *
 * @internal
 */
final readonly class FormBuilderSkill implements Skill
{
    public function name(): string
    {
        return 'The forms';
    }

    public function instructions(): string
    {
        return <<<'PROMPT'
            A form is the value of a field of the type `masilia_form`: questions in steps, what the visitor sees once it is sent, and who is told. Visitors send it on the page that shows it, and the submissions are kept and listed in the admin.

            ## Make or change a form
            1. `form.kinds.list()` gives the kinds of question, the settings each accepts, and the shape of the value (`value`).
            2. Give that value as the field `form` of the content (the block `form_builder`): `content.create` or `content.update`. Put the block on a page like the other blocks.
            - Every question and every step has an `id` that never changes once the form is published (answers are kept under it): a letter, then letters, digits, `_` or `-`. Keep the ids of the questions that already exist when you change a form.
            - A question is in a step (`step` is the id of one of `steps`). The order of `fields` is the order on the page, grouped by step.
            - A question of a kind with choices (`has_choices`) needs `options`: `{value, label}`, with values that differ. The kind `paragraph` is a text between the questions (its `label` is the text) and is not answered.
            - `replyToField` is the id of an `email` question: the mails answer to that address, and `copyToSubmitter` sends the visitor a copy.
            - `confirmation` is a message, or a page (`type: location`, `locationId`).

            ## Submissions
            - `form.submissions.count(content, language?)`: how many. Numbers only.
            - `form.submissions.list(content, limit?, language?)`: the latest, with what the visitors typed. Personal data: say what was asked, no more.
            PROMPT;
    }
}
