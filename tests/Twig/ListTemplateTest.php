<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Twig;

use DateTimeImmutable;
use DOMXPath;
use Masilia\Contracts\IbexaFormBuilder\Submission\Answer;
use Masilia\Contracts\IbexaFormBuilder\Submission\Submission;
use Masilia\IbexaFormBuilder\Tests\Support\AdminTemplates;
use Pagerfanta\Adapter\ArrayAdapter;
use Pagerfanta\Pagerfanta;
use PHPUnit\Framework\TestCase;

/** The list of the submissions, rendered with the real components of the admin of Ibexa (see AdminTemplates). */
final class ListTemplateTest extends TestCase
{
    /** @return list<Submission> */
    private function submissions(int $count = 2): array
    {
        $list = [];
        for ($i = 1; $i <= $count; ++$i) {
            $list[] = new Submission($i, 42, 7, 'eng-GB', 1, 'site', null, new DateTimeImmutable('2026-06-15 10:00:00 UTC +'.$i.' minutes'), [
                new Answer('f_name', 'text', 'Name', 'Ada <b>'.$i),
                new Answer('f_topic', 'select', 'Topic', 'press'),
            ]);
        }

        return $list;
    }

    /**
     * @param array<string, mixed> $override
     *
     * @return array{string, DOMXPath}
     */
    private function render(array $override = [], int $count = 2): array
    {
        $html = AdminTemplates::render('list.html.twig', $override + [
            'content' => (object) ['id' => 42, 'name' => 'Contact', 'contentInfo' => (object) ['mainLocationId' => 99]],
            'field' => (object) ['id' => 7],
            'pager' => new Pagerfanta(new ArrayAdapter($this->submissions($count))),
            'languages' => ['eng-GB', 'fre-FR'],
            'filters' => ['language' => '', 'from' => '', 'to' => ''],
            'range' => ['start' => null, 'end' => null],
            'delete_token' => 'masilia_form_delete',
            'can_export' => true,
            'can_delete' => true,
        ]);

        return [$html, AdminTemplates::dom($html)];
    }

    public function testThePageLoadsItsEntriesAndIsInTheTableOfTheAdmin(): void
    {
        [$html, $dom] = $this->render();

        self::assertStringContainsString('<link data-entry="ibexa-admin-ui-masilia-form-submissions-css">', $html);
        self::assertStringContainsString('<script data-entry="ibexa-admin-ui-masilia-form-submissions-js"></script>', $html);
        self::assertSame(1, $dom->query('//table[contains(@class,"ibexa-table")]')->length, 'the table of the admin, not a table of ours');
        self::assertStringContainsString('List (2)', $html, 'the headline of Ibexa for a list');
    }

    public function testTheFiltersAreTheFieldsOfIbexa(): void
    {
        [$html, $dom] = $this->render(['filters' => ['language' => 'fre-FR', 'from' => '1780000000', 'to' => ''], 'range' => ['start' => 1780000000, 'end' => null]]);

        self::assertSame(1, $dom->query('//form[contains(@class,"masilia-form-filters")]//div[contains(@class,"ibexa-dropdown--single")]')->length, 'the language is a dropdown of Ibexa');
        self::assertSame(1, $dom->query('//select[@name="language"][contains(@class,"ibexa-input--select")]')->length);
        self::assertSame(1, $dom->query('//select[@name="language"]/option[@value="fre-FR"][@selected]')->length);
        self::assertSame(2, $dom->query('//form[contains(@class,"masilia-form-filters")]//label[contains(@class,"ibexa-label")]')->length, 'the language and the period');
        self::assertSame(1, $dom->query('//form[contains(@class,"masilia-form-filters")]//input[@type="hidden"][@name="field"][@value="7"]')->length);
        self::assertStringContainsString('Results (2)', $html, 'with a filter the list says it has results');
    }

    public function testThePeriodIsTheRangePickerOfIbexaThatWritesTheTwoFieldsThatTheListReads(): void
    {
        [, $dom] = $this->render();

        $picker = $dom->query('//form//div['.AdminTemplates::cls('ibexa-date-time-range-single').']');
        self::assertSame(1, $picker->length, 'the component of Ibexa, inside the form of the filters');
        $data = static fn (string $name): ?string => $picker->item(0)?->attributes?->getNamedItem($name)?->nodeValue;
        self::assertSame('#masilia-form-filter-period', $data('data-period-selector'));
        self::assertSame('#masilia-form-filter-from', $data('data-start-selector'));
        self::assertSame('#masilia-form-filter-to', $data('data-end-selector'));
        self::assertSame(1, $dom->query('//form//input[contains(@class,"ibexa-date-time-picker__input")]')->length, 'the flatpickr input that the user sees');
        self::assertSame(1, $dom->query('//input[@id="masilia-form-filter-from"][@type="hidden"][@name="from"]')->length, 'the field the script writes, and the list reads');
        self::assertSame(1, $dom->query('//input[@id="masilia-form-filter-to"][@type="hidden"][@name="to"]')->length);
        self::assertSame(1, $dom->query('//input[@id="masilia-form-filter-period"][@type="hidden"][not(@name)]')->length, 'the field the script empties is not sent');
        self::assertSame(0, $dom->query('//input[@type="date"]')->length, 'no date field of the browser');
    }

