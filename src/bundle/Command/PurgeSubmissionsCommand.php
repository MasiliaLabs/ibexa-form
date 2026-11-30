<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaFormBuilder\Command;

use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\IbexaFormBuilder\Purge\SubmissionPurger;
use Masilia\IbexaFormBuilder\Settings\FormBuilderSettings;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Deletes the submissions that a site keeps for too long: each siteaccess says how long (`masilia_ibexa_form_builder.system.<scope>.
 * retention_days`), and none says nothing: they are kept. Run every night by the cron of Ibexa (`ibexa:cron:run`).
 *
 * @internal
 */
#[AsCommand(name: 'masilia:form:purge', description: 'Delete the submissions of the forms that are older than the retention_days of their site (a site with none keeps them).')]
final class PurgeSubmissionsCommand extends Command
{
    public function __construct(
        private readonly SubmissionPurger $purger,
        private readonly SiteAccessServiceInterface $siteAccesses,
        private readonly FormBuilderSettings $settings,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Count what would be deleted, delete nothing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = $input->getOption('dry-run') === true;

        $rows = [];
        $total = 0;
        foreach ($this->siteAccesses->getAll() as $siteAccess) {
            $days = $this->settings->retentionDays($siteAccess->name);
            if ($days === null) {
                continue;
            }
            $count = $this->purger->purge($siteAccess->name, $days, $dryRun);
            $total += $count;
            $rows[] = [$siteAccess->name, $days, $count];
        }

        if ($rows === []) {
            $io->note('No site has a retention_days: every submission is kept.');

            return Command::SUCCESS;
        }
        $io->table(['Siteaccess', 'Kept (days)', $dryRun ? 'Would be deleted' : 'Deleted'], $rows);
        $io->success(sprintf($dryRun ? '%d submission(s) would be deleted.' : '%d submission(s) deleted.', $total));

        return Command::SUCCESS;
    }
}
