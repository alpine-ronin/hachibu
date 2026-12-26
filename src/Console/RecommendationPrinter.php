<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Console;

use AlpineRonin\Hachibu\Application\Port\AgentAdapter;
use AlpineRonin\Hachibu\Domain\Recommendation;
use AlpineRonin\Hachibu\Domain\Signal;
use AlpineRonin\Hachibu\Domain\Task;

final readonly class RecommendationPrinter
{
    public function __construct(private Output $output)
    {
    }

    public function print(Recommendation $recommendation, AgentAdapter $agent, bool $verbose = false): void
    {
        $native = $agent->nativeLevel($recommendation->level) ?? 'n/a';
        $model = $agent->nativeModel($recommendation->tier);

        $this->output->writeln(sprintf(
            '%s %s %s  %s',
            $this->output->style('bold', 'hachibu'),
            $this->output->style('cyan', $recommendation->level->name),
            $this->output->style('dim', sprintf('(%s: %s%s)', $agent->name(), $native, $model === null ? '' : ', model ' . $model)),
            $this->output->style('dim', sprintf('score %d · tier %s · %s', $recommendation->score, $recommendation->tier->value, $recommendation->level->describe())),
        ));

        $source = $this->describeSource($recommendation->task);

        if ($source !== null) {
            $this->output->writeln('  ' . $this->output->style('dim', $source));
        }

        $signals = $verbose ? $recommendation->signals : $recommendation->topSignals();

        foreach ($signals as $signal) {
            $this->output->writeln('  ' . $this->formatSignal($signal));
        }

        foreach ($recommendation->appliedRules as $rule) {
            $this->output->writeln('  ' . $this->output->style('yellow', 'rule') . ' ' . $rule);
        }

        if ($recommendation->level !== $recommendation->scoredLevel) {
            $this->output->writeln('  ' . $this->output->style('dim', sprintf('score alone gave %s, rules moved it to %s', $recommendation->scoredLevel->name, $recommendation->level->name)));
        }

        if ($verbose && $recommendation->candidates !== []) {
            $shown = array_slice($recommendation->candidates, 0, 8);
            $more = count($recommendation->candidates) - count($shown);
            $this->output->writeln('  ' . $this->output->style('dim', 'scope: ' . implode(', ', $shown) . ($more > 0 ? sprintf(' (+%d)', $more) : '')));
        }
    }

    private function describeSource(Task $task): ?string
    {
        if ($task->step !== null) {
            return sprintf('plan step %d: %s', $task->step->number, $task->step->title);
        }

        if ($task->isContinueWord()) {
            return sprintf('no open step found in PLAN.md, scored the text "%s" itself', $task->text);
        }

        return null;
    }

    private function formatSignal(Signal $signal): string
    {
        $weight = sprintf('%s%d', $signal->weight >= 0 ? '+' : '', $signal->weight);
        $color = $signal->weight > 0 ? 'yellow' : ($signal->weight < 0 ? 'green' : 'dim');

        return sprintf('%s %s', $this->output->style($color, str_pad($weight, 4, ' ', STR_PAD_LEFT)), $signal->reason);
    }
}
