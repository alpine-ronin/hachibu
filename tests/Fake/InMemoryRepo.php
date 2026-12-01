<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Fake;

use AlpineRonin\Hachibu\Domain\Port\RepoContext;

final readonly class InMemoryRepo implements RepoContext
{
    /**
     * @param list<string> $files
     * @param array<string, int> $commits
     * @param list<string> $ignored
     */
    public function __construct(
        private array $files = [],
        private array $commits = [],
        private bool $repository = true,
        private string $root = '/repo',
        private array $ignored = [],
    ) {
    }

    public function isRepository(): bool
    {
        return $this->repository;
    }

    public function root(): string
    {
        return $this->root;
    }

    /**
     * @return list<string>
     */
    public function trackedFiles(): array
    {
        return $this->files;
    }

    /**
     * @param list<string> $files
     * @return array<string, int>
     */
    public function commitCounts(array $files, int $days): array
    {
        $counts = [];

        foreach ($files as $file) {
            $counts[$file] = $this->commits[$file] ?? 0;
        }

        return $counts;
    }

    public function isIgnored(string $path): bool
    {
        return in_array($path, $this->ignored, true);
    }
}
