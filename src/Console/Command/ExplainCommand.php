<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Console\Command;

use AlpineRonin\Hachibu\Console\Command;
use AlpineRonin\Hachibu\Console\Input;
use AlpineRonin\Hachibu\Console\Kernel;
use AlpineRonin\Hachibu\Console\Output;
use AlpineRonin\Hachibu\Console\RecommendationPrinter;

final readonly class ExplainCommand implements Command
{
    public function __construct(private Kernel $kernel)
    {
    }

    public function name(): string
    {
        return 'explain';
    }

    public function summary(): string
    {
        return 'Show the level hachibu would pick for a task, and why, without launching anything';
    }

    public function usage(): string
    {
        return <<<'TXT'
              hachibu explain [--agent=claude-code] [--step=N] [--json] "task"

            Options
              --agent   agent whose native level is shown (default: policy default_agent)
              --step=N  score step N of PLAN.md instead of the task text
              --json    machine-readable output

            "next", "go", "continue" or "suivant" alone is scored as the first open step of PLAN.md.
            TXT;
    }

    /**
     * @return list<string>
     */
    public function valueOptions(): array
    {
        return ['agent', 'step'];
    }

    public function execute(Input $input, Output $output): int
    {
        $task = $this->kernel->resolveTask()->resolve($input->joinedArguments(), $input->option('step'));
        $agent = $this->kernel->adapters()->get($input->option('agent') ?? $this->kernel->policy()->defaultAgent);
        $recommendation = $this->kernel->classifier()->recommend($task, $this->kernel->repo());

        if ($input->has('json')) {
            $output->json([
                ...$recommendation->toArray(),
                'agent' => $agent->name(),
                'native_effort' => $agent->nativeLevel($recommendation->level),
                'native_model' => $agent->nativeModel($recommendation->tier),
            ]);

            return 0;
        }

        (new RecommendationPrinter($output))->print($recommendation, $agent, verbose: true);

        return 0;
    }
}
