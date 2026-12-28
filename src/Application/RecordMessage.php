<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application;

use AlpineRonin\Hachibu\Application\Port\CommandRunner;
use AlpineRonin\Hachibu\Application\Port\RunLog;
use AlpineRonin\Hachibu\Domain\Policy;
use AlpineRonin\Hachibu\Domain\Port\RepoContext;
use AlpineRonin\Hachibu\Domain\Recommendation;
use AlpineRonin\Hachibu\Domain\Usage;

/**
 * Logs the messages of a running agent session. A run is a task with its follow-ups: the message that chose the level
 * starts it, and every message answered in it adds an entry, so that nothing depends on the session ending cleanly.
 */
final readonly class RecordMessage
{
    public function __construct(
        private Policy $policy,
        private RepoContext $repo,
        private RunLog $log,
        private CommandRunner $runner,
    ) {
    }

    /**
     * @param ?string $nativeLevel the level in the agent's own words
     *
     * @return string the id of the new run
     */
    public function start(Recommendation $recommendation, string $agent, ?string $nativeLevel, string $sessionId): string
    {
        $isApplied = $this->policy->mode === Policy::MODE_APPLY;
        $applied = $isApplied ? $recommendation->level : null;
        $plan = new RunPlan(
            $recommendation,
            $this->policy->mode,
            $applied,
            $applied ?? $this->policy->baselineLevel,
            $isApplied ? $nativeLevel : null,
            null,
            false,
        );
        $entry = [
            ...(new NewRun($this->log, $this->policy->thresholds))->entry($plan, $agent),
            'session_id' => $sessionId,
            'source' => 'decide',
            'tree' => $this->repo->fingerprint(),
        ];
        $this->log->append($entry);

        return $entry['id'];
    }

    /**
     * Adds an answered message to its run, then runs the tests if files changed since the run's last entry.
     *
     * @return 'pass'|'fail'|'none' "none" also when files changed under the tests: their result describes no known state
     *
     * @throws \InvalidArgumentException when the run is not in the log
     */
    public function finish(string $runId, ?Usage $usage, int $durationSeconds): string
    {
        $before = $this->lastFingerprint($runId);
        $tree = $this->repo->fingerprint();
        $this->log->append([
            'type' => 'message',
            'run' => $runId,
            'ts' => date(DATE_ATOM),
            'duration_s' => $durationSeconds,
            'usage' => $usage?->toArray(),
            'tree' => $tree,
        ]);

        if ($this->policy->testCommand === null || $tree === null || $tree === $before) {
            return 'none';
        }

        $isSuccessful = $this->runner->shell($this->policy->testCommand, $this->repo->root())->isSuccessful();

        if ($this->repo->fingerprint() !== $tree) {
            return 'none';
        }

        $tests = $isSuccessful ? 'pass' : 'fail';
        $this->log->append(['type' => 'tests', 'run' => $runId, 'ts' => date(DATE_ATOM), 'tests' => $tests]);

        return $tests;
    }

    private function lastFingerprint(string $runId): ?string
    {
        $isKnown = false;
        $fingerprint = null;

        foreach ($this->log->entries() as $entry) {
            $type = $entry['type'] ?? null;
            $isRun = $type === 'run' && ($entry['id'] ?? null) === $runId;
            $isMessage = $type === 'message' && ($entry['run'] ?? null) === $runId;

            if ($isRun || $isMessage) {
                $isKnown = true;
                $fingerprint = is_string($entry['tree'] ?? null) ? $entry['tree'] : null;
            }
        }

        if (!$isKnown) {
            throw new \InvalidArgumentException(sprintf('Unknown run "%s".', $runId));
        }

        return $fingerprint;
    }
}
