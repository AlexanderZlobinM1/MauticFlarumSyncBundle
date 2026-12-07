<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Command;

use MauticPlugin\MauticFlarumSyncBundle\Exception\FlarumSyncException;
use MauticPlugin\MauticFlarumSyncBundle\Sync\SyncService;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'mautic:flarum:sync', description: 'Synchronize Flarum users into Mautic contacts.')]
final class FlarumSyncCommand extends Command
{
    public function __construct(private readonly SyncService $syncService, private readonly LoggerInterface $logger)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Maximum users processed in this run.')
            ->addOption('resume', null, InputOption::VALUE_NONE, 'Resume from the stored checkpoint (the default).')
            ->addOption('full', null, InputOption::VALUE_NONE, 'Start a new full pass at offset zero.')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Read and report changes without writing contacts or checkpoints.')
            ->addOption('reset-checkpoint', null, InputOption::VALUE_NONE, 'Reset the stored checkpoint before the run.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ((bool) $input->getOption('resume') && (bool) $input->getOption('full')) {
            $output->writeln('<error>Use either --resume or --full, not both.</error>');

            return self::INVALID;
        }

        $limit = $input->getOption('limit');
        if (null !== $limit && (!is_numeric($limit) || (int) $limit < 1)) {
            $output->writeln('<error>--limit must be a positive integer.</error>');

            return self::INVALID;
        }

        try {
            $result = $this->syncService->run(
                (bool) $input->getOption('full') ? 'full' : 'resume',
                (bool) $input->getOption('dry-run'),
                null === $limit ? null : (int) $limit,
                (bool) $input->getOption('reset-checkpoint'),
            );
        } catch (FlarumSyncException $exception) {
            $output->writeln('<error>'.$this->safeError($exception).'</error>');

            return self::FAILURE;
        }

        $output->writeln(sprintf(
            'Flarum sync: status=%s; processed=%d; created=%d; updated=%d; skipped=%d; errors=%d; tags_added=%d; checkpoint=%d; completed_pass=%s',
            $result['status'],
            $result['processed'],
            $result['created'],
            $result['updated'],
            $result['skipped'],
            $result['errors'],
            $result['tags_added'],
            $result['checkpoint_offset'],
            $result['completed_pass'] ? 'yes' : 'no',
        ));

        return 'failed' === $result['status'] || $result['errors'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function safeError(\Throwable $exception): string
    {
        $message = preg_replace('/(?:Token|Bearer)\s+[A-Za-z0-9._~+\/-]+/i', 'Token [redacted]', trim($exception->getMessage())) ?? 'Flarum sync failed.';

        return '' === $message ? 'Flarum sync failed.' : $message;
    }
}
