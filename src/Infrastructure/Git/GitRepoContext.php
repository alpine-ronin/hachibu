<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Infrastructure\Git;

use AlpineRonin\Hachibu\Application\Port\CommandRunner;
use AlpineRonin\Hachibu\Domain\Port\RepoContext;

final class GitRepoContext implements RepoContext
{
    private ?string $root = null;
    private bool $resolved = false;

    /**
     * @var list<string>|null
     */
    private ?array $files = null;

    public function __construct(
        private readonly CommandRunner $runner,
        private readonly string $cwd,
    ) {
    }

    public function isRepository(): bool
    {
        return $this->resolveRoot() !== null;
    }

    public function root(): string
    {
        return $this->resolveRoot() ?? $this->cwd;
    }

    /**
     * @return list<string>
     */
    public function trackedFiles(): array
    {
        if ($this->files !== null) {
            return $this->files;
        }

        if (!$this->isRepository()) {
            return $this->files = [];
        }

        $result = $this->runner->capture(['git', 'ls-files', '--cached', '--others', '--exclude-standard'], $this->root());

        return $this->files = $result->isSuccessful() ? $result->lines() : [];
    }

    /**
     * @param list<string> $files
     * @return array<string, int>
     */
    public function commitCounts(array $files, int $days): array
    {
        if ($files === [] || !$this->isRepository()) {
            return [];
        }

        $result = $this->runner->capture(
            ['git', 'log', sprintf('--since=%d.days', $days), '--name-only', '--format=', '--', ...$files],
            $this->root(),
        );

        if (!$result->isSuccessful()) {
            return [];
        }

        $counts = array_fill_keys($files, 0);

        foreach ($result->lines() as $line) {
            if (isset($counts[$line])) {
                ++$counts[$line];
            }
        }

        return $counts;
    }

    public function isIgnored(string $path): bool
    {
        return $this->runner->capture(['git', 'check-ignore', '--quiet', '--', $path], $this->root())->isSuccessful();
    }

    public function fingerprint(): ?string
    {
        if (!$this->isRepository()) {
            return null;
        }

        $head = $this->runner->capture(['git', 'rev-parse', '--verify', '--quiet', 'HEAD'], $this->root());
        $status = $this->runner->capture(
            ['git', 'status', '--porcelain', '-z', '--no-renames', '--untracked-files=all', '--', '.', ':(exclude).hachibu'],
            $this->root(),
        );

        if (!$status->isSuccessful()) {
            return null;
        }

        $state = [trim($head->stdout), $status->stdout];
        clearstatcache();

        foreach (array_filter(explode("\0", $status->stdout), static fn (string $record): bool => $record !== '') as $record) {
            $path = $this->root() . '/' . substr($record, 3);
            $state[] = is_file($path) ? filemtime($path) . ':' . filesize($path) . ':' . fileinode($path) : 'absent';
        }

        return substr(hash('sha256', implode("\0", $state)), 0, 12);
    }

    private function resolveRoot(): ?string
    {
        if ($this->resolved) {
            return $this->root;
        }

        $this->resolved = true;

        if (!$this->runner->exists('git')) {
            return null;
        }

        $result = $this->runner->capture(['git', 'rev-parse', '--show-toplevel'], $this->cwd);

        return $this->root = $result->isSuccessful() ? trim($result->stdout) : null;
    }
}
