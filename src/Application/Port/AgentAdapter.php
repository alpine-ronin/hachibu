<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application\Port;

use AlpineRonin\Hachibu\Domain\Level;
use AlpineRonin\Hachibu\Domain\Tier;

interface AgentAdapter
{
    public function name(): string;

    public function isAvailable(): bool;

    public function nativeLevel(Level $level): ?string;

    public function nativeModel(Tier $tier): ?string;

    public function launch(LaunchRequest $request): LaunchResult;
}
