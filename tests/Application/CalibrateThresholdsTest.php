<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Application;

use AlpineRonin\Hachibu\Application\BuildOutcomes;
use AlpineRonin\Hachibu\Application\CalibrateThresholds;
use AlpineRonin\Hachibu\Application\Calibration;
use AlpineRonin\Hachibu\Application\ThresholdChange;
use AlpineRonin\Hachibu\Tests\Fake\InMemoryRunLog;
use PHPUnit\Framework\TestCase;

final class CalibrateThresholdsTest extends TestCase
{
    private const THRESHOLDS = [20, 40, 60, 80];

    public function testNoRunsMeansNoDataAndNoChange(): void
    {
        $calibration = $this->calibrate([]);

        self::assertFalse($calibration->hasEnoughData());
        self::assertFalse($calibration->hasChanges());
        self::assertSame(self::THRESHOLDS, $calibration->proposed);
    }

    public function testNineRunsAreNotEnoughEvenIfAllSucceed(): void
    {
        $calibration = $this->calibrate($this->runs('E3', 9, passing: 9));

        self::assertFalse($calibration->hasEnoughData());
        self::assertSame(self::THRESHOLDS, $calibration->proposed);
    }

    public function testLevelThatSucceedsNinetyPercentRaisesTheThresholdUnderIt(): void
    {
        $calibration = $this->calibrate($this->runs('E3', 10, passing: 9));

        self::assertSame([20, 45, 60, 80], $calibration->proposed);
        self::assertSame([['E2/E3', 40, 45, null]], $this->changes($calibration));
    }

    public function testEightyNinePercentSuccessChangesNothing(): void
    {
        $calibration = $this->calibrate($this->runs('E3', 100, passing: 89));

        self::assertTrue($calibration->hasEnoughData());
        self::assertFalse($calibration->hasChanges());
    }

    public function testLevelThatFailsOverThirtyPercentLowersTheThresholdAboveIt(): void
    {
        $calibration = $this->calibrate($this->runs('E2', 10, passing: 6));

        self::assertSame([20, 35, 60, 80], $calibration->proposed);
        self::assertSame([['E2/E3', 40, 35, null]], $this->changes($calibration));
    }

    public function testThirtyPercentFailureIsNotEnough(): void
    {
        self::assertFalse($this->calibrate($this->runs('E2', 10, passing: 7))->hasChanges());
    }

    public function testFrequentEscalationsLowerTheThresholdAboveTheLevel(): void
    {
        $entries = $this->runs('E2', 10, passing: 10);

        foreach (['r1', 'r2', 'r3', 'r4'] as $index => $escalated) {
            $entries[] = $this->runEntry('x' . $index, 'E4', 'pass', override: true, escalates: $escalated);
        }

        self::assertSame([20, 35, 60, 80], $this->calibrate($entries)->proposed);
    }

    public function testShadowRunsDoNotCount(): void
    {
        $entries = [];

        for ($i = 1; $i <= 10; $i++) {
            $entries[] = $this->runEntry('s' . $i, 'E4', 'pass', mode: 'shadow');
        }

        self::assertFalse($this->calibrate($entries)->hasEnoughData());
    }

    public function testLowestAndHighestLevelsHaveNoThresholdToMove(): void
    {
        $calibration = $this->calibrate([...$this->runs('E1', 10, passing: 10, prefix: 'a'), ...$this->runs('E5', 10, passing: 0, prefix: 'b')]);

        self::assertTrue($calibration->hasEnoughData());
        self::assertSame([], $calibration->changes);
        self::assertSame(self::THRESHOLDS, $calibration->proposed);
    }

    public function testOppositePullsOnOneThresholdAreBothSkipped(): void
    {
        $calibration = $this->calibrate([...$this->runs('E2', 10, passing: 5, prefix: 'a'), ...$this->runs('E3', 10, passing: 10, prefix: 'b')]);

        self::assertSame(self::THRESHOLDS, $calibration->proposed);
        self::assertSame(
            [['E2/E3', 40, 35, 'E2 and E3 pull E2/E3 in opposite directions'], ['E2/E3', 40, 45, 'E2 and E3 pull E2/E3 in opposite directions']],
            $this->changes($calibration),
        );
    }

    public function testMoveThatWouldSqueezeALevelUnderOneStepIsSkipped(): void
    {
        $calibration = $this->calibrate($this->runs('E3', 10, passing: 10), [20, 40, 44, 80]);

        self::assertSame([20, 40, 44, 80], $calibration->proposed);
        self::assertSame([['E2/E3', 40, 45, 'it would bring E2/E3 within 5 points of its neighbour']], $this->changes($calibration));
    }

    public function testIndependentLevelsMoveTheirOwnThresholds(): void
    {
        $calibration = $this->calibrate([...$this->runs('E2', 10, passing: 10, prefix: 'a'), ...$this->runs('E4', 10, passing: 5, prefix: 'b')]);

        self::assertSame([25, 40, 60, 75], $calibration->proposed);
    }

    /**
     * @param list<array<string, mixed>> $entries
     * @param list<int> $thresholds
     */
    private function calibrate(array $entries, array $thresholds = self::THRESHOLDS): Calibration
    {
        return (new CalibrateThresholds(new BuildOutcomes(new InMemoryRunLog($entries)), $thresholds))->propose();
    }

    /**
     * @return list<array{string, int, int, ?string}>
     */
    private function changes(Calibration $calibration): array
    {
        return array_map(static fn (ThresholdChange $change): array => [$change->boundary(), $change->from, $change->to, $change->skipped], $calibration->changes);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function runs(string $level, int $count, int $passing, string $prefix = 'r'): array
    {
        $entries = [];

        for ($i = 1; $i <= $count; $i++) {
            $entries[] = $this->runEntry($prefix . $i, $level, $i <= $passing ? 'pass' : 'fail');
        }

        return $entries;
    }

    /**
     * @return array<string, mixed>
     */
    private function runEntry(string $id, string $level, string $tests, string $mode = 'apply', bool $override = false, ?string $escalates = null): array
    {
        return ['type' => 'run', 'id' => $id, 'mode' => $mode, 'override' => $override, 'intent' => 'bugfix', 'effective' => $level, 'tests' => $tests, 'escalates' => $escalates];
    }
}
