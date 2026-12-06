<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\Protection;

use Masilia\IbexaForm\Protection\SpamSignals;
use PHPUnit\Framework\TestCase;

final class SpamSignalsTest extends TestCase
{
    public function testNothingIsLookedAtUnlessTheSiteSaysSo(): void
    {
        self::assertNull((new SpamSignals())->check(['Buy now https://a.example https://b.example https://c.example casino']));
    }

    public function testTheLinksAreCountedAcrossTheAnswers(): void
    {
        $signals = new SpamSignals(maxLinks: 2);

        self::assertNull($signals->check(['One https://a.example and www.b.example', 'nothing here']));
        self::assertSame(
            ['message' => 'spam.too_many_links', 'parameters' => ['%max%' => '2']],
            $signals->check(['One https://a.example and www.b.example', 'and http://c.example/path?x=1']),
        );
    }

    public function testNoLinkAtAllMayBeAsked(): void
    {
        $signals = new SpamSignals(maxLinks: 0);

        self::assertNull($signals->check(['Hello, I would like to know more.']));
        self::assertNotNull($signals->check(['See www.example.org']));
    }

    public function testABlockedWordIsFoundWhateverTheCaseAndTheAccents(): void
    {
        $signals = new SpamSignals(blockedWords: ['crédit', 'Casino']);

        self::assertSame(['message' => 'spam.blocked_word', 'parameters' => []], $signals->check(['Un CREDIT rapide']));
        self::assertNotNull($signals->check(['Play at the casino!']));
        self::assertNotNull($signals->check(['credit']));
    }

    public function testAWordIsFoundOnlyAsAWord(): void
    {
        $signals = new SpamSignals(blockedWords: ['sex']);

        self::assertNull($signals->check(['Essex and Sussex']));
        self::assertNotNull($signals->check(['sex, drugs']));
    }

    public function testAPhraseIsFound(): void
    {
        $signals = new SpamSignals(blockedWords: ['work from home']);

        self::assertNotNull($signals->check(['Earn money: work from home today']));
        self::assertNull($signals->check(['work at home']));
    }

    public function testAnEmptyWordNeverMatches(): void
    {
        self::assertNull((new SpamSignals(blockedWords: ['', '  ']))->check(['anything']));
    }
}
