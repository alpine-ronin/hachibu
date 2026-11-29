<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application\Port;

interface RunLog
{
    /**
     * @param array<string, mixed> $entry
     */
    public function append(array $entry): void;

    /**
     * @return list<array<string, mixed>>
     */
    public function entries(): array;
}
