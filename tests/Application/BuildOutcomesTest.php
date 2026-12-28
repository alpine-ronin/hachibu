<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Application;

use AlpineRonin\Hachibu\Application\BuildOutcomes;
use AlpineRonin\Hachibu\Application\Outcome;
use AlpineRonin\Hachibu\Tests\Fake\InMemoryRunLog;
use PHPUnit\Framework\TestCase;

final class BuildOutcomesTest extends TestCase
{
    public function testGroupsRunsByIntentAndEffectiveLevel(): void
    {
        $outcomes = $this->outcomes([
            $this->runEntry('r1', 'bugfix', 'E2'),
            $this->runEntry('r2', 'bugfix', 'E2'),
            $this->runEntry('r3', 'bugfix', 'E3'),
            $this->runEntry('r4', 'docs', 'E1'),
        ]);

        self::assertSame(
            [['docs', 'E1', 1], ['bugfix', 'E2', 2], ['bugfix', 'E3', 1]],
            array_map(static fn (Outcome $outcome): array => [$outcome->intent->value, $outcome->level->name, $outcome->runs], $outcomes),
        );
    }

    public function testPassingTestsCountAsSuccessAndFailingTestsAsFailure(): void
    {
        $outcome = $this->single([
            $this->runEntry('r1', 'bugfix', 'E2', tests: 'pass'),
            $this->runEntry('r2', 'bugfix', 'E2', tests: 'fail'),
        ]);

        self::assertSame([1, 1, 0], [$outcome->successes, $outcome->failures, $outcome->escalations]);
    }

    public function testTooLowRatingIsAFailureEvenWhenTestsPass(): void
    {
        $outcome = $this->single([
            $this->runEntry('r1', 'bugfix', 'E2', tests: 'pass'),
            $this->rating('r1', 'too-low'),
        ]);

        self::assertSame([0, 1], [$outcome->successes, $outcome->failures]);
    }

    public function testOkAndTooHighRatingsCountAsSuccessWithoutTests(): void
    {
        $outcome = $this->single([
            $this->runEntry('r1', 'docs', 'E1'),
            $this->runEntry('r2', 'docs', 'E1'),
            $this->rating('r1', 'ok'),
            $this->rating('r2', 'too-high'),
        ]);

        self::assertSame([2, 0], [$outcome->successes, $outcome->failures]);
    }

    public function testLatestRatingWins(): void
    {
        $outcome = $this->single([
            $this->runEntry('r1', 'docs', 'E1'),
            $this->rating('r1', 'too-low'),
            $this->rating('r1', 'ok'),
        ]);

        self::assertSame([1, 0], [$outcome->successes, $outcome->failures]);
    }

    public function testEscalatedRunCountsAsEscalationNotSuccess(): void
    {
        $escalation = $this->runEntry('r2', 'bugfix', 'E4', tests: 'pass');
        $escalation['escalates'] = 'r1';

        $outcomes = $this->outcomes([$this->runEntry('r1', 'bugfix', 'E2', tests: 'pass'), $escalation]);

        self::assertSame([0, 0, 1], [$outcomes[0]->successes, $outcomes[0]->failures, $outcomes[0]->escalations]);
        self::assertSame([1, 0], [$outcomes[1]->successes, $outcomes[1]->escalations]);
    }

    public function testRunWithoutTestsOrRatingIsNeitherSuccessNorFailure(): void
    {
        $outcome = $this->single([$this->runEntry('r1', 'feature', 'E3')]);

        self::assertSame([1, 0, 0], [$outcome->runs, $outcome->successes, $outcome->failures]);
    }

    public function testRatesNeedTenRuns(): void
    {
        $entries = [];

        for ($i = 1; $i <= 9; $i++) {
            $entries[] = $this->runEntry('r' . $i, 'bugfix', 'E2', tests: $i <= 6 ? 'pass' : 'fail');
        }

        $nine = $this->single($entries);

        self::assertFalse($nine->hasEnoughRuns());
        self::assertSame([null, null, null], [$nine->successRate(), $nine->failureRate(), $nine->escalationRate()]);

        $entries[] = $this->runEntry('r10', 'bugfix', 'E2', tests: 'pass');
        $ten = $this->single($entries);

        self::assertTrue($ten->hasEnoughRuns());
        self::assertSame([0.7, 0.3, 0.0], [$ten->successRate(), $ten->failureRate(), $ten->escalationRate()]);
    }

