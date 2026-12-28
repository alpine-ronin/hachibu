<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application;

use AlpineRonin\Hachibu\Application\Port\RunLog;
use AlpineRonin\Hachibu\Domain\Intent;
use AlpineRonin\Hachibu\Domain\Level;
use AlpineRonin\Hachibu\Domain\Policy;

/**
 * Outcomes of the runs in one repository's log, per intent and effective level.
 *
 * A run counts as a success only on positive evidence (tests pass, or rated ok or too-high): a run nobody tested or
 * rated must not make a level look safe to lower.
 */
final readonly class BuildOutcomes
{
    public const MIN_RUNS = 10;

    private const SUCCESS_RATINGS = ['ok', 'too-high'];

    public function __construct(private RunLog $log)
    {
    }

    /**
     * @return list<Outcome>
     */
    public function build(): array
    {
        return $this->buildFrom(static fn (array $run, bool $hasOutcome): bool => true);
    }

    /**
     * Only the runs whose level the given thresholds chose: shadow runs ran at the baseline, overridden runs at the
     * level the user forced, and runs scored under other thresholds (or logged before runs recorded them) would move
     * a threshold again for outcomes it already answered. Escalations still count from any later run, since
     * escalating is usually an override. A run without an outcome (no test result, no rating, not escalated) says
     * nothing about its level, so it is left out too.
     *
     * @param list<int> $thresholds
     * @return list<Outcome>
     */
    public function buildFromAppliedRuns(array $thresholds): array
    {
        return $this->buildFrom(static fn (array $run, bool $hasOutcome): bool => $hasOutcome && self::isAppliedUnder($run, $thresholds));
    }

    /**
     * @param \Closure(array<string, mixed>, bool): bool $isCounted
     * @return list<Outcome>
     */
    private function buildFrom(\Closure $isCounted): array
    {
        $runs = [];
        $ratings = [];
        $escalated = [];

        foreach (RunEntries::read($this->log) as $entry) {
            $type = $entry['type'] ?? null;

            if ($type === 'rating' && is_string($entry['run'] ?? null) && is_string($entry['rating'] ?? null)) {
                $ratings[$entry['run']] = $entry['rating'];
                continue;
            }

            if ($type !== 'run' || !is_string($entry['id'] ?? null)) {
                continue;
            }

            if (is_string($entry['escalates'] ?? null)) {
                $escalated[$entry['escalates']] = true;
            }

            $runs[] = $entry;
        }

        $counted = [];

        foreach ($runs as $run) {
            $isTested = in_array($run['tests'] ?? null, ['pass', 'fail'], true);
            $hasOutcome = $isTested || isset($ratings[$run['id']]) || isset($escalated[$run['id']]);

            if ($isCounted($run, $hasOutcome)) {
                $counted[] = $run;
            }
        }

        return $this->group($counted, $ratings, $escalated);
    }

    /**
     * @param list<array<string, mixed>> $runs
     * @param array<string, string> $ratings
     * @param array<string, true> $escalated
     * @return list<Outcome>
     */
    private function group(array $runs, array $ratings, array $escalated): array
    {
        $counts = [];

        foreach ($runs as $run) {
            $intent = Intent::tryFrom((string) ($run['intent'] ?? ''));
            $effective = $run['effective'] ?? null;
            $level = is_string($effective) ? self::level($effective) : null;

            if ($intent === null || $level === null) {
                continue;
            }

            $id = (string) $run['id'];
            $rating = $ratings[$id] ?? null;
            $tests = $run['tests'] ?? null;
            $isEscalated = isset($escalated[$id]);
            $isFailure = $tests === 'fail' || $rating === 'too-low';
            $hasPositiveEvidence = $tests === 'pass' || in_array($rating, self::SUCCESS_RATINGS, true);

            $key = $intent->value . '/' . $level->name;
            $counts[$key] ??= ['intent' => $intent, 'level' => $level, 'runs' => 0, 'successes' => 0, 'failures' => 0, 'escalations' => 0];
            $counts[$key]['runs']++;

            if ($isFailure) {
                $counts[$key]['failures']++;
            }

            if ($isEscalated) {
                $counts[$key]['escalations']++;
            }

            if (!$isFailure && !$isEscalated && $hasPositiveEvidence) {
                $counts[$key]['successes']++;
            }
        }

        return self::sorted($counts);
    }

    /**
     * @param array<string, array{intent: Intent, level: Level, runs: int, successes: int, failures: int, escalations: int}> $counts
     * @return list<Outcome>
     */
    private static function sorted(array $counts): array
    {
        $outcomes = [];

        foreach (Intent::cases() as $intent) {
            foreach (Level::cases() as $level) {
                $count = $counts[$intent->value . '/' . $level->name] ?? null;

                if ($count === null) {
                    continue;
                }

                $outcomes[] = new Outcome($intent, $level, $count['runs'], $count['successes'], $count['failures'], $count['escalations']);
            }
        }

        return $outcomes;
    }

    /**
     * @param array<string, mixed> $run
     * @param list<int> $thresholds
     */
    private static function isAppliedUnder(array $run, array $thresholds): bool
    {
        $isApplied = ($run['mode'] ?? null) === Policy::MODE_APPLY && ($run['override'] ?? null) === false;

        return $isApplied && ($run['thresholds'] ?? null) === $thresholds;
    }

    private static function level(string $name): ?Level
    {
        foreach (Level::cases() as $level) {
            if ($level->name === $name) {
                return $level;
            }
        }

        return null;
    }
}
