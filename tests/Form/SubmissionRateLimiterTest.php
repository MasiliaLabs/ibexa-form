<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Form;

use LogicException;
use Masilia\IbexaFormBuilder\Form\SubmissionRateLimiter;
use Masilia\IbexaFormBuilder\Tests\Support\ArrayConfigResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;

final class SubmissionRateLimiterTest extends TestCase
{
    private function request(string $ip = '10.0.0.1'): Request
    {
        return Request::create('/contact', 'POST', server: ['REMOTE_ADDR' => $ip]);
    }

    public function testNothingIsLimitedUnlessTheSiteSaysSo(): void
    {
        $limiter = new SubmissionRateLimiter(ArrayConfigResolver::settings());

        for ($i = 0; $i < 20; ++$i) {
            self::assertNull($limiter->check($this->request()));
        }
    }

    public function testAVisitorWhoHasUsedItsShareIsToldHowLongToWait(): void
    {
        $limiter = new SubmissionRateLimiter(ArrayConfigResolver::settings(['rate_limit.limit' => 2, 'rate_limit.interval' => '1 minute']), new ArrayAdapter());

        self::assertNull($limiter->check($this->request()));
        self::assertNull($limiter->check($this->request()));
        $wait = $limiter->check($this->request());

        self::assertIsInt($wait);
        self::assertGreaterThanOrEqual(1, $wait);
        self::assertLessThanOrEqual(120, $wait, 'about the interval');
    }

    public function testEachVisitorHasItsOwnShare(): void
    {
        $limiter = new SubmissionRateLimiter(ArrayConfigResolver::settings(['rate_limit.limit' => 1, 'rate_limit.interval' => '1 minute']), new ArrayAdapter());

        self::assertNull($limiter->check($this->request('10.0.0.1')));
        self::assertNotNull($limiter->check($this->request('10.0.0.1')));
        self::assertNull($limiter->check($this->request('10.0.0.2')));
    }

    public function testALimitWithoutACacheToCountInIsAMistakeOfTheProject(): void
    {
        $limiter = new SubmissionRateLimiter(ArrayConfigResolver::settings(['rate_limit.limit' => 1, 'rate_limit.interval' => '1 minute']));

        $this->expectException(LogicException::class);

        $limiter->check($this->request());
    }
}
