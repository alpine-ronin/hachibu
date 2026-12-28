<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application;

use AlpineRonin\Hachibu\Application\Port\AgentAdapter;
use AlpineRonin\Hachibu\Application\Port\RunLog;
use AlpineRonin\Hachibu\Domain\Level;
use AlpineRonin\Hachibu\Domain\Policy;
use AlpineRonin\Hachibu\Domain\Port\RepoContext;

/**
 * Read-only checks that tell whether hachibu can work in a repository, once its config has loaded.
 */
final readonly class Diagnose
{
    /**
     * @param list<AgentAdapter> $agents
     * @param string $logPath the run log, relative to the repository root
     */
    public function __construct(
        private Policy $policy,
        private array $agents,
        private RepoContext $repo,
        private RunLog $log,
        private BuildOutcomes $outcomes,
        private string $logPath,
    ) {
    }

    /**
     * @return list<Check>
     */
    public function run(): array
    {
        $checks = [];

        foreach ($this->agents as $agent) {
            $checks[] = $this->checkAgent($agent);
        }

        $checks[] = $this->checkTestCommand();
        $checks[] = $this->checkLogIgnored();

        return [...$checks, ...$this->checkLog()];
    }

    private function checkAgent(AgentAdapter $agent): Check
    {
        $name = 'agent ' . $agent->name();
        $isDefault = $agent->name() === $this->policy->defaultAgent;

        if ($agent->isAvailable()) {
            return new Check($name, CheckStatus::Ok, $isDefault ? 'installed (default_agent)' : 'installed');
        }

        if ($isDefault) {
            return new Check($name, CheckStatus::Fail, 'not installed, and it is the default_agent: install it or change default_agent.');
        }

        return new Check($name, CheckStatus::Warn, 'not installed.');
    }

    private function checkTestCommand(): Check
    {
        if ($this->policy->testCommand === null) {
            return new Check('test_command', CheckStatus::Warn, 'not set: runs are not tested, so outcomes come from ratings only. Set "test_command" in hachibu.json.');
        }

        return new Check('test_command', CheckStatus::Ok, $this->policy->testCommand);
    }

    private function checkLogIgnored(): Check
    {
        if (!$this->repo->isRepository()) {
            return new Check('git', CheckStatus::Warn, 'not a git repository: scope and churn signals need git.');
        }

        $logDir = dirname($this->logPath) . '/';

        if (!$this->repo->isIgnored($this->logPath)) {
            return new Check('git', CheckStatus::Fail, sprintf('%s is not ignored: the run log holds your prompts. Run "hachibu init" or add /%s to .gitignore.', $logDir, $logDir));
        }

        return new Check('git', CheckStatus::Ok, $logDir . ' is ignored');
    }

    /**
     * @return list<Check>
     */
    private function checkLog(): array
    {
        try {
            $badLines = $this->log->badLines();
        } catch (\RuntimeException $exception) {
            return [new Check('run log', CheckStatus::Fail, $exception->getMessage())];
        }

        $runs = $this->countRuns();

        if ($badLines > 0) {
            $logCheck = new Check('run log', CheckStatus::Warn, sprintf('%d runs, %d unreadable lines skipped in %s.', $runs, $badLines, $this->logPath));
        } else {
            $logCheck = new Check('run log', CheckStatus::Ok, sprintf('%d runs', $runs));
        }

        return [$logCheck, $this->checkCalibrationData()];
    }

    private function countRuns(): int
    {
        $runs = 0;

        foreach ($this->log->entries() as $entry) {
            if (($entry['type'] ?? null) === 'run') {
                $runs++;
            }
        }

        return $runs;
    }

    private function checkCalibrationData(): Check
    {
        $outcomes = $this->outcomes->buildFromAppliedRuns($this->policy->thresholds);
        $counts = [];

        foreach (Level::cases() as $level) {
            $runs = LevelOutcome::sum($level, $outcomes)->runs;

            if ($runs > 0) {
                $counts[] = sprintf('%s %d/%d', $level->name, $runs, BuildOutcomes::MIN_RUNS);
            }
        }

        if ($counts === []) {
            return new Check('calibrate', CheckStatus::Ok, sprintf('no tested or rated apply-mode runs under the current thresholds yet (%d per level needed).', BuildOutcomes::MIN_RUNS));
        }

        return new Check('calibrate', CheckStatus::Ok, 'tested or rated apply-mode runs under the current thresholds: ' . implode(', ', $counts));
    }
}
