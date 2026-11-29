<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Console\Command;

use AlpineRonin\Hachibu\Console\Command;
use AlpineRonin\Hachibu\Console\Input;
use AlpineRonin\Hachibu\Console\Kernel;
use AlpineRonin\Hachibu\Console\Output;
use AlpineRonin\Hachibu\Console\RecommendationPrinter;
use AlpineRonin\Hachibu\Domain\Task;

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
              hachibu explain [--agent=claude-code] [--json] "task"

            Options
              --agent   agent whose native level is shown (default: policy default_agent)
              --json    machine-readable output
            TXT;
    }

    /**
     * @return list<string>
     */
    public function valueOptions(): array
    {
        return ['agent'];
    }

    public function execute(Input $input, Output $output): int
    {
        $task = new Task($input->joinedArguments());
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
