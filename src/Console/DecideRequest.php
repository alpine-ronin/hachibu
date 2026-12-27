<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Console;

use AlpineRonin\Hachibu\Domain\Level;

final readonly class DecideRequest
{
    private function __construct(
        public string $prompt,
        public ?string $agent,
        public ?Level $previousLevel,
    ) {
    }

    /**
     * @throws \InvalidArgumentException when the input is not an object with a prompt, or a field is not a string
     */
    public static function fromJson(string $json): self
    {
        try {
            $data = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \InvalidArgumentException(sprintf('Expected a JSON object on stdin: %s.', $exception->getMessage()), previous: $exception);
        }

        if (!is_array($data)) {
            throw new \InvalidArgumentException('Expected a JSON object on stdin.');
        }

        $prompt = self::optionalString($data, 'prompt');

        if ($prompt === null) {
            throw new \InvalidArgumentException('"prompt" is required.');
        }

        $previousLevel = self::optionalString($data, 'previous_level');

        return new self(
            $prompt,
            self::optionalString($data, 'agent'),
            $previousLevel === null ? null : Level::fromName($previousLevel),
        );
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function optionalString(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        if ($value !== null && !is_string($value)) {
            throw new \InvalidArgumentException(sprintf('"%s" must be a string.', $key));
        }

        return $value;
    }
}
