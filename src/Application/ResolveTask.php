<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application;

use AlpineRonin\Hachibu\Domain\PlanStep;
use AlpineRonin\Hachibu\Domain\Port\PlanReader;
use AlpineRonin\Hachibu\Domain\Task;

final readonly class ResolveTask
{
    public function __construct(private PlanReader $plan)
    {
    }

    /**
     * @param ?string $stepNumber the value of --step, null when the option is absent
     *
     * @throws \InvalidArgumentException when the text is empty or the requested step does not exist
     */
    public function resolve(string $text, ?string $stepNumber = null): Task
    {
        $task = new Task($text);

        if ($stepNumber !== null) {
            return new Task($text, $this->requestedStep($stepNumber));
        }

        if (!$task->isContinueWord()) {
            return $task;
        }

        return new Task($text, $this->firstOpenStep());
    }

    private function requestedStep(string $number): PlanStep
    {
        if (preg_match('/^\d+$/D', $number) !== 1) {
            throw new \InvalidArgumentException(sprintf('Option --step needs a step number, got "%s".', $number));
        }

        foreach (array_reverse($this->plan->steps()) as $step) {
            if ($step->number === (int) $number) {
                return $step;
            }
        }

        throw new \InvalidArgumentException(sprintf('No "## Step %s: title" section found in PLAN.md.', $number));
    }

    private function firstOpenStep(): ?PlanStep
    {
        foreach ($this->plan->steps() as $step) {
            if ($step->isOpen) {
                return $step;
            }
        }

        return null;
    }
}
