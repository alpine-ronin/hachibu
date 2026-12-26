<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Fake;

use AlpineRonin\Hachibu\Domain\PlanStep;
use AlpineRonin\Hachibu\Domain\Port\PlanReader;

final readonly class InMemoryPlan implements PlanReader
{
    /**
     * @param list<PlanStep> $steps
     */
    public function __construct(private array $steps = [])
    {
    }

    /**
     * @return list<PlanStep>
     */
    public function steps(): array
    {
        return $this->steps;
    }
}
