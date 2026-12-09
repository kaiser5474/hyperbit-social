<?php

namespace App\Services\Deploy;

use Illuminate\Support\Facades\File;

/**
 * Reads what code is on disk (git commit, composer.lock hash) and what the
 * post-pull command last applied, without spawning processes: Hostinger
 * shared hosting disables proc_open, so `git rev-parse` is not an option.
 */
class DeployState
{
    public function __construct(
        protected ?string $basePath = null,
        protected ?string $statePath = null,
    ) {
        $this->basePath ??= base_path();
        $this->statePath ??= storage_path('app/deploy-state.json');
    }

    /**
     * The commit checked out in the working tree, or null if there is no .git.
     */
    public function currentCommit(): ?string
    {
        $gitDir = $this->basePath.'/.git';
        $head = $this->read($gitDir.'/HEAD');

        if ($head === null) {
            return null;
        }

        if (! str_starts_with($head, 'ref: ')) {
            return $this->sha($head);
        }

        $ref = trim(substr($head, 5));
        $loose = $this->read($gitDir.'/'.$ref);

        if ($loose !== null) {
            return $this->sha($loose);
        }

        $packed = $this->read($gitDir.'/packed-refs') ?? '';

        foreach (preg_split('/\R/', $packed) as $line) {
            if (str_ends_with($line, ' '.$ref)) {
                return $this->sha(strtok($line, ' '));
            }
        }

        return null;
    }

    public function composerLockHash(): ?string
    {
        $path = $this->basePath.'/composer.lock';

        return is_file($path) ? hash_file('sha256', $path) : null;
    }

    /**
     * Identifies the deployed code. Falls back to file modification times of
     * the folders whose changes need a cache rebuild or a migration when the
     * site is not a git checkout.
     */
    public function fingerprint(): string
    {
        $commit = $this->currentCommit();

        if ($commit !== null) {
            return 'git:'.$commit;
        }

        $parts = [];

        foreach (['config', 'routes', 'database/migrations', 'lang'] as $dir) {
            $path = $this->basePath.'/'.$dir;

            if (! is_dir($path)) {
                continue;
            }

            foreach (File::allFiles($path) as $file) {
                $parts[] = $file->getRelativePathname().':'.$file->getMTime().':'.$file->getSize();
            }
        }

        sort($parts);

        return 'files:'.hash('sha256', implode("\n", $parts));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function lastApplied(): ?array
    {
        $raw = $this->read($this->statePath);
        $data = $raw === null ? null : json_decode($raw, true);

        return is_array($data) ? $data : null;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    public function record(array $state): void
    {
        File::ensureDirectoryExists(dirname($this->statePath));
        File::put($this->statePath, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    protected function read(string $path): ?string
    {
        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $contents = trim((string) file_get_contents($path));

        return $contents === '' ? null : $contents;
    }

    protected function sha(string $value): ?string
    {
        $value = trim($value);

        return preg_match('/^[0-9a-f]{40}$/', $value) ? $value : null;
    }
}