    public function testThePickerStartsWithThePeriodThatIsAsked(): void
    {
        [, $dom] = $this->render(['filters' => ['language' => '', 'from' => '1780000000', 'to' => '1780259200'], 'range' => ['start' => 1780000000, 'end' => 1780259200]]);

        $picker = $dom->query('//div['.AdminTemplates::cls('ibexa-date-time-range-single').']')->item(0);
        self::assertSame('1780000000', $picker?->attributes?->getNamedItem('data-start')?->nodeValue);
        self::assertSame('1780259200', $picker?->attributes?->getNamedItem('data-end')?->nodeValue);
        self::assertSame(1, $dom->query('//input[@name="from"][@value="1780000000"]')->length);
        self::assertSame(1, $dom->query('//input[@name="to"][@value="1780259200"]')->length);
    }

    public function testWithoutAPeriodTheFieldsAreEmpty(): void
    {
        [, $dom] = $this->render();

        self::assertSame(1, $dom->query('//input[@name="from"][@value=""]')->length);
        self::assertSame(1, $dom->query('//input[@name="to"][@value=""]')->length);
    }

    public function testTheDropdownListsAllLanguagesOnceAndEachLanguageOnce(): void
    {
        foreach (['' => 'no filter', 'fre-FR' => 'a language chosen'] as $chosen => $case) {
            [, $dom] = $this->render(['filters' => ['language' => $chosen, 'from' => '', 'to' => '']]);

            self::assertSame(1, $dom->query('//li[contains(@class,"ibexa-dropdown__item")][@data-value=""]')->length, 'All languages, once ('.$case.')');
            self::assertSame(1, $dom->query('//li[contains(@class,"ibexa-dropdown__item")][@data-value="fre-FR"]')->length);
            self::assertSame(3, $dom->query('//li[contains(@class,"ibexa-dropdown__item")]')->length, 'all languages + the two languages of the content');
        }
    }

    public function testTheBoxesOfTheLinesAreInTheFormThatIsPosted(): void
    {
        [, $dom] = $this->render();

        self::assertSame(2, $dom->query('//form[@method="post"]//input[@name="ids[]"]')->length, 'what is sent is what is checked');
        self::assertSame(0, $dom->query('//form[@method="get"]//input[@name="ids[]"]')->length);
    }

    public function testACheckboxAnswerIsYesOrNoInTheSummary(): void
    {
        $submission = new Submission(1, 42, 7, 'eng-GB', 1, 'site', null, new DateTimeImmutable('2026-06-15 10:00:00 UTC'), [
            new Answer('f_agree', 'checkbox', 'Agreed', true),
            new Answer('f_news', 'checkbox', 'News', false),
            new Answer('f_more', 'checkbox', 'More', true),
        ]);

        [$html] = $this->render(['pager' => new Pagerfanta(new ArrayAdapter([$submission]))]);

        self::assertStringContainsString('Agreed: Yes · News: No · More: Yes', $html);
    }

    public function testResetIsOnlyThereWhenAFilterIs(): void
    {
        self::assertSame(0, $this->render()[1]->query('//a[contains(@href,"submission.list")][contains(.,"Reset")]')->length);
        self::assertSame(1, $this->render(['filters' => ['language' => '', 'from' => '', 'to' => '1780000000'], 'range' => ['start' => null, 'end' => 1780000000]])[1]->query('//a[contains(@href,"submission.list")][contains(.,"Reset")]')->length);
    }

    public function testEachLineHasItsBoxAndTheHeaderHasTheSelectAllBox(): void
    {
        [, $dom] = $this->render();

        self::assertSame(1, $dom->query('//thead//input[contains(@class,"ibexa-table__header-cell-checkbox")]')->length);
        self::assertSame(2, $dom->query('//tbody//td[contains(@class,"ibexa-table__cell--has-checkbox")]//input[@name="ids[]"][contains(@class,"ibexa-input--checkbox")]')->length);
        self::assertSame(1, $dom->query('//input[@name="ids[]"][@value="2"]')->length);
    }

