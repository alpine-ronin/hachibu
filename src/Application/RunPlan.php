<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application;

use AlpineRonin\Hachibu\Domain\Level;
use AlpineRonin\Hachibu\Domain\Recommendation;

final readonly class RunPlan
{
    public function __construct(
        public Recommendation $recommendation,
        public string $mode,
        public ?Level $applied,
        public Level $effective,
        public ?string $nativeLevel,
        public ?string $nativeModel,
        public bool $override,
    ) {
    }
}
