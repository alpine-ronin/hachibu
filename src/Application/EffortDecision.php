<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application;

use AlpineRonin\Hachibu\Domain\Level;
use AlpineRonin\Hachibu\Domain\Recommendation;

final readonly class EffortDecision
{
    /**
     * @param ?Level $level null when the message gives no reason to pick one
     * @param ?Recommendation $recommendation null when the message did not choose the level: it follows up on a task
     */
    public function __construct(
        public ?Level $level,
        public string $reason,
        public ?Recommendation $recommendation = null,
    ) {
    }
}
