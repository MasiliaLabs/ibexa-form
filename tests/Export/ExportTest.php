<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Export;

use DateTimeImmutable;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormDefinition;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Masilia\Contracts\IbexaFormBuilder\Definition\Step;
use Masilia\Contracts\IbexaFormBuilder\Submission\Answer;
use Masilia\Contracts\IbexaFormBuilder\Submission\Submission;
use Masilia\IbexaFormBuilder\Export\CsvExporter;
use Masilia\IbexaFormBuilder\Export\SubmissionExport;
use Masilia\IbexaFormBuilder\Tests\Support\TestForms;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ExportTest extends TestCase
{
    private function export(): SubmissionExport
    {
        return new SubmissionExport((new TestForms())->kinds());
    }

    /** @param list<Answer> $answers */
    private function submission(int $id, array $answers, ?int $user = null): Submission
    {
        return new Submission($id, 42, 7, 'eng-GB', 1, 'site', $user, new DateTimeImmutable('2026-06-15 10:00:00 UTC'), $answers);
    }

    private function definition(): FormDefinition
    {
        return new FormDefinition([new Step('s1')], [
            new FormField('f_name', 'text', 's1', 'Full name'),
            new FormField('f_intro', 'paragraph', 's1', 'Read this.'),
            new FormField('f_mail', 'email', 's1', 'E-mail'),
        ]);
    }

    public function testTheColumnsAreTheQuestionsInTheOrderOfTheFormWithoutTheTextBetweenThem(): void
    {
        $columns = $this->export()->columns($this->definition(), []);

        self::assertSame([['id' => 'f_name', 'label' => 'Full name'], ['id' => 'f_mail', 'label' => 'E-mail']], $columns);
    }

    public function testAQuestionThatIsGoneKeepsItsColumnUnderTheNameItHadWhenItWasAnswered(): void
    {
        $old = $this->submission(1, [new Answer('f_name', 'text', 'Name (old)', 'Ada'), new Answer('f_old', 'text', 'Phone', '0102')]);

        $columns = $this->export()->columns($this->definition(), [$old]);

        self::assertSame(['Full name', 'E-mail', 'Phone'], array_column($columns, 'label'), 'the current name wins; the old question comes last');
    }

    public function testWithoutADefinitionTheAnswersAreAllThereIs(): void
    {
        $columns = $this->export()->columns(null, [$this->submission(1, [new Answer('a', 'text', 'A', 'x')]), $this->submission(2, [new Answer('b', 'text', 'B', 'y')])]);

        self::assertSame(['A', 'B'], array_column($columns, 'label'));
    }

    public function testARowHasTheBaseColumnsThenAnAnswerForEachQuestion(): void
    {
        $export = $this->export();
        $columns = $export->columns($this->definition(), []);

        $row = $export->row($this->submission(5, [new Answer('f_mail', 'email', 'E-mail', 'ada@example.org')], 14), $columns);

        self::assertSame(['5', '2026-06-15T10:00:00+00:00', 'eng-GB', '14', '', 'ada@example.org'], $row, 'no answer to the first question: an empty cell');
        self::assertSame(['ID', 'Date', 'Language', 'User', 'Full name', 'E-mail'], $export->headers($columns, ['ID', 'Date', 'Language', 'User']));
    }

    public function testAnAnonymousVisitorHasNoUserCell(): void
    {
        self::assertSame('', $this->export()->row($this->submission(5, []), [])[3]);
    }

    public function testEveryKindOfValueIsATextInACell(): void
    {
        self::assertSame('', SubmissionExport::value(null));
        self::assertSame('yes', SubmissionExport::value(true));
        self::assertSame('no', SubmissionExport::value(false));
        self::assertSame('3', SubmissionExport::value(3));
        self::assertSame('1.5', SubmissionExport::value(1.5));
        self::assertSame('a, b', SubmissionExport::value(['a', 'b']));
        self::assertSame('cv.pdf', SubmissionExport::value(['name' => 'cv.pdf', 'size' => 1, 'type' => 'application/pdf', 'path' => 'x/y.pdf']), 'a file is its name, never its path');
        self::assertSame('', SubmissionExport::value(new stdClass()));
    }

    public function testTheCsvIsQuotedWhereItHasToBe(): void
    {
        $lines = iterator_to_array((new CsvExporter())->lines(['A', 'B'], [['x, y', "say \"hi\"\nnow"], ['é', '']]), false);

        self::assertSame("A,B\r\n", $lines[0]);
        self::assertSame("\"x, y\",\"say \"\"hi\"\"\nnow\"\r\n", $lines[1]);
        self::assertSame("é,\r\n", $lines[2]);
    }

    public function testWhatASpreadsheetWouldRunAsAFormulaIsWrittenAsText(): void
    {
        foreach (['=SUM(A1:A9)', '+1+1', '-2+3', '@cmd', "\tx", "\rx"] as $dangerous) {
            self::assertSame("'".$dangerous, CsvExporter::cell($dangerous), $dangerous);
        }
        foreach (['', 'plain', 'a=b', '12', 12, 1.5, null] as $safe) {
            self::assertSame((string) $safe, CsvExporter::cell($safe));
        }
    }

    public function testTheFileStartsWithTheMarkThatMakesASpreadsheetReadUtf8(): void
    {
        self::assertSame("\xEF\xBB\xBF", CsvExporter::BOM);
    }
}
