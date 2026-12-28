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
use AlpineRonin\Hachibu\Domain\Task;

final readonly class RunTask
{
    /**
     * Set in the agent's environment, so that `hachibu decide` leaves the session alone.
     */
    public const ENV_MARKER = 'HACHIBU_RUN';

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
        $entry = (new NewRun($this->log, $this->policy->thresholds))->entry($plan, $agent->name());
        $startedAt = microtime(true);

        $result = $agent->launch(new LaunchRequest(
            $plan->recommendation->task->text,
            $this->repo->root(),
            $plan->nativeLevel,
            $plan->nativeModel,
            $print,
            [self::ENV_MARKER => '1'],
        ));

        $duration = (int) round(microtime(true) - $startedAt);
        $tests = 'none';

        if ($runTests && $this->policy->testCommand !== null) {
            $tests = $this->runner->shell($this->policy->testCommand, $this->repo->root())->isSuccessful() ? 'pass' : 'fail';
        }

        $record = [
            ...$entry,
            'ts' => date(DATE_ATOM),
            'session_id' => $result->sessionId,
            'exit_code' => $result->exitCode,
            'duration_s' => $duration,
            'usage' => $result->usage?->toArray(),
            'tests' => $tests,
        ];

        $this->log->append($record);

        return $record;
    }
}
