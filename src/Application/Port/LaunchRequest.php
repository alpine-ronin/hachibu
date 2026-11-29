<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application\Port;

final readonly class LaunchRequest
{
    public function __construct(
        public string $prompt,
        public string $cwd,
        public ?string $nativeLevel,
        public ?string $nativeModel,
        public bool $print = false,
    ) {
    }
}
