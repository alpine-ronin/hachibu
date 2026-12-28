<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application\Port;

final readonly class LaunchRequest
{
    /**
     * @param array<string, string> $env added to the agent's environment
     */
    public function __construct(
        public string $prompt,
        public string $cwd,
        public ?string $nativeLevel,
        public ?string $nativeModel,
        public bool $print = false,
        public array $env = [],
    ) {
    }
}
