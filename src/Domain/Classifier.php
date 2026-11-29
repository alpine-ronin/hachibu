<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Domain;

use AlpineRonin\Hachibu\Domain\Port\RepoContext;

final readonly class Classifier
{
    private const CHURN_WINDOW_DAYS = 90;
    private const CHURN_SAMPLE = 20;

    private IntentDetector $intents;
    private ScopeResolver $scope;

    public function __construct(private Policy $policy)
    {
        $this->intents = new IntentDetector($policy);
        $this->scope = new ScopeResolver();
    }

    public function recommend(Task $task, RepoContext $repo): Recommendation
    {
        $signals = [];

        ['intent' => $intent, 'keyword' => $keyword] = $this->intents->detect($task);
        $signals[] = new Signal(
            'intent',
            $this->policy->intentWeight($intent),
            $keyword === null ? 'intent unknown' : sprintf('%s intent ("%s")', $intent->value, $keyword),
        );

        $candidates = $this->scope->candidates($task, $repo);

        if (!$repo->isRepository()) {
            $signals[] = new Signal('uncertainty', $this->policy->weight('uncertainty'), 'not a git repository, scope unknown');
        } elseif ($candidates === []) {
            $signals[] = new Signal('uncertainty', $this->policy->weight('uncertainty'), 'no file or symbol from the task found in the repo');
        } else {
            $signals = [...$signals, ...$this->repoSignals($candidates, $repo)];
        }

        $score = max(0, min(100, $this->policy->base + array_sum(array_map(static fn (Signal $signal): int => $signal->weight, $signals))));
        $scoredLevel = Level::fromScore($score, $this->policy->thresholds);

        [$level, $tier, $appliedRules] = $this->applyRules($scoredLevel, $intent, $candidates);

        return new Recommendation($task, $intent, $score, $scoredLevel, $level, $tier, $signals, $candidates, $appliedRules);
    }

    /**
     * @param list<string> $candidates
     * @return list<Signal>
     */
    private function repoSignals(array $candidates, RepoContext $repo): array
    {
        $signals = [];
        $dirs = $this->scope->directories($candidates);
        $scopeWeight = min($this->policy->weight('scope_cap'), $this->policy->weight('scope_per_dir') * count($dirs));
        $signals[] = new Signal(
            'scope',
            $scopeWeight,
            sprintf('%d file%s in %d dir%s', count($candidates), count($candidates) > 1 ? 's' : '', count($dirs), count($dirs) > 1 ? 's' : ''),
        );

        $untested = $this->scope->untested($candidates, $repo->trackedFiles());

        if ($untested !== []) {
            $signals[] = new Signal('no_tests', $this->policy->weight('no_tests'), sprintf('no tests found for %s', basename($untested[0])));
        }

        $counts = $repo->commitCounts(array_slice($candidates, 0, self::CHURN_SAMPLE), self::CHURN_WINDOW_DAYS);
        arsort($counts);
        $hottest = array_key_first($counts);

        if ($hottest !== null && $counts[$hottest] >= $this->policy->weight('hot_file_commits')) {
            $signals[] = new Signal('hot_file', $this->policy->weight('hot_file'), sprintf('hot file %s (%d commits in %dd)', basename((string) $hottest), $counts[$hottest], self::CHURN_WINDOW_DAYS));
        }

        return $signals;
    }

    /**
     * @param list<string> $candidates
     * @return array{0: Level, 1: Tier, 2: list<string>}
     */
    private function applyRules(Level $scored, Intent $intent, array $candidates): array
    {
        $floor = null;
        $cap = null;
        $tierRules = [];
        $applied = [];

        foreach ($this->policy->rules as $rule) {
            if (!$rule->appliesTo($intent, $candidates)) {
                continue;
            }

            $applied[] = $rule->describe();

            if ($rule->minLevel !== null && ($floor === null || $rule->minLevel->isHigherThan($floor))) {
                $floor = $rule->minLevel;
            }

            if ($rule->maxLevel !== null && ($cap === null || $rule->maxLevel->isLowerThan($cap))) {
                $cap = $rule->maxLevel;
            }

            if ($rule->tier !== null) {
                $tierRules[] = $rule;
            }
        }

        $level = $scored;

        if ($cap !== null) {
            $level = $level->atMost($cap);
        }

        if ($floor !== null) {
            $level = $level->atLeast($floor);
        }

        $tier = $level->defaultTier();

        foreach ($tierRules as $rule) {
            if ($rule->maxLevel === null || !$level->isHigherThan($rule->maxLevel)) {
                $tier = $rule->tier ?? $tier;
            }
        }

        return [$level, $tier, $applied];
    }
}
