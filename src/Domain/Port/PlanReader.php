<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Domain\Port;

use AlpineRonin\Hachibu\Domain\PlanStep;

interface PlanReader
{
    /**
     * @return list<PlanStep> in file order, empty when there is no plan
     */
    public function steps(): array;
}
