<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Domain;

final readonly class Recommendation
{
    /**
     * @param list<Signal> $signals
     * @param list<string> $candidates
     * @param list<string> $appliedRules
     */
    public function __construct(
        public Task $task,
        public Intent $intent,
        public int $score,
        public Level $scoredLevel,
        public Level $level,
        public Tier $tier,
        public array $signals,
        public array $candidates,
        public array $appliedRules,
    ) {
    }

    /**
     * @return list<Signal>
     */
    public function topSignals(int $limit = 3): array
    {
        $signals = array_filter($this->signals, static fn (Signal $signal): bool => $signal->weight !== 0);
        usort($signals, static fn (Signal $a, Signal $b): int => abs($b->weight) <=> abs($a->weight));

        return array_slice($signals, 0, $limit);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $step = $this->task->step;

        return [
            'task_hash' => $this->task->hash(),
            'plan_step' => $step === null ? null : ['number' => $step->number, 'title' => $step->title],
            'intent' => $this->intent->value,
            'score' => $this->score,
            'scored_level' => $this->scoredLevel->name,
            'level' => $this->level->name,
            'tier' => $this->tier->value,
            'signals' => array_map(static fn (Signal $signal): array => $signal->toArray(), $this->signals),
            'candidates' => $this->candidates,
            'rules' => $this->appliedRules,
        ];
    }
}
