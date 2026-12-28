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
        public ?string $sessionId,
        public ?string $run,
    ) {
    }

    /**
     * @throws \InvalidArgumentException when the input is not an object with a prompt, or a field is not a string
     */
    public static function fromJson(string $json): self
    {
        $data = JsonRequest::decode($json);
        $prompt = JsonRequest::optionalString($data, 'prompt');

        if ($prompt === null) {
            throw new \InvalidArgumentException('"prompt" is required.');
        }

        $previousLevel = JsonRequest::optionalString($data, 'previous_level');

        return new self(
            $prompt,
            JsonRequest::optionalString($data, 'agent'),
            $previousLevel === null ? null : Level::fromName($previousLevel),
            JsonRequest::optionalString($data, 'session_id'),
            JsonRequest::optionalString($data, 'run'),
        );
    }
}
