<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Console;

use AlpineRonin\Hachibu\Application\BuildOutcomes;
use AlpineRonin\Hachibu\Application\BuildReport;
use AlpineRonin\Hachibu\Application\CalibrateThresholds;
use AlpineRonin\Hachibu\Application\DecideEffort;
use AlpineRonin\Hachibu\Application\Diagnose;
use AlpineRonin\Hachibu\Application\RateRun;
use AlpineRonin\Hachibu\Application\RecordMessage;
use AlpineRonin\Hachibu\Application\ResolveTask;
use AlpineRonin\Hachibu\Application\RunTask;
use AlpineRonin\Hachibu\Domain\Classifier;
use AlpineRonin\Hachibu\Domain\Policy;
use AlpineRonin\Hachibu\Infrastructure\Agent\AdapterRegistry;
use AlpineRonin\Hachibu\Infrastructure\Config\PolicyLoader;
use AlpineRonin\Hachibu\Infrastructure\Git\GitRepoContext;
use AlpineRonin\Hachibu\Infrastructure\Log\JsonlRunLog;
use AlpineRonin\Hachibu\Infrastructure\Plan\MarkdownPlanReader;
use AlpineRonin\Hachibu\Infrastructure\Process\ProcRunner;

final class Kernel
{
    public const LOG_DIR = '.hachibu';
    public const LOG_FILE = self::LOG_DIR . '/runs.jsonl';
    public const PLAN_FILE = 'PLAN.md';

    private ?Policy $policy = null;
    private ?GitRepoContext $repo = null;
    private ?JsonlRunLog $log = null;
    private ?AdapterRegistry $adapters = null;
    private readonly ProcRunner $runner;
    private readonly PolicyLoader $loader;

    public function __construct(private readonly string $cwd)
    {
        $this->runner = new ProcRunner();
        $this->loader = new PolicyLoader();
    }

    public function root(): string
    {
        return $this->repo()->root();
    }

    public function repo(): GitRepoContext
    {
        return $this->repo ??= new GitRepoContext($this->runner, $this->cwd);
    }

    public function policy(): Policy
    {
        return $this->policy ??= $this->loader->load($this->root());
    }

    public function isConfigured(): bool
    {
        return is_file($this->root() . '/' . PolicyLoader::FILENAME);
    }

    public function loader(): PolicyLoader
    {
        return $this->loader;
    }

    public function classifier(): Classifier
    {
        return new Classifier($this->policy());
    }

    public function log(): JsonlRunLog
    {
        return $this->log ??= new JsonlRunLog($this->root() . '/' . self::LOG_FILE);
    }

    public function adapters(): AdapterRegistry
    {
        return $this->adapters ??= new AdapterRegistry($this->policy(), $this->runner);
    }

    public function resolveTask(): ResolveTask
    {
        return new ResolveTask(new MarkdownPlanReader($this->root() . '/' . self::PLAN_FILE));
    }

    public function decideEffort(): DecideEffort
    {
        return new DecideEffort($this->resolveTask(), $this->classifier(), $this->repo());
    }

    public function runTask(): RunTask
    {
        return new RunTask($this->policy(), $this->classifier(), $this->repo(), $this->log(), $this->runner);
    }

    public function recordMessage(): RecordMessage
    {
        return new RecordMessage($this->policy(), $this->repo(), $this->log(), $this->runner);
    }

    public function rateRun(): RateRun
    {
        return new RateRun($this->log());
    }

    public function buildReport(): BuildReport
    {
        return new BuildReport($this->log(), $this->policy()->baselineLevel);
    }

    public function calibrateThresholds(): CalibrateThresholds
    {
        return new CalibrateThresholds(new BuildOutcomes($this->log()), $this->policy()->thresholds);
    }

    public function diagnose(): Diagnose
    {
        $agents = array_map(fn (string $name) => $this->adapters()->get($name), $this->adapters()->names());

        return new Diagnose($this->policy(), $agents, $this->repo(), $this->log(), new BuildOutcomes($this->log()), self::LOG_FILE);
    }
}
