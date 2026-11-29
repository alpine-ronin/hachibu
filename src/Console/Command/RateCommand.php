<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Console\Command;

use AlpineRonin\Hachibu\Application\RateRun;
use AlpineRonin\Hachibu\Console\Command;
use AlpineRonin\Hachibu\Console\Input;
use AlpineRonin\Hachibu\Console\Kernel;
use AlpineRonin\Hachibu\Console\Output;

final readonly class RateCommand implements Command
{
    public function __construct(private Kernel $kernel)
    {
    }

    public function name(): string
    {
        return 'rate';
    }

    public function summary(): string
    {
        return 'Tell hachibu whether a run\'s level was too low, ok or too high';
    }

    public function usage(): string
    {
        return '  hachibu rate <run-id|last> ' . implode('|', RateRun::RATINGS);
    }

    /**
     * @return list<string>
     */
    public function valueOptions(): array
    {
        return [];
    }

    public function execute(Input $input, Output $output): int
    {
        $runId = $input->argument(0);
        $rating = $input->argument(1);

        if ($runId === null || $rating === null) {
            throw new \InvalidArgumentException('Usage: hachibu rate <run-id|last> ' . implode('|', RateRun::RATINGS));
        }

        $rated = $this->kernel->rateRun()->rate($runId, $rating);
        $output->writeln(sprintf('Rated %s as %s.', $rated, $rating));

        return 0;
    }
}
