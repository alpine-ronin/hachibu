<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application;

use AlpineRonin\Hachibu\Domain\Level;

final readonly class LevelOutcome
{
    public function __construct(
        public Level $level,
        public int $runs,
        public int $successes,
        public int $failures,
        public int $escalations,
    ) {
    }

    /**
     * @param list<Outcome> $outcomes
     */
    public static function sum(Level $level, array $outcomes): self
    {
        $runs = 0;
        $successes = 0;
        $failures = 0;
        $escalations = 0;

        foreach ($outcomes as $outcome) {
            if ($outcome->level !== $level) {
                continue;
            }

            $runs += $outcome->runs;
            $successes += $outcome->successes;
            $failures += $outcome->failures;
            $escalations += $outcome->escalations;
        }

        return new self($level, $runs, $successes, $failures, $escalations);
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
