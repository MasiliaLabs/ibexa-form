<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Twig;

use DateTimeImmutable;
use DOMXPath;
use Masilia\Contracts\IbexaFormBuilder\Submission\Answer;
use Masilia\Contracts\IbexaFormBuilder\Submission\Submission;
use Masilia\IbexaFormBuilder\Tests\Support\AdminTemplates;
use PHPUnit\Framework\TestCase;

/** One submission in the admin, rendered with the real components of Ibexa: its details, then its answers in a table. */
final class SubmissionViewTemplateTest extends TestCase
{
    /** @return array{string, DOMXPath} */
    private function render(Answer ...$answers): array
    {
        $html = AdminTemplates::render('view.html.twig', [
            'content' => (object) ['id' => 42, 'name' => 'Contact', 'contentInfo' => (object) ['mainLocationId' => 99]],
            'field' => (object) ['id' => 7],
            'submission' => new Submission(5, 42, 7, 'eng-GB', 1, 'site_fr', 14, new DateTimeImmutable('2026-06-15 10:30:15 UTC'), $answers),
        ]);

        return [$html, AdminTemplates::dom($html)];
    }

    /** @return list<string> the cells of the answers: label then value, row by row */
    private function rows(DOMXPath $dom): array
    {
        $rows = [];
        foreach ($dom->query('//tbody//tr[contains(@class,"ibexa-table__row")]') ?: [] as $row) {
            $rows[] = trim((string) preg_replace('/\s+/', ' ', $row->textContent));
        }

        return $rows;
    }

    public function testTheDetailsAreInTheDetailsComponentOfIbexa(): void
    {
        [$html, $dom] = $this->render(new Answer('f_name', 'text', 'Name', 'Ada'));

        self::assertSame(1, $dom->query('//div['.AdminTemplates::cls('ibexa-details').']')->length);
        self::assertStringContainsString('2026-06-15 10:30:15', $html);
        self::assertStringContainsString('eng-GB', $html);
        self::assertStringContainsString('site_fr', $html);
        self::assertSame(4, $dom->query('//div[contains(@class,"ibexa-details__item-label")]')->length, 'date, language, siteaccess, user');
    }

    public function testTheAnswersAreInTheTableOfTheAdminInTheOrderOfTheForm(): void
    {
        [, $dom] = $this->render(
            new Answer('f_name', 'text', 'Name', 'Ada'),
            new Answer('f_agree', 'checkbox', 'Agreed', true),
            new Answer('f_news', 'checkbox', 'News', false),
            new Answer('f_topics', 'checkboxes', 'Topics', ['climate', 'energy']),
            new Answer('f_skip', 'text', 'Skipped', null),
        );

        self::assertSame(['Name Ada', 'Agreed Yes', 'News No', 'Topics climate, energy', 'Skipped —'], $this->rows($dom));
        self::assertSame(1, $dom->query('//table[contains(@class,"ibexa-table")]')->length);
    }

    public function testALongTextKeepsItsLineBreaksAndIsEscaped(): void
    {
        [$html] = $this->render(new Answer('f_msg', 'textarea', 'Message', "line one\n<script>alert(1)</script>"));

        self::assertStringContainsString('line one<br />', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        self::assertStringNotContainsString('<script>alert', $html);
    }

    public function testAFileThatIsStillThereIsADownloadButtonWithItsSize(): void
    {
        [, $dom] = $this->render(new Answer('f_cv', 'file', 'CV', ['name' => 'cv <1>.pdf', 'size' => 2048, 'type' => 'application/pdf', 'path' => '42/a.pdf']));

        $link = $dom->query('//tbody//a[contains(@class,"ibexa-btn--ghost")][contains(@href,"submission.file?contentId=42&id=5&fieldId=f_cv")]');
        self::assertSame(1, $link->length);
        self::assertSame('cv <1>.pdf', trim((string) $link->item(0)?->textContent));
        self::assertSame(1, $dom->query('//tbody//a//use[contains(@*,"download")]')->length);
        self::assertStringContainsString('2 KB', $this->rows($dom)[0]);
    }

    public function testAFileThatIsNoLongerThereIsOnlyItsName(): void
    {
        [, $dom] = $this->render(new Answer('f_cv', 'file', 'CV', ['name' => 'cv.pdf', 'size' => 2048, 'type' => 'application/pdf', 'path' => null]));

        self::assertSame(0, $dom->query('//tbody//a')->length);
        self::assertStringContainsString('cv.pdf', $this->rows($dom)[0]);
    }

    public function testTheWayBackToTheListIsInTheContextMenu(): void
    {
        [, $dom] = $this->render(new Answer('f_name', 'text', 'Name', 'Ada'));

        self::assertSame(1, $dom->query('//ul[@data-context-menu]//a[contains(@class,"ibexa-btn--secondary")][contains(@href,"submission.list?contentId=42&field=7")][contains(.,"Back to the list")]')->length);
        self::assertSame('Contact > Submissions > Submission 5', trim((string) $dom->query('//nav[@data-breadcrumbs]')->item(0)?->textContent));
    }

    public function testNothingIsLeftAsATranslationKey(): void
    {
        self::assertDoesNotMatchRegularExpression('/\b(list|tab|view)\.[a-z_]+\b/', strip_tags($this->render(new Answer('f_name', 'text', 'Name', 'Ada'))[0]));
    }
}
