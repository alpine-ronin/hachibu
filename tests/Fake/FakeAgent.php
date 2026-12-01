<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Fake;

use AlpineRonin\Hachibu\Application\Port\AgentAdapter;
use AlpineRonin\Hachibu\Application\Port\LaunchRequest;
use AlpineRonin\Hachibu\Application\Port\LaunchResult;
use AlpineRonin\Hachibu\Domain\Level;
use AlpineRonin\Hachibu\Domain\Tier;
use AlpineRonin\Hachibu\Domain\Usage;

final class FakeAgent implements AgentAdapter
{
    /**
     * @var list<LaunchRequest>
     */
    public array $launches = [];

    public function __construct(
        private readonly ?Usage $usage = null,
        private readonly string $name = 'fake',
        private readonly bool $isAvailable = true,
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function isAvailable(): bool
    {
        return $this->isAvailable;
    }

    public function nativeLevel(Level $level): ?string
    {
        return strtolower($level->name);
    }

    public function nativeModel(Tier $tier): ?string
    {
        return $tier === Tier::S ? 'small-model' : null;
    }

    public function launch(LaunchRequest $request): LaunchResult
    {
        $this->launches[] = $request;

        return new LaunchResult(0, 'session-1', $this->usage);
    }
}
