<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Application;

use AlpineRonin\Hachibu\Application\BuildOutcomes;
use AlpineRonin\Hachibu\Application\Check;
use AlpineRonin\Hachibu\Application\CheckStatus;
use AlpineRonin\Hachibu\Application\Diagnose;
use AlpineRonin\Hachibu\Application\Port\AgentAdapter;
use AlpineRonin\Hachibu\Application\Port\RunLog;
use AlpineRonin\Hachibu\Domain\Policy;
use AlpineRonin\Hachibu\Tests\Fake\FakeAgent;
use AlpineRonin\Hachibu\Tests\Fake\InMemoryRepo;
use AlpineRonin\Hachibu\Tests\Fake\InMemoryRunLog;
use PHPUnit\Framework\TestCase;

final class DiagnoseTest extends TestCase
{
    private const LOG = '.hachibu/runs.jsonl';
    private const THRESHOLDS = [20, 40, 60, 80];

    public function testEverythingInPlacePassesEveryCheck(): void
    {
        $checks = $this->diagnose();

        self::assertSame([
            ['agent fake', 'ok', 'installed (default_agent)'],
            ['test_command', 'ok', 'make test'],
            ['git', 'ok', '.hachibu/ is ignored'],
            ['run log', 'ok', '0 runs'],
            ['calibrate', 'ok', 'no tested or rated apply-mode runs under the current thresholds yet (10 per level needed).'],
        ], $this->rows($checks));
    }

    public function testMissingDefaultAgentFails(): void
    {
        $check = $this->find($this->diagnose(agents: [new FakeAgent(isAvailable: false)]), 'agent fake');

        self::assertSame(CheckStatus::Fail, $check->status);
        self::assertStringContainsString('default_agent', $check->message);
    }

    public function testMissingOtherAgentOnlyWarns(): void
    {
        $checks = $this->diagnose(agents: [new FakeAgent(), new FakeAgent(name: 'other', isAvailable: false)]);

        self::assertSame(CheckStatus::Ok, $this->find($checks, 'agent fake')->status);
        self::assertSame(CheckStatus::Warn, $this->find($checks, 'agent other')->status);
    }

    public function testMissingTestCommandWarns(): void
    {
        $check = $this->find($this->diagnose(policy: ['default_agent' => 'fake']), 'test_command');

        self::assertSame(CheckStatus::Warn, $check->status);
    }

    public function testRunLogNotIgnoredByGitFails(): void
    {
        $check = $this->find($this->diagnose(repo: new InMemoryRepo()), 'git');

        self::assertSame(CheckStatus::Fail, $check->status);
        self::assertStringContainsString('/.hachibu/ to .gitignore', $check->message);
    }

    public function testOutsideGitWarns(): void
    {
        $check = $this->find($this->diagnose(repo: new InMemoryRepo(repository: false)), 'git');

        self::assertSame(CheckStatus::Warn, $check->status);
    }

    public function testBadLinesWarnAndRunsAreCounted(): void
    {
        $log = new InMemoryRunLog([['type' => 'run', 'id' => 'a'], ['type' => 'rating', 'run' => 'a', 'rating' => 'ok']], badLines: 2);

        $check = $this->find($this->diagnose(log: $log), 'run log');

        self::assertSame([CheckStatus::Warn, '1 runs, 2 unreadable lines skipped in .hachibu/runs.jsonl.'], [$check->status, $check->message]);
    }

    public function testUnreadableLogFailsAndSkipsTheCalibrateCheck(): void
    {
        $log = new class () implements RunLog {
            public function append(array $entry): void
            {
            }

            public function entries(): array
            {
                return [];
            }

            public function badLines(): int
            {
                throw new \RuntimeException('Could not read ".hachibu/runs.jsonl".');
            }
        };

        $checks = $this->diagnose(log: $log);

        self::assertSame(['run log', 'fail', 'Could not read ".hachibu/runs.jsonl".'], $this->rows($checks)[3]);
        self::assertCount(4, $checks);
    }

    public function testCalibrateCountsOnlyAppliedRunsUnderTheCurrentThresholds(): void
    {
        $log = new InMemoryRunLog([
            $this->runEntry('a', 'E2', 'apply', self::THRESHOLDS),
            $this->runEntry('b', 'E2', 'apply', self::THRESHOLDS),
            $this->runEntry('c', 'E3', 'apply', self::THRESHOLDS),
            $this->runEntry('d', 'E3', 'shadow', self::THRESHOLDS),
            $this->runEntry('e', 'E4', 'apply', [25, 40, 60, 80]),
        ]);

        $check = $this->find($this->diagnose(log: $log), 'calibrate');

        self::assertSame('tested or rated apply-mode runs under the current thresholds: E2 2/10, E3 1/10', $check->message);
    }

    /**
     * @param array<string, mixed> $policy
     * @param list<AgentAdapter>|null $agents
     * @return list<Check>
     */
    private function diagnose(
        array $policy = ['default_agent' => 'fake', 'test_command' => 'make test'],
        ?array $agents = null,
        ?InMemoryRepo $repo = null,
        ?RunLog $log = null,
    ): array {
        $log ??= new InMemoryRunLog();

        return (new Diagnose(
            Policy::fromArray($policy),
            $agents ?? [new FakeAgent()],
            $repo ?? new InMemoryRepo(ignored: [self::LOG]),
            $log,
            new BuildOutcomes($log),
            self::LOG,
        ))->run();
    }

    /**
     * @param list<Check> $checks
     */
    private function find(array $checks, string $name): Check
    {
        foreach ($checks as $check) {
            if ($check->name === $name) {
                return $check;
            }
        }

        self::fail(sprintf('No "%s" check.', $name));
    }

    /**
     * @param list<Check> $checks
     * @return list<array{string, string, string}>
     */
    private function rows(array $checks): array
    {
        return array_map(static fn (Check $check): array => [$check->name, $check->status->value, $check->message], $checks);
    }

    /**
     * @param list<int> $thresholds
     * @return array<string, mixed>
     */
    private function runEntry(string $id, string $level, string $mode, array $thresholds): array
    {
        return ['type' => 'run', 'tests' => 'pass', 'id' => $id, 'intent' => 'bugfix', 'effective' => $level, 'mode' => $mode, 'override' => false, 'thresholds' => $thresholds];
    }
}
