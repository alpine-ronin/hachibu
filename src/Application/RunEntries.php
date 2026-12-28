<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application;

use AlpineRonin\Hachibu\Application\Port\RunLog;
use AlpineRonin\Hachibu\Domain\Usage;

/**
 * The log with each run completed by the messages and test results recorded after it.
 */
final readonly class RunEntries
{
    /**
     * @return list<array<string, mixed>> runs and ratings, in the order of the log
     */
    public static function read(RunLog $log): array
    {
        $entries = [];
        $positions = [];

        foreach ($log->entries() as $entry) {
            $type = $entry['type'] ?? null;

            if ($type !== 'message' && $type !== 'tests') {
                if ($type === 'run' && is_string($entry['id'] ?? null)) {
                    $positions[$entry['id']] = count($entries);
                }

                $entries[] = $entry;
                continue;
            }

            $position = is_string($entry['run'] ?? null) ? $positions[$entry['run']] ?? null : null;

            if ($position === null) {
                continue;
            }

            $entries[$position] = $type === 'tests'
                ? [...$entries[$position], 'tests' => $entry['tests'] ?? 'none']
                : self::withMessage($entries[$position], $entry);
        }

        return $entries;
    }

    /**
     * @param array<string, mixed> $run
     * @param array<string, mixed> $message
     * @return array<string, mixed>
     */
    private static function withMessage(array $run, array $message): array
    {
        $run['duration_s'] = (int) ($run['duration_s'] ?? 0) + (int) ($message['duration_s'] ?? 0);

        if (!is_array($message['usage'] ?? null)) {
            return $run;
        }

        $usage = Usage::fromArray($message['usage']);
        $run['usage'] = is_array($run['usage'] ?? null)
            ? Usage::fromArray($run['usage'])->plus($usage)->toArray()
            : $usage->toArray();

        return $run;
    }
}
