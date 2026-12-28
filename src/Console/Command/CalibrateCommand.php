<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Console\Command;

use AlpineRonin\Hachibu\Application\BuildOutcomes;
use AlpineRonin\Hachibu\Application\CalibrateThresholds;
use AlpineRonin\Hachibu\Application\Calibration;
use AlpineRonin\Hachibu\Application\LevelOutcome;
use AlpineRonin\Hachibu\Application\ThresholdChange;
use AlpineRonin\Hachibu\Console\Command;
use AlpineRonin\Hachibu\Console\Input;
use AlpineRonin\Hachibu\Console\Kernel;
use AlpineRonin\Hachibu\Console\Output;
use AlpineRonin\Hachibu\Infrastructure\Config\PolicyLoader;

final readonly class CalibrateCommand implements Command
{
    public function __construct(private Kernel $kernel)
    {
    }

    public function name(): string
    {
        return 'calibrate';
    }

    public function summary(): string
    {
        return 'Propose threshold moves from applied runs\' outcomes, or write them to hachibu.json';
    }

    public function usage(): string
    {
        return sprintf(
            <<<'TXT'
                  hachibu calibrate [--dry-run|--apply] [--json]

                Options
                  --dry-run  print the proposals (default)
                  --apply    write the proposed thresholds to %s, to review in git
                  --json     machine-readable output

                Only apply-mode runs without --level count. With %d+ runs at a level, a success rate of %d%%+
                raises the threshold under it by %d; a failure or escalation rate over %d%% lowers the one above it.
                TXT,
            PolicyLoader::FILENAME,
            BuildOutcomes::MIN_RUNS,
            CalibrateThresholds::SUCCESS_TO_LOWER * 100,
            CalibrateThresholds::STEP,
            CalibrateThresholds::FAILURE_TO_RAISE * 100,
        );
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
        if ($input->has('apply') && $input->has('dry-run')) {
            throw new \InvalidArgumentException('Use either --dry-run or --apply, not both.');
        }

        $calibration = $this->kernel->calibrateThresholds()->propose();
        $isApplied = $input->has('apply') && $calibration->hasChanges();

        if ($isApplied) {
            $this->kernel->loader()->writeThresholds($this->kernel->root(), $calibration->proposed);
        }

        if ($input->has('json')) {
            $output->json(self::toArray($calibration, $isApplied));

            return 0;
        }

        $this->print($calibration, $isApplied, $output);

        return 0;
    }

    private function print(Calibration $calibration, bool $isApplied, Output $output): void
    {
        if (!$calibration->hasEnoughData()) {
            $output->writeln(sprintf('Not enough data yet: calibrating needs %d+ tested or rated apply-mode runs at one level (without --level), logged under the current thresholds.', BuildOutcomes::MIN_RUNS));

            return;
        }

        $output->table(
            ['Level', 'Runs', 'Success', 'Failure', 'Escalated'],
            array_map(static fn (LevelOutcome $level): array => [
                $level->level->name,
                (string) $level->runs,
                self::percent($level->successRate()),
                self::percent($level->failureRate()),
                self::percent($level->escalationRate()),
            ], $calibration->levels),
        );
        $output->writeln();

        foreach ($calibration->changes as $change) {
            $output->writeln(self::describe($change));
        }

        if (!$calibration->hasChanges()) {
            $output->writeln('No threshold change: thresholds stay ' . self::list($calibration->current) . '.');

            return;
        }

        $summary = sprintf('Thresholds %s -> %s', self::list($calibration->current), self::list($calibration->proposed));
        $output->writeln();
        $output->writeln($isApplied ? $summary . sprintf(', written to %s.', PolicyLoader::FILENAME) : $summary . '. Run with --apply to write them.');
    }

    private static function describe(ThresholdChange $change): string
    {
        $line = sprintf('  %s %d -> %d: %s', $change->boundary(), $change->from, $change->to, $change->reason);

        if ($change->skipped === null) {
            return $line;
        }

        return $line . sprintf(' (skipped: %s)', $change->skipped);
    }

    private static function percent(?float $rate): string
    {
        return $rate === null ? '-' : sprintf('%d%%', round($rate * 100));
    }

    /**
     * @param list<int> $thresholds
     */
    private static function list(array $thresholds): string
    {
        return '[' . implode(', ', $thresholds) . ']';
    }

    /**
     * @return array<string, mixed>
     */
    private static function toArray(Calibration $calibration, bool $isApplied): array
    {
        return [
            'current' => $calibration->current,
            'proposed' => $calibration->proposed,
            'written' => $isApplied,
            'levels' => array_map(static fn (LevelOutcome $level): array => [
                'level' => $level->level->name,
                'runs' => $level->runs,
                'success_rate' => $level->successRate(),
                'failure_rate' => $level->failureRate(),
                'escalation_rate' => $level->escalationRate(),
            ], $calibration->levels),
            'changes' => array_map(static fn (ThresholdChange $change): array => [
                'boundary' => $change->boundary(),
                'from' => $change->from,
                'to' => $change->to,
                'level' => $change->prompting->name,
                'reason' => $change->reason,
                'skipped' => $change->skipped,
            ], $calibration->changes),
        ];
    }
}
