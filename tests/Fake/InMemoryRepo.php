<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Fake;

use AlpineRonin\Hachibu\Domain\Port\RepoContext;

final class InMemoryRepo implements RepoContext
{
    /**
     * @param list<string> $files
     * @param array<string, int> $commits
     * @param list<string> $ignored
     * @param list<?string> $fingerprints one per call, the last one repeated
     */
    public function __construct(
        private readonly array $files = [],
        private readonly array $commits = [],
        private readonly bool $repository = true,
        private readonly string $root = '/repo',
        private readonly array $ignored = [],
        private array $fingerprints = [],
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

    public function fingerprint(): ?string
    {
        $fingerprint = $this->fingerprints[0] ?? null;

        if (count($this->fingerprints) > 1) {
            array_shift($this->fingerprints);
        }

        return $fingerprint;
    }

    public function isIgnored(string $path): bool
    {
        return in_array($path, $this->ignored, true);
    }
}
