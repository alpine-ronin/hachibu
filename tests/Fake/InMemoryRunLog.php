<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Fake;

use AlpineRonin\Hachibu\Application\Port\RunLog;

final class InMemoryRunLog implements RunLog
{
    /**
     * @param list<array<string, mixed>> $entries
     */
    public function __construct(private array $entries = [], private readonly int $badLines = 0)
    {
    }

    /**
     * @param array<string, mixed> $entry
     */
    public function append(array $entry): void
    {
        $this->entries[] = $entry;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function entries(): array
    {
        return $this->entries;
    }

    public function badLines(): int
    {
        return $this->badLines;
    }
}
