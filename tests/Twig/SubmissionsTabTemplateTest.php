<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Twig;

use DateTimeImmutable;
use DOMXPath;
use Masilia\Contracts\IbexaFormBuilder\Submission\Answer;
use Masilia\Contracts\IbexaFormBuilder\Submission\Submission;
use Masilia\IbexaFormBuilder\Tests\Support\AdminTemplates;
use PHPUnit\Framework\TestCase;

/** The tab "Submissions" of the view of a content, rendered with the real components of the admin of Ibexa. */
final class SubmissionsTabTemplateTest extends TestCase
{
    /**
     * @param list<Submission> $submissions
     *
     * @return array{string, DOMXPath}
     */
    private function render(array $submissions, int $total, bool $forbidden = false): array
    {
        $html = AdminTemplates::render('tab.html.twig', [
            'submissions' => $submissions,
            'total' => $total,
            'forbidden' => $forbidden,
            'list_url' => '/submissions/list',
            'export_url' => '/submissions/export',
        ]);

        return [$html, AdminTemplates::dom($html)];
    }

    private function submission(int $id): Submission
    {
        return new Submission($id, 42, 7, 'eng-GB', 1, 'site', null, new DateTimeImmutable('2026-06-15 10:30:00 UTC'), [
            new Answer('f_name', 'text', 'Name', 'Ada <i>'),
            new Answer('f_mail', 'email', 'E-mail', 'ada@example.org'),
            new Answer('f_msg', 'textarea', 'Message', 'never shown: only two answers'),
        ]);
    }

    public function testTheSubmissionsAreInTheTableOfTheAdminWithTheirHeadline(): void
    {
        [$html, $dom] = $this->render([$this->submission(5), $this->submission(6)], 12);

        self::assertSame(1, $dom->query('//table[contains(@class,"ibexa-table")]')->length);
        self::assertStringContainsString('12 submissions', $html);
        self::assertSame(2, $dom->query('//tbody//tr[contains(@class,"ibexa-table__row")]')->length);
        self::assertSame(1, $dom->query('//tbody//a[contains(@href,"/masilia.form_builder.submission.view?contentId=42&id=5")][contains(.,"2026-06-15 10:30")]')->length, 'the date is the link to the submission');
        self::assertStringContainsString('Name: Ada &lt;i&gt; · E-mail: ada@example.org', $html);
        self::assertStringNotContainsString('never shown', $html);
        self::assertStringNotContainsString('Ada <i>', $html);
    }

    public function testTheHeadlineHasItsPlural(): void
    {
        self::assertStringContainsString('1 submission', $this->render([$this->submission(5)], 1)[0]);
        self::assertStringNotContainsString('1 submissions', $this->render([$this->submission(5)], 1)[0]);
        self::assertStringContainsString('2 submissions', $this->render([$this->submission(5), $this->submission(6)], 2)[0]);
    }

    public function testACheckboxAnswerIsYesOrNoInTheSummary(): void
    {
        $submission = new Submission(5, 42, 7, 'eng-GB', 1, 'site', null, new DateTimeImmutable('2026-06-15 10:30:00 UTC'), [
            new Answer('f_agree', 'checkbox', 'Agreed', true),
            new Answer('f_news', 'checkbox', 'News', false),
        ]);

        self::assertStringContainsString('Agreed: Yes · News: No', $this->render([$submission], 1)[0]);
    }

    public function testTheTwoActionsAreInTheHeaderOfTheTable(): void
    {
        [, $dom] = $this->render([$this->submission(5)], 1);

        $actions = '//div[contains(@class,"ibexa-table-header__actions")]';
        self::assertSame(1, $dom->query($actions.'//a[@href="/submissions/list"][contains(@class,"ibexa-btn--secondary")][contains(.,"See all the submissions")]')->length);
        self::assertSame(1, $dom->query($actions.'//a[@href="/submissions/export"][contains(@class,"ibexa-btn--ghost")][contains(.,"Export (CSV)")]//use[contains(@*,"download")]')->length);
    }

    public function testWithNoSubmissionTheTableSaysSoAndHasNoAction(): void
    {
        [, $dom] = $this->render([], 0);

        self::assertSame(1, $dom->query('//tbody//td[contains(@class,"ibexa-table__empty-table-cell")]')->length);
        self::assertStringContainsString('Nobody has sent this form yet.', $dom->query('//tbody//td[contains(@class,"ibexa-table__empty-table-cell")]')->item(0)?->textContent ?? '');
        self::assertSame(0, $dom->query('//div[contains(@class,"ibexa-table-header__actions")]//a')->length);
    }

    public function testWhoMayNotReadThemSeesAnAlertAndNoTableAndNoData(): void
    {
        [$html, $dom] = $this->render([$this->submission(5)], 3, forbidden: true);

        self::assertSame(1, $dom->query('//div['.AdminTemplates::cls('ibexa-alert').']')->length, 'the alert of Ibexa');
        self::assertStringContainsString('may not read', $html);
        self::assertSame(0, $dom->query('//table')->length);
        self::assertStringNotContainsString('Ada', $html);
        self::assertStringNotContainsString('/submissions/export', $html);
    }

    public function testNothingIsLeftAsATranslationKey(): void
    {
        self::assertDoesNotMatchRegularExpression('/\b(list|tab|view)\.[a-z_]+\b/', strip_tags($this->render([$this->submission(5)], 1)[0]));
    }
}
