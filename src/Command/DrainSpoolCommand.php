<?php

declare(strict_types=1);

namespace App\Command;

use App\Webhook\Settings;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Cron every minute on the host: php bin/console webhook:spool:drain. Same job as the receiver's
 * bin/drain-spool.php, with this app's settings. One provider at a time: a project that does not answer keeps
 * only its own events on disk.
 */
#[AsCommand(name: 'webhook:spool:drain', description: 'Moves the events kept on local disk to their store')]
final class DrainSpoolCommand
{
    public function __construct(private readonly Settings $settings)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $env = $this->settings->env();
        $dir = $env('WEBHOOK_SPOOL_DIR');
        if ($dir === '') {
            return Command::SUCCESS;
        }
        $providers = array_unique(array_map(static fn (string $f): string => explode('__', basename($f))[0], glob($dir . '/*.json') ?: []));
        $failed = false;
        foreach ($providers as $provider) {
            try {
                $n = (new \WebhookReceiver\Spool($dir))->drain(
                    static fn (string $p, string $id, array $document) => \WebhookReceiver\firestore($env, $p)->write($p, $id, $document),
                    200,
                    $provider,
                );
                $output->writeln("$provider drained=$n");
            } catch (\Throwable $e) {
                $failed = true;
                $output->writeln("<error>$provider kept: " . $e->getMessage() . '</error>');
            }
        }

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
