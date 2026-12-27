<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application;

use AlpineRonin\Hachibu\Domain\Level;

final readonly class EffortDecision
{
    /**
     * @param ?Level $level null when the message gives no reason to pick one
     */
    public function __construct(
        public ?Level $level,
        public string $reason,
    ) {
    }
}
