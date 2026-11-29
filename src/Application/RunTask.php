<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application;

use AlpineRonin\Hachibu\Application\Port\AgentAdapter;
use AlpineRonin\Hachibu\Application\Port\CommandRunner;
use AlpineRonin\Hachibu\Application\Port\LaunchRequest;
use AlpineRonin\Hachibu\Application\Port\RunLog;
use AlpineRonin\Hachibu\Domain\Classifier;
use AlpineRonin\Hachibu\Domain\Level;
use AlpineRonin\Hachibu\Domain\Policy;
use AlpineRonin\Hachibu\Domain\Port\RepoContext;
use AlpineRonin\Hachibu\Domain\Recommendation;
use AlpineRonin\Hachibu\Domain\Signal;
use AlpineRonin\Hachibu\Domain\Task;

final readonly class RunTask
{
    private const ESCALATION_WINDOW_SECONDS = 86400;

    public function __construct(
        private Policy $policy,
        private Classifier $classifier,
        private RepoContext $repo,
        private RunLog $log,
        private CommandRunner $runner,
    ) {
    }

    public function plan(Task $task, AgentAdapter $agent, ?Level $override = null, ?string $mode = null): RunPlan
    {
        $recommendation = $this->classifier->recommend($task, $this->repo);
        $mode ??= $this->policy->mode;
        $applied = $override ?? ($mode === Policy::MODE_APPLY ? $recommendation->level : null);
        $model = $override === null && $mode === Policy::MODE_APPLY ? $agent->nativeModel($recommendation->tier) : null;

        return new RunPlan(
            $recommendation,
            $mode,
            $applied,
            $applied ?? $this->policy->baselineLevel,
            $applied === null ? null : $agent->nativeLevel($applied),
            $model,
            $override !== null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function execute(RunPlan $plan, AgentAdapter $agent, bool $print = false, bool $runTests = true): array
    {
        $recommendation = $plan->recommendation;
        $escalates = $this->findEscalatedRun($recommendation, $plan->effective);
        $startedAt = microtime(true);

        $result = $agent->launch(new LaunchRequest(
            $recommendation->task->text,
            $this->repo->root(),
            $plan->nativeLevel,
            $plan->nativeModel,
            $print,
        ));

        $duration = (int) round(microtime(true) - $startedAt);
        $tests = 'none';

        if ($runTests && $this->policy->testCommand !== null) {
            $tests = $this->runner->shell($this->policy->testCommand, $this->repo->root())->isSuccessful() ? 'pass' : 'fail';
        }

        $record = [
            'type' => 'run',
            'id' => self::newId(),
            'ts' => date(DATE_ATOM),
            'agent' => $agent->name(),
            'mode' => $plan->mode,
            'task_hash' => $recommendation->task->hash(),
            'intent' => $recommendation->intent->value,
            'score' => $recommendation->score,
            'thresholds' => $this->policy->thresholds,
            'recommended' => $recommendation->level->name,
            'tier' => $recommendation->tier->value,
            'applied' => $plan->applied?->name,
            'effective' => $plan->effective->name,
            'override' => $plan->override,
            'native_effort' => $plan->nativeLevel,
            'native_model' => $plan->nativeModel,
            'signals' => array_map(static fn (Signal $signal): array => ['name' => $signal->name, 'weight' => $signal->weight], $recommendation->signals),
            'rules' => $recommendation->appliedRules,
            'session_id' => $result->sessionId,
            'exit_code' => $result->exitCode,
            'duration_s' => $duration,
            'usage' => $result->usage?->toArray(),
            'tests' => $tests,
            'escalates' => $escalates,
        ];

        $this->log->append($record);

        return $record;
    }

    private function findEscalatedRun(Recommendation $recommendation, Level $effective): ?string
    {
        $hash = $recommendation->task->hash();
        $now = time();
        $previous = null;

        foreach ($this->log->entries() as $entry) {
            if (($entry['type'] ?? null) !== 'run' || ($entry['task_hash'] ?? null) !== $hash) {
                continue;
            }

            $timestamp = strtotime((string) ($entry['ts'] ?? ''));

            if ($timestamp !== false && $now - $timestamp <= self::ESCALATION_WINDOW_SECONDS) {
                $previous = $entry;
            }
        }

        if ($previous === null) {
            return null;
        }

        $previousLevel = Level::fromName((string) ($previous['effective'] ?? 'E5'));

        return $effective->isHigherThan($previousLevel) ? (string) $previous['id'] : null;
    }

    private static function newId(): string
    {
        return 'r_' . base_convert((string) time(), 10, 36) . bin2hex(random_bytes(2));
    }
}
