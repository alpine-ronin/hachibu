<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Console\Command;

use AlpineRonin\Hachibu\Console\Command;
use AlpineRonin\Hachibu\Console\Input;
use AlpineRonin\Hachibu\Console\Kernel;
use AlpineRonin\Hachibu\Console\Output;
use AlpineRonin\Hachibu\Console\RecommendationPrinter;
use AlpineRonin\Hachibu\Domain\Level;
use AlpineRonin\Hachibu\Domain\Policy;

final readonly class RunCommand implements Command
{
    public const EXIT_AGENT_NOT_FOUND = 3;

    public function __construct(private Kernel $kernel)
    {
    }

    public function name(): string
    {
        return 'run';
    }

    public function summary(): string
    {
        return 'Score a task, launch the agent at the right level and log the outcome';
    }

    public function usage(): string
    {
        return <<<'TXT'
              hachibu run [options] "task"

            Options
              --agent=NAME   agent to launch (default: policy default_agent)
              --level=E1..E5 force a level (logged as an override)
              --step=N       score step N of PLAN.md; the agent still receives the task text
              --apply        apply the recommendation for this run, whatever the policy mode
              --shadow       log the recommendation but launch at the agent default
              --print        non-interactive run (passes --print to the agent)
              --no-test      skip the policy test_command after the run
              --dry-run      show what would be launched, then stop

            "next", "go", "continue" or "suivant" alone is scored as the first open step of PLAN.md.

            Exit code: the agent's own exit code, 3 if the agent is not installed, 4 for an invalid policy.
            TXT;
    }

    /**
     * @return list<string>
     */
    public function valueOptions(): array
    {
        return ['agent', 'level', 'step'];
    }

    public function execute(Input $input, Output $output): int
    {
        $task = $this->kernel->resolveTask()->resolve($input->joinedArguments(), $input->option('step'));
        $policy = $this->kernel->policy();
        $agent = $this->kernel->adapters()->get($input->option('agent') ?? $policy->defaultAgent);
        $override = $input->option('level') !== null ? Level::fromName((string) $input->option('level')) : null;

        $mode = match (true) {
            $input->has('apply') && $input->has('shadow') => throw new \InvalidArgumentException('Use --apply or --shadow, not both.'),
            $input->has('apply') => Policy::MODE_APPLY,
            $input->has('shadow') => Policy::MODE_SHADOW,
            default => null,
        };

        $useCase = $this->kernel->runTask();
        $plan = $useCase->plan($task, $agent, $override, $mode);

        (new RecommendationPrinter($output))->print($plan->recommendation, $agent);

        $launch = match (true) {
            $plan->override => sprintf('override: launching at %s (%s)', $plan->applied?->name, $plan->nativeLevel ?? 'agent default'),
            $plan->applied !== null => sprintf('apply: launching at %s (%s)', $plan->applied->name, $plan->nativeLevel ?? 'agent default'),
            default => sprintf('shadow: launching at agent default, counted as baseline %s', $plan->effective->name),
        };
        $output->writeln('  ' . $output->style('dim', $launch));

        if ($input->has('dry-run')) {
            return 0;
        }

        if (!$agent->isAvailable()) {
            $output->error(sprintf('Agent "%s" is not installed or not on PATH.', $agent->name()));

            return self::EXIT_AGENT_NOT_FOUND;
        }

        $output->writeln();
        $record = $useCase->execute($plan, $agent, $input->has('print'), !$input->has('no-test'));
        $output->writeln();

        $usage = is_array($record['usage']) ? number_format((int) $record['usage']['total']) . ' tokens' : 'tokens unmeasured';
        $output->writeln(sprintf(
            '%s run %s · %s · %ds · tests %s%s',
            $output->style('bold', 'hachibu'),
            $record['id'],
            $usage,
            $record['duration_s'],
            $record['tests'],
            $record['escalates'] !== null ? ' · escalates ' . $record['escalates'] : '',
        ));
        $output->writeln('  ' . $output->style('dim', sprintf('was the level right? hachibu rate %s too-low|ok|too-high', $record['id'])));

        return (int) $record['exit_code'];
    }
}
