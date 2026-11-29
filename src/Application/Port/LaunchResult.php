<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application\Port;

use AlpineRonin\Hachibu\Domain\Usage;

final readonly class LaunchResult
{
    public function __construct(
        public int $exitCode,
        public ?string $sessionId = null,
        public ?Usage $usage = null,
    ) {
    }
}
