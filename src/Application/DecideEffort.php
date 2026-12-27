<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application;

use AlpineRonin\Hachibu\Domain\Classifier;
use AlpineRonin\Hachibu\Domain\Intent;
use AlpineRonin\Hachibu\Domain\Level;
use AlpineRonin\Hachibu\Domain\Port\RepoContext;
use AlpineRonin\Hachibu\Domain\Recommendation;

/**
 * Picks the level of one message inside a running agent session, where most messages only follow up on the task.
 */
final readonly class DecideEffort
{
    public function __construct(
        private ResolveTask $tasks,
        private Classifier $classifier,
        private RepoContext $repo,
    ) {
    }

    /**
     * @param ?Level $previous level of the session's previous message, null when none was picked yet
     *
     * @throws \InvalidArgumentException when the prompt is empty
     */
    public function decide(string $prompt, ?Level $previous): EffortDecision
    {
        $recommendation = $this->classifier->recommend($this->tasks->resolve($prompt), $this->repo);

        if ($this->namesItsTask($recommendation)) {
            return new EffortDecision($recommendation->level, $this->scoredReason($recommendation));
        }

        $isUnknown = $recommendation->intent === Intent::Unknown;

        if ($previous === null) {
            return $isUnknown
                ? new EffortDecision(null, 'nothing to score in this message')
                : new EffortDecision($recommendation->level, $this->scoredReason($recommendation));
        }

        if ($isUnknown || $recommendation->task->isQuestion() || !$recommendation->level->isHigherThan($previous)) {
            return new EffortDecision($previous, 'follow-up, level kept');
        }

        return new EffortDecision($recommendation->level, $this->scoredReason($recommendation));
    }

    private function namesItsTask(Recommendation $recommendation): bool
    {
        return $recommendation->task->step !== null || $recommendation->candidates !== [];
    }

    private function scoredReason(Recommendation $recommendation): string
    {
        return sprintf('score %d, %s', $recommendation->score, $recommendation->level->describe());
    }
}
