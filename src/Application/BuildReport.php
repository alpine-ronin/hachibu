<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application;

use AlpineRonin\Hachibu\Application\Port\RunLog;
use AlpineRonin\Hachibu\Domain\Level;

final readonly class BuildReport
{
    public const MIN_SAMPLE = 3;

    public function __construct(
        private RunLog $log,
        private Level $baseline,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(?int $sinceTimestamp = null): array
    {
        $runs = [];
        $ratings = [];
        $escalated = [];

        foreach (RunEntries::read($this->log) as $entry) {
            $type = $entry['type'] ?? null;

            if ($type === 'rating') {
                $ratings[(string) $entry['run']] = (string) $entry['rating'];
                continue;
            }

            if ($type !== 'run') {
                continue;
            }

            if (isset($entry['escalates']) && is_string($entry['escalates'])) {
                $escalated[$entry['escalates']] = true;
            }

            $timestamp = strtotime((string) ($entry['ts'] ?? ''));

            if ($sinceTimestamp !== null && ($timestamp === false || $timestamp < $sinceTimestamp)) {
                continue;
            }

            $runs[] = $entry;
        }

        return [
            'baseline' => $this->baseline->name,
            'totals' => $this->totals($runs),
            'levels' => $this->byLevel($runs, $escalated),
            'shadow' => $this->shadowInsight($runs),
            'savings' => $this->savings($runs),
            'ratings' => array_count_values(array_values(array_intersect_key($ratings, array_flip(array_map(static fn (array $run): string => (string) $run['id'], $runs))))),
        ];
    }

    /**
     * @param list<array<string, mixed>> $runs
     * @return array<string, int>
     */
    private function totals(array $runs): array
    {
        $measured = array_filter($runs, static fn (array $run): bool => is_array($run['usage'] ?? null));

        return [
            'runs' => count($runs),
            'measured' => count($measured),
            'tokens' => array_sum(array_map(static fn (array $run): int => (int) $run['usage']['total'], $measured)),
            'shadow' => count(array_filter($runs, static fn (array $run): bool => ($run['mode'] ?? null) === 'shadow')),
            'apply' => count(array_filter($runs, static fn (array $run): bool => ($run['mode'] ?? null) === 'apply')),
        ];
    }

    /**
     * @param list<array<string, mixed>> $runs
     * @param array<string, bool> $escalated
     * @return list<array<string, mixed>>
     */
    private function byLevel(array $runs, array $escalated): array
    {
        $rows = [];

        foreach (Level::cases() as $level) {
            $group = array_values(array_filter($runs, static fn (array $run): bool => ($run['effective'] ?? null) === $level->name));

            if ($group === []) {
                continue;
            }

            $tested = array_filter($group, static fn (array $run): bool => in_array($run['tests'] ?? 'none', ['pass', 'fail'], true));
            $passed = array_filter($tested, static fn (array $run): bool => $run['tests'] === 'pass');

            $rows[] = [
                'level' => $level->name,
                'runs' => count($group),
                'avg_tokens' => self::averageTokens($group),
                'test_pass_rate' => $tested === [] ? null : round(count($passed) / count($tested), 2),
                'escalated' => count(array_filter($group, static fn (array $run): bool => isset($escalated[(string) $run['id']]))),
            ];
        }

        return $rows;
    }

    /**
     * @param list<array<string, mixed>> $runs
     * @return array<string, mixed>
     */
    private function shadowInsight(array $runs): array
    {
        $shadow = array_values(array_filter($runs, static fn (array $run): bool => ($run['mode'] ?? null) === 'shadow' && !($run['override'] ?? false)));
        $baseline = $this->baseline;
        $lower = array_values(array_filter($shadow, static fn (array $run): bool => Level::fromName((string) $run['recommended'])->isLowerThan($baseline)));

        $distribution = [];

        foreach (Level::cases() as $level) {
            $count = count(array_filter($shadow, static fn (array $run): bool => $run['recommended'] === $level->name));

            if ($count > 0) {
                $distribution[$level->name] = $count;
            }
        }

        return [
            'runs' => count($shadow),
            'below_baseline' => count($lower),
            'below_baseline_share' => $shadow === [] ? null : round(count($lower) / count($shadow), 2),
            'below_baseline_tokens' => array_sum(array_map(static fn (array $run): int => (int) ($run['usage']['total'] ?? 0), $lower)),
            'distribution' => $distribution,
        ];
    }

    /**
     * @param list<array<string, mixed>> $runs
     * @return array<string, mixed>
     */
    private function savings(array $runs): array
    {
        $baselineName = $this->baseline->name;
        $baselineRuns = array_values(array_filter($runs, static fn (array $run): bool => ($run['effective'] ?? null) === $baselineName && is_array($run['usage'] ?? null)));
        $appliedRuns = array_values(array_filter($runs, static fn (array $run): bool => ($run['mode'] ?? null) === 'apply' && ($run['effective'] ?? null) !== $baselineName && is_array($run['usage'] ?? null)));

        $byIntent = [];
        $saved = 0;
        $comparedRuns = 0;

        $intents = array_unique(array_map(static fn (array $run): string => (string) $run['intent'], $appliedRuns));

        foreach ($intents as $intent) {
            $base = array_values(array_filter($baselineRuns, static fn (array $run): bool => $run['intent'] === $intent));
            $applied = array_values(array_filter($appliedRuns, static fn (array $run): bool => $run['intent'] === $intent));

            if (count($base) < self::MIN_SAMPLE || count($applied) < self::MIN_SAMPLE) {
                continue;
            }

            $baseAvg = (int) self::averageTokens($base);
            $appliedAvg = (int) self::averageTokens($applied);
            $saved += ($baseAvg - $appliedAvg) * count($applied);
            $comparedRuns += count($applied);

            $byIntent[] = [
                'intent' => $intent,
                'baseline_runs' => count($base),
                'baseline_avg' => $baseAvg,
                'applied_runs' => count($applied),
                'applied_avg' => $appliedAvg,
                'delta' => $baseAvg === 0 ? null : round(($appliedAvg - $baseAvg) / $baseAvg, 2),
            ];
        }

        return [
            'min_sample' => self::MIN_SAMPLE,
            'compared_runs' => $comparedRuns,
            'estimated_tokens_saved' => $saved,
            'by_intent' => $byIntent,
        ];
    }

    /**
     * @param list<array<string, mixed>> $runs
     */
    private static function averageTokens(array $runs): ?int
    {
        $measured = array_filter($runs, static fn (array $run): bool => is_array($run['usage'] ?? null));

        if ($measured === []) {
            return null;
        }

        return (int) round(array_sum(array_map(static fn (array $run): int => (int) $run['usage']['total'], $measured)) / count($measured));
    }
}