    public function testTheBulkDeleteIsTheNativePatternAndHasNoInlineScript(): void
    {
        [$html, $dom] = $this->render();

        $form = $dom->query('//form[@method="post"][contains(@class,"ibexa-toggle-btn-state")]');
        self::assertSame(1, $form->length);
        self::assertSame('#masilia-form-delete', $form->item(0)?->attributes?->getNamedItem('data-toggle-button-id')?->nodeValue, 'the button that the script enables');
        self::assertSame(1, $dom->query('//button[@id="masilia-form-delete"][@disabled][@data-bs-target="#masilia-form-delete-modal"]')->length, 'disabled until a line is checked');
        self::assertSame(1, $dom->query('//form//button[@id="masilia-form-delete-submit"][@type="submit"][@hidden]')->length, 'what the modal clicks');
        self::assertSame(1, $dom->query('//form//input[@name="_token"][@value="token-masilia_form_delete"]')->length);
        self::assertSame(1, $dom->query('//div[@id="masilia-form-delete-modal"]//button[@data-click="#masilia-form-delete-submit"]')->length, 'the modal confirms');
        self::assertStringNotContainsString('onclick', $html);
        self::assertStringNotContainsString('confirm(', $html);
        self::assertStringContainsString('cannot be undone', $html);
    }

    public function testWhoMayNotDeleteHasNoBoxNoButtonNoForm(): void
    {
        [$html, $dom] = $this->render(['can_delete' => false]);

        self::assertSame(0, $dom->query('//input[@type="checkbox"]')->length);
        self::assertSame(0, $dom->query('//form[@method="post"]')->length);
        self::assertStringNotContainsString('masilia-form-delete', $html);
        self::assertSame(1, $dom->query('//a[contains(@href,"submission.export")]')->length, 'the export is another right');
    }

    public function testTheExportIsAnotherRight(): void
    {
        [, $dom] = $this->render(['can_export' => false]);

        self::assertSame(0, $dom->query('//a[contains(@href,"submission.export")]')->length);
        self::assertSame(1, $dom->query('//button[@id="masilia-form-delete"]')->length);
    }

    public function testTheExportIsAButtonOfTheHeaderOfTheTableWithItsIcon(): void
    {
        [, $dom] = $this->render();

        self::assertSame(1, $dom->query('//div[contains(@class,"ibexa-table-header__actions")]//a[contains(@class,"ibexa-btn--ghost")][contains(@href,"submission.export")]//use[contains(@*,"download")]')->length);
    }

    public function testTheDateOfALineIsTheLinkToItAndWhatWasAnsweredIsEscaped(): void
    {
        [$html, $dom] = $this->render();

        self::assertSame(1, $dom->query('//tbody//td//a[contains(@href,"/masilia.form_builder.submission.view?contentId=42&id=1")][contains(.,"2026-06-15 10:01")]')->length);
        self::assertStringContainsString('Name: Ada &lt;b&gt;1 · Topic: press', $html);
        self::assertStringNotContainsString('Ada <b>', $html);
    }

    public function testWithoutSubmissionsTheTableSaysSoAndFiltersChangeTheWords(): void
    {
        [, $dom] = $this->render(count: 0);
        // the empty state of the table is always in a <template> for the script; it is in the body only when there is nothing to list
        self::assertSame(1, $dom->query('//tbody//td[contains(@class,"ibexa-table__empty-table-cell")]')->length);
        self::assertStringContainsString('No submission yet.', $dom->query('//tbody//td[contains(@class,"ibexa-table__empty-table-cell")]')->item(0)?->textContent ?? '');

        $filtered = $this->render(['filters' => ['language' => 'fre-FR', 'from' => '', 'to' => '']], 0)[1];
        self::assertStringContainsString('No submission matches these filters.', $filtered->query('//tbody//td[contains(@class,"ibexa-table__empty-table-cell")]')->item(0)?->textContent ?? '');

        self::assertSame(0, $this->render()[1]->query('//tbody//td[contains(@class,"ibexa-table__empty-table-cell")]')->length, 'with submissions the body is the lines');
    }

    public function testNothingOfTheTemplatesIsLeftAsAKey(): void
    {
        [$html] = $this->render();

        self::assertDoesNotMatchRegularExpression('/\b(list|tab|view)\.[a-z_]+\b/', strip_tags($html), 'a key that shows is a text that was not translated (the blocks of an embed have no default domain)');
    }

    public function testThePaginationOfIbexaIsThereWhenThereAreSeveralPages(): void
    {
        $many = new Pagerfanta(new ArrayAdapter($this->submissions(60)));
        $many->setMaxPerPage(10);

        self::assertSame(1, $this->render(['pager' => $many])[1]->query('//div[@data-pagination]')->length);
        self::assertSame(0, $this->render()[1]->query('//div[@data-pagination]')->length);
    }
}
