<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application;

final readonly class Calibration
{
    /**
     * @param list<int> $current
     * @param list<int> $proposed
     * @param list<LevelOutcome> $levels
     * @param list<ThresholdChange> $changes applied and skipped ones, in threshold order
     */
    public function __construct(
        public array $current,
        public array $proposed,
        public array $levels,
        public array $changes,
    ) {
    }

    public function hasChanges(): bool
    {
        return $this->proposed !== $this->current;
    }

    public function hasEnoughData(): bool
    {
        foreach ($this->levels as $level) {
            if ($level->hasEnoughRuns()) {
                return true;
            }
        }

        return false;
    }
}
