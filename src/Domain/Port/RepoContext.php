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

    /**
     * @param string $path relative to the repository root
     */
    public function isIgnored(string $path): bool;

    /**
     * Changes whenever a file git does not ignore changes, or HEAD moves.
     *
     * @return ?string null when it cannot be told, e.g. outside a repository
     */
    public function fingerprint(): ?string;
}
