<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application;

use AlpineRonin\Hachibu\Domain\Intent;
use AlpineRonin\Hachibu\Domain\Level;

final readonly class Outcome
{
    public function __construct(
        public Intent $intent,
        public Level $level,
        public int $runs,
        public int $successes,
        public int $failures,
        public int $escalations,
    ) {
    }

    public function hasEnoughRuns(): bool
    {
        return $this->runs >= BuildOutcomes::MIN_RUNS;
    }

    public function successRate(): ?float
    {
        return $this->rate($this->successes);
    }

    public function failureRate(): ?float
    {
        return $this->rate($this->failures);
    }

    public function escalationRate(): ?float
    {
        return $this->rate($this->escalations);
    }

    private function rate(int $count): ?float
    {
        if (!$this->hasEnoughRuns()) {
            return null;
        }

        return round($count / $this->runs, 2);
    }
}