    public function testSkipsRunsWithUnknownIntentOrLevel(): void
    {
        self::assertSame([], $this->outcomes([
            $this->runEntry('r1', 'poetry', 'E2'),
            $this->runEntry('r2', 'bugfix', 'E9'),
        ]));
    }

    public function testAppliedRunsLeaveOutShadowAndOverriddenRunsButKeepTheirEscalations(): void
    {
        $escalation = $this->runEntry('r4', 'bugfix', 'E4', tests: 'pass', override: true);
        $escalation['escalates'] = 'r1';

        $outcomes = (new BuildOutcomes(new InMemoryRunLog([
            $this->runEntry('r1', 'bugfix', 'E2', tests: 'pass'),
            $this->runEntry('r2', 'bugfix', 'E2', tests: 'pass', mode: 'shadow'),
            $this->runEntry('r3', 'bugfix', 'E2', tests: 'pass', override: true),
            $escalation,
        ])))->buildFromAppliedRuns([20, 40, 60, 80]);

        self::assertCount(1, $outcomes);
        self::assertSame(['E2', 1, 0, 1], [$outcomes[0]->level->name, $outcomes[0]->runs, $outcomes[0]->successes, $outcomes[0]->escalations]);
    }

    public function testAppliedRunsLeaveOutRunsWithoutAnOutcome(): void
    {
        $outcomes = (new BuildOutcomes(new InMemoryRunLog([
            $this->runEntry('untested', 'docs', 'E1'),
            $this->runEntry('tested', 'docs', 'E1', tests: 'pass'),
            $this->runEntry('rated', 'docs', 'E1'),
            $this->runEntry('escalated', 'docs', 'E1'),
            [...$this->runEntry('rerun', 'docs', 'E3'), 'escalates' => 'escalated'],
            $this->rating('rated', 'ok'),
        ])))->buildFromAppliedRuns([20, 40, 60, 80]);

        self::assertCount(1, $outcomes);
        self::assertSame([3, 2, 1], [$outcomes[0]->runs, $outcomes[0]->successes, $outcomes[0]->escalations]);
    }

    public function testAppliedRunsLeaveOutRunsScoredUnderOtherThresholdsOrNone(): void
    {
        $otherThresholds = $this->runEntry('r2', 'bugfix', 'E2', tests: 'pass');
        $otherThresholds['thresholds'] = [25, 40, 60, 80];
        $loggedBefore = $this->runEntry('r3', 'bugfix', 'E2', tests: 'pass');
        unset($loggedBefore['thresholds']);

        $outcomes = (new BuildOutcomes(new InMemoryRunLog([
            $this->runEntry('r1', 'bugfix', 'E2', tests: 'pass'),
            $otherThresholds,
            $loggedBefore,
        ])))->buildFromAppliedRuns([20, 40, 60, 80]);

        self::assertCount(1, $outcomes);
        self::assertSame(1, $outcomes[0]->runs);
    }

    /**
     * @param list<array<string, mixed>> $entries
     * @return list<Outcome>
     */
    private function outcomes(array $entries): array
    {
        return (new BuildOutcomes(new InMemoryRunLog($entries)))->build();
    }

    /**
     * @param list<array<string, mixed>> $entries
     */
    private function single(array $entries): Outcome
    {
        $outcomes = $this->outcomes($entries);

        self::assertCount(1, $outcomes);

        return $outcomes[0];
    }

    /**
     * @return array<string, mixed>
     */
    private function runEntry(string $id, string $intent, string $effective, string $tests = 'none', string $mode = 'apply', bool $override = false): array
    {
        return [
            'type' => 'run',
            'id' => $id,
            'mode' => $mode,
            'override' => $override,
            'intent' => $intent,
            'effective' => $effective,
            'thresholds' => [20, 40, 60, 80],
            'tests' => $tests,
            'escalates' => null,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function rating(string $run, string $rating): array
    {
        return ['type' => 'rating', 'run' => $run, 'rating' => $rating];
    }
}
