<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application;

use AlpineRonin\Hachibu\Domain\Level;

/**
 * Proposes threshold moves from the applied runs' outcomes, one step at a time.
 *
 * A level that succeeds often enough gives its easiest tasks to the level below (the threshold under it rises); a
 * level that fails or escalates too often hands its hardest tasks to the level above (the threshold over it drops).
 */
final readonly class CalibrateThresholds
{
    public const STEP = 5;
    public const SUCCESS_TO_LOWER = 0.9;
    public const FAILURE_TO_RAISE = 0.3;

    /**
     * @param list<int> $thresholds
     */
    public function __construct(private BuildOutcomes $outcomes, private array $thresholds)
    {
    }

    public function propose(): Calibration
    {
        $outcomes = $this->outcomes->buildFromAppliedRuns($this->thresholds);
        $levels = [];
        $candidates = [];

        foreach (Level::cases() as $level) {
            $levelOutcome = LevelOutcome::sum($level, $outcomes);

            if ($levelOutcome->runs === 0) {
                continue;
            }

            $levels[] = $levelOutcome;
            $candidate = $this->candidate($levelOutcome);

            if ($candidate !== null) {
                $candidates[$candidate->index][] = $candidate;
            }
        }

        ksort($candidates);

        return $this->resolve($levels, $candidates);
    }

    private function candidate(LevelOutcome $outcome): ?ThresholdChange
    {
        if (!$outcome->hasEnoughRuns()) {
            return null;
        }

        $level = $outcome->level;
        $failureRate = $outcome->failureRate() ?? 0.0;
        $escalationRate = $outcome->escalationRate() ?? 0.0;
        $successRate = $outcome->successRate() ?? 0.0;

        if (($failureRate > self::FAILURE_TO_RAISE || $escalationRate > self::FAILURE_TO_RAISE) && $level !== Level::E5) {
            $reason = sprintf('%s fails %d%% and escalates %d%% over %d runs', $level->name, $failureRate * 100, $escalationRate * 100, $outcome->runs);

            return $this->move($level->value - 1, -self::STEP, $level, $reason);
        }

        if ($successRate >= self::SUCCESS_TO_LOWER && $level !== Level::E1) {
            $reason = sprintf('%s succeeds %d%% over %d runs', $level->name, $successRate * 100, $outcome->runs);

            return $this->move($level->value - 2, self::STEP, $level, $reason);
        }

        return null;
    }

    private function move(int $index, int $delta, Level $prompting, string $reason): ThresholdChange
    {
        return new ThresholdChange($index, $this->thresholds[$index], $this->thresholds[$index] + $delta, $prompting, $reason);
    }

    /**
     * @param list<LevelOutcome> $levels
     * @param array<int, non-empty-list<ThresholdChange>> $candidates
     */
    private function resolve(array $levels, array $candidates): Calibration
    {
        $proposed = $this->thresholds;
        $changes = [];

        foreach ($candidates as $sameThreshold) {
            if (count($sameThreshold) > 1) {
                foreach ($sameThreshold as $change) {
                    $changes[] = $change->skip(sprintf('%s and %s pull %s in opposite directions', $sameThreshold[0]->prompting->name, $sameThreshold[1]->prompting->name, $change->boundary()));
                }

                continue;
            }

            $change = $sameThreshold[0];

            if (!$this->keepsLevelsApart($proposed, $change)) {
                $changes[] = $change->skip(sprintf('it would bring %s within %d points of its neighbour', $change->boundary(), self::STEP));
                continue;
            }

            $proposed[$change->index] = $change->to;
            $changes[] = $change;
        }

        return new Calibration($this->thresholds, $proposed, $levels, $changes);
    }

    /**
     * @param list<int> $thresholds
     */
    private function keepsLevelsApart(array $thresholds, ThresholdChange $change): bool
    {
        $below = $thresholds[$change->index - 1] ?? null;
        $above = $thresholds[$change->index + 1] ?? null;

        if ($below !== null && $change->to - $below < self::STEP) {
            return false;
        }

        return $above === null || $above - $change->to >= self::STEP;
    }
}
