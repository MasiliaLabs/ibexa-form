<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Command;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\MVC\Symfony\SiteAccess;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\Bundle\IbexaFormBuilder\Command\PurgeSubmissionsCommand;
use Masilia\Contracts\IbexaFormBuilder\Submission\Answer;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionCreateStruct;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionQuery;
use Masilia\IbexaFormBuilder\Purge\SubmissionPurger;
use Masilia\IbexaFormBuilder\Settings\FormBuilderSettings;
use Masilia\IbexaFormBuilder\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class PurgeSubmissionsCommandTest extends TestCase
{
    /** @param array<string, int|null> $retention The days each siteaccess keeps its submissions */
    private function tester(TestDatabase $db, array $retention): CommandTester
    {
        $siteAccesses = $this->createMock(SiteAccessServiceInterface::class);
        $siteAccesses->method('getAll')->willReturn(array_map(static fn (string $name): SiteAccess => new SiteAccess($name), array_keys($retention)));

        // what each siteaccess says, as the config resolver gives it for a scope
        $config = new class($retention) implements ConfigResolverInterface {
            /** @param array<string, int|null> $retention */
            public function __construct(private readonly array $retention)
            {
            }

            public function getParameter(string $paramName, ?string $namespace = null, ?string $scope = null): mixed
            {
                return $this->retention[$scope];
            }

            public function hasParameter(string $paramName, ?string $namespace = null, ?string $scope = null): bool
            {
                return $paramName === 'retention_days' && ($this->retention[$scope] ?? null) !== null;
            }

            public function getDefaultNamespace(): string
            {
                return 'masilia_ibexa_form_builder';
            }

            public function setDefaultNamespace(string $defaultNamespace): void
            {
            }
        };

        return new CommandTester(new PurgeSubmissionsCommand(
            new SubmissionPurger($db->handler, new EventDispatcher(), $db->clock()),
            $siteAccesses,
            new FormBuilderSettings($config),
        ));
    }

    private function filled(): TestDatabase
    {
        $db = new TestDatabase();
        foreach (['site' => '2026-01-01 10:00:00 UTC', 'hub' => '2026-01-02 10:00:00 UTC'] as $siteaccess => $when) {
            $db->clock()->at($when);
            $db->handler->create(new SubmissionCreateStruct(42, 7, 'eng-GB', 1, $siteaccess, null, [new Answer('f', 'text', 'F', 'x')]));
        }
        $db->clock()->at('2026-06-15 10:00:00 UTC');

        return $db;
    }

    public function testEachSiteKeepsItsSubmissionsAsLongAsItSays(): void
    {
        $db = $this->filled();

        $tester = $this->tester($db, ['site' => 30, 'hub' => null]);
        $tester->execute([]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('1 submission(s) deleted.', $tester->getDisplay());
        self::assertStringContainsString('site', $tester->getDisplay());
        self::assertStringNotContainsString('hub', $tester->getDisplay(), 'a site that says nothing keeps everything and is not even listed');
        self::assertSame(1, $db->handler->count(SubmissionQuery::forForm(42)));
    }

    public function testADryRunSaysWhatWouldGoAndDeletesNothing(): void
    {
        $db = $this->filled();

        $tester = $this->tester($db, ['site' => 30, 'hub' => 30]);
        $tester->execute(['--dry-run' => true]);

        self::assertStringContainsString('2 submission(s) would be deleted.', $tester->getDisplay());
        self::assertStringContainsString('Would be deleted', $tester->getDisplay());
        self::assertSame(2, $db->handler->count(SubmissionQuery::forForm(42)));
    }

    public function testNoSiteThatSaysHowLongMeansNothingIsDeleted(): void
    {
        $db = $this->filled();

        $tester = $this->tester($db, ['site' => null, 'hub' => null]);
        $tester->execute([]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('every submission is kept', $tester->getDisplay());
        self::assertSame(2, $db->handler->count(SubmissionQuery::forForm(42)));
    }
}
