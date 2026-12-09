<?php

namespace App\Console\Commands;

use App\Services\Deploy\DeployState;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Finishes a deploy after Hostinger's Git integration pulls new code.
 *
 * hPanel's Git deployment only copies files and has no post-deploy hook, so
 * this command runs every minute from the scheduler and does nothing until
 * the code on disk changes. Then it runs migrations and rebuilds the config,
 * route and view caches, all in-process (Artisan::call), because proc_open
 * is disabled on the plan. Composer cannot run there either: a changed
 * composer.lock is reported in the error log and vendor/ must be updated by
 * hand.
 */
class PostPullDeploy extends Command
{
    protected $signature = 'deploy:post-pull
        {--force : Run the steps even if the code has not changed}';

    protected $description = 'Run migrations and rebuild caches when new code has been pulled';

    public function handle(DeployState $state): int
    {
        $fingerprint = $state->fingerprint();
        $last = $state->lastApplied();

        if (! $this->option('force') && ($last['fingerprint'] ?? null) === $fingerprint) {
            $this->info('No new code since the last deploy.');

            return self::SUCCESS;
        }

        $lockHash = $state->composerLockHash();
        $lockChanged = $last !== null && ($last['composer_lock'] ?? null) !== $lockHash;

        if ($lockChanged) {
            Log::error('deploy:post-pull: composer.lock changed; vendor/ must be updated manually (composer cannot run on this host).', [
                'commit' => $state->currentCommit(),
            ]);
        }

        $steps = [];

        try {
            if (config('deploy.auto_migrate')) {
                $steps[] = $this->runStep('migrate', ['--force' => true]);
            }

            $steps[] = $this->runStep('config:cache');
            $steps[] = $this->runStep('route:cache');
            $steps[] = $this->runStep('view:cache');
        } catch (Throwable $e) {
            Log::error('deploy:post-pull failed; it will retry next minute.', [
                'commit' => $state->currentCommit(),
                'steps_done' => $steps,
                'exception' => $e->getMessage(),
            ]);
            $this->error('Deploy step failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $state->record([
            'fingerprint' => $fingerprint,
            'commit' => $state->currentCommit(),
            'composer_lock' => $lockHash,
            'composer_lock_changed' => $lockChanged,
            'steps' => $steps,
            'applied_at' => now()->toIso8601String(),
        ]);

        $this->info('Deploy steps done: '.implode(', ', $steps));

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    protected function runStep(string $command, array $parameters = []): string
    {
        $exitCode = Artisan::call($command, $parameters);

        if ($exitCode !== 0) {
            throw new \RuntimeException("{$command} exited with code {$exitCode}: ".trim(Artisan::output()));
        }

        return $command;
    }
}
