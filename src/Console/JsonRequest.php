<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Console;

/**
 * Reads the JSON object an agent integration sends on stdin.
 */
final readonly class JsonRequest
{
    /**
     * @return array<array-key, mixed>
     *
     * @throws \InvalidArgumentException when the input is not a JSON object
     */
    public static function decode(string $json): array
    {
        try {
            $data = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \InvalidArgumentException(sprintf('Expected a JSON object on stdin: %s.', $exception->getMessage()), previous: $exception);
        }

        if (!is_array($data)) {
            throw new \InvalidArgumentException('Expected a JSON object on stdin.');
        }

        return $data;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function optionalString(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        if ($value !== null && !is_string($value)) {
            throw new \InvalidArgumentException(sprintf('"%s" must be a string.', $key));
        }

        return $value;
    }
}
