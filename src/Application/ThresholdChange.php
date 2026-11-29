<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application;

use AlpineRonin\Hachibu\Domain\Level;

/**
 * A move of one threshold, the boundary between two adjacent levels, prompted by one level's outcomes.
 */
final readonly class ThresholdChange
{
    public function __construct(
        public int $index,
        public int $from,
        public int $to,
        public Level $prompting,
        public string $reason,
        public ?string $skipped = null,
    ) {
    }

    public function boundary(): string
    {
        return Level::from($this->index + 1)->name . '/' . Level::from($this->index + 2)->name;
    }

    public function skip(string $because): self
    {
        return new self($this->index, $this->from, $this->to, $this->prompting, $this->reason, $because);
    }
}
