<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Console;

use AlpineRonin\Hachibu\Domain\Usage;

final readonly class RecordRequest
{
    private function __construct(
        public string $run,
        public ?Usage $usage,
        public int $durationSeconds,
    ) {
    }

    /**
     * @throws \InvalidArgumentException when the input is not an object with a run, or a field has the wrong type
     */
    public static function fromJson(string $json): self
    {
        $data = JsonRequest::decode($json);
        $run = JsonRequest::optionalString($data, 'run');

        if ($run === null) {
            throw new \InvalidArgumentException('"run" is required.');
        }

        $usage = $data['usage'] ?? null;

        if ($usage !== null && !is_array($usage)) {
            throw new \InvalidArgumentException('"usage" must be an object.');
        }

        $duration = $data['duration_s'] ?? 0;

        if (!is_int($duration) || $duration < 0) {
            throw new \InvalidArgumentException('"duration_s" must be a positive integer.');
        }

        return new self($run, $usage === null ? null : Usage::fromArray($usage), $duration);
    }
}
