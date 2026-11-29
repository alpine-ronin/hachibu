<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Domain\Port;

interface RepoContext
{
    public function isRepository(): bool;

    public function root(): string;

    /**
     * @return list<string>
     */
    public function trackedFiles(): array;

    /**
     * @param list<string> $files
     * @return array<string, int>
     */
    public function commitCounts(array $files, int $days): array;
}
