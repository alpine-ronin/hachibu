<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application;

use AlpineRonin\Hachibu\Application\Port\RunLog;
use AlpineRonin\Hachibu\Domain\Level;
use AlpineRonin\Hachibu\Domain\Recommendation;
use AlpineRonin\Hachibu\Domain\Signal;

/**
 * Builds the log entry of a run from what is known before the agent works.
 */
final readonly class NewRun
{
    private const ESCALATION_WINDOW_SECONDS = 86400;

    /**
     * @param list<int> $thresholds
     */
    public function __construct(
        private RunLog $log,
        private array $thresholds,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function entry(RunPlan $plan, string $agent): array
    {
        $recommendation = $plan->recommendation;

        return [
            'type' => 'run',
            'id' => self::newId(),
            'ts' => date(DATE_ATOM),
            'agent' => $agent,
            'mode' => $plan->mode,
            'task_hash' => $recommendation->task->hash(),
            'intent' => $recommendation->intent->value,
            'score' => $recommendation->score,
            'thresholds' => $this->thresholds,
            'recommended' => $recommendation->level->name,
            'tier' => $recommendation->tier->value,
            'applied' => $plan->applied?->name,
            'effective' => $plan->effective->name,
            'override' => $plan->override,
            'native_effort' => $plan->nativeLevel,
            'native_model' => $plan->nativeModel,
            'signals' => array_map(static fn (Signal $signal): array => ['name' => $signal->name, 'weight' => $signal->weight], $recommendation->signals),
            'rules' => $recommendation->appliedRules,
            'session_id' => null,
            'exit_code' => null,
            'duration_s' => 0,
            'usage' => null,
            'tests' => 'none',
            'escalates' => $this->findEscalatedRun($recommendation, $plan->effective),
        ];
    }

    private function findEscalatedRun(Recommendation $recommendation, Level $effective): ?string
    {
        $hash = $recommendation->task->hash();
        $now = time();
        $previous = null;

        foreach ($this->log->entries() as $entry) {
            if (($entry['type'] ?? null) !== 'run' || ($entry['task_hash'] ?? null) !== $hash) {
                continue;
            }

            $timestamp = strtotime((string) ($entry['ts'] ?? ''));

            if ($timestamp !== false && $now - $timestamp <= self::ESCALATION_WINDOW_SECONDS) {
                $previous = $entry;
            }
        }

        if ($previous === null) {
            return null;
        }

        $previousLevel = Level::fromName((string) ($previous['effective'] ?? 'E5'));

        return $effective->isHigherThan($previousLevel) ? (string) $previous['id'] : null;
    }

    private static function newId(): string
    {
        return 'r_' . base_convert((string) time(), 10, 36) . bin2hex(random_bytes(2));
    }
}
