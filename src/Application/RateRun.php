<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application;

use AlpineRonin\Hachibu\Application\Port\RunLog;

final readonly class RateRun
{
    public const RATINGS = ['too-low', 'ok', 'too-high'];

    public function __construct(private RunLog $log)
    {
    }

    public function rate(string $runId, string $rating): string
    {
        if (!in_array($rating, self::RATINGS, true)) {
            throw new \InvalidArgumentException(sprintf('Rating must be one of: %s.', implode(', ', self::RATINGS)));
        }

        if ($runId === 'last') {
            $runId = $this->lastRunId() ?? throw new \InvalidArgumentException('No run recorded yet.');
        }

        $exists = false;

        foreach ($this->log->entries() as $entry) {
            if (($entry['type'] ?? null) === 'run' && ($entry['id'] ?? null) === $runId) {
                $exists = true;
                break;
            }
        }

        if (!$exists) {
            throw new \InvalidArgumentException(sprintf('Unknown run "%s".', $runId));
        }

        $this->log->append(['type' => 'rating', 'run' => $runId, 'rating' => $rating, 'ts' => date(DATE_ATOM)]);

        return $runId;
    }

    private function lastRunId(): ?string
    {
        $last = null;

        foreach ($this->log->entries() as $entry) {
            if (($entry['type'] ?? null) === 'run') {
                $last = (string) $entry['id'];
            }
        }

        return $last;
    }
}
