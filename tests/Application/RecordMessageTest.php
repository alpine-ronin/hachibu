<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Application;

use AlpineRonin\Hachibu\Application\BuildOutcomes;
use AlpineRonin\Hachibu\Application\BuildReport;
use AlpineRonin\Hachibu\Application\RecordMessage;
use AlpineRonin\Hachibu\Application\RunEntries;
use AlpineRonin\Hachibu\Domain\Classifier;
use AlpineRonin\Hachibu\Domain\Level;
use AlpineRonin\Hachibu\Domain\Policy;
use AlpineRonin\Hachibu\Domain\Recommendation;
use AlpineRonin\Hachibu\Domain\Task;
use AlpineRonin\Hachibu\Domain\Usage;
use AlpineRonin\Hachibu\Tests\Fake\FakeRunner;
use AlpineRonin\Hachibu\Tests\Fake\InMemoryRepo;
use AlpineRonin\Hachibu\Tests\Fake\InMemoryRunLog;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RecordMessageTest extends TestCase
{
    public function testATaskAndItsFollowUpsAreOneRunForReportAndCalibrate(): void
    {
        $log = new InMemoryRunLog();
        $policy = $this->policy('apply');
        $repo = new InMemoryRepo(['README.md'], fingerprints: ['a', 'b', 'b', 'c', 'c']);
        $recorder = new RecordMessage($policy, $repo, $log, new FakeRunner());

        $run = $recorder->start($this->recommendation($policy), 'claude-code', 'low', 's1');
        $recorder->finish($run, new Usage(1, 2, 3, 4, 'model'), 5);
        $recorder->finish($run, new Usage(10, 20, 30, 40, 'model'), 50);

        $entries = RunEntries::read($log);
        self::assertCount(1, $entries);
        self::assertSame(110, $entries[0]['usage']['total']);
        self::assertSame(55, $entries[0]['duration_s']);
        self::assertSame(['E1', 'low', 's1'], [$entries[0]['applied'], $entries[0]['native_effort'], $entries[0]['session_id']]);

        $report = (new BuildReport($log, Level::E4))->build();
        self::assertSame(['runs' => 1, 'measured' => 1, 'tokens' => 110, 'shadow' => 0, 'apply' => 1], $report['totals']);

        $outcomes = (new BuildOutcomes($log))->buildFromAppliedRuns($policy->thresholds);
        self::assertSame([1, 1], [$outcomes[0]->runs, $outcomes[0]->successes]);
    }

    public function testAShadowRunIsCountedAtTheBaseline(): void
    {
        $log = new InMemoryRunLog();
        $policy = $this->policy('shadow');

        (new RecordMessage($policy, new InMemoryRepo(), $log, new FakeRunner()))->start($this->recommendation($policy), 'claude-code', 'low', 's1');

        $run = $log->entries()[0];
        self::assertSame([null, 'E4', null], [$run['applied'], $run['effective'], $run['native_effort']]);
    }

    /**
     * @param list<?string> $fingerprints
     */
    #[DataProvider('workingTrees')]
    public function testTestsRunOnlyWhenFilesChanged(array $fingerprints, int $testRuns, string $result): void
    {
        $runner = new FakeRunner(shellExitCode: 1);
        $policy = $this->policy('apply');
        $recorder = new RecordMessage($policy, new InMemoryRepo(fingerprints: $fingerprints), new InMemoryRunLog(), $runner);

        $run = $recorder->start($this->recommendation($policy), 'claude-code', 'low', 's1');

        self::assertSame($result, $recorder->finish($run, null, 1));
        self::assertCount($testRuns, $runner->shellCalls);
    }

    /**
     * @return iterable<string, array{list<?string>, int, string}>
     */
    public static function workingTrees(): iterable
    {
        yield 'nothing changed' => [['a'], 0, 'none'];
        yield 'files changed' => [['a', 'b'], 1, 'fail'];
        yield 'files changed again during the tests' => [['a', 'b', 'c'], 1, 'none'];
        yield 'no repository' => [[null], 0, 'none'];
    }

    public function testAFixedFollowUpReplacesTheFailedTests(): void
    {
        $log = new InMemoryRunLog([
            ['type' => 'run', 'id' => 'r1', 'tests' => 'none'],
            ['type' => 'tests', 'run' => 'r1', 'tests' => 'fail'],
            ['type' => 'tests', 'run' => 'r1', 'tests' => 'pass'],
        ]);

        self::assertSame('pass', RunEntries::read($log)[0]['tests']);
    }

    public function testAnUnknownRunIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown run "r9".');

        (new RecordMessage($this->policy('apply'), new InMemoryRepo(), new InMemoryRunLog(), new FakeRunner()))->finish('r9', null, 1);
    }

    private function policy(string $mode): Policy
    {
        return Policy::fromArray(['mode' => $mode, 'test_command' => 'composer test']);
    }

    private function recommendation(Policy $policy): Recommendation
    {
        return (new Classifier($policy))->recommend(new Task('fix typo in README.md'), new InMemoryRepo(['README.md']));
    }
}
