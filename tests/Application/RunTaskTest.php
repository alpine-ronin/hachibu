<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Application;

use AlpineRonin\Hachibu\Application\Port\LaunchRequest;
use AlpineRonin\Hachibu\Application\RunTask;
use AlpineRonin\Hachibu\Domain\Classifier;
use AlpineRonin\Hachibu\Domain\Level;
use AlpineRonin\Hachibu\Domain\PlanStep;
use AlpineRonin\Hachibu\Domain\Policy;
use AlpineRonin\Hachibu\Domain\Task;
use AlpineRonin\Hachibu\Domain\Usage;
use AlpineRonin\Hachibu\Tests\Fake\FakeAgent;
use AlpineRonin\Hachibu\Tests\Fake\FakeRunner;
use AlpineRonin\Hachibu\Tests\Fake\InMemoryRepo;
use AlpineRonin\Hachibu\Tests\Fake\InMemoryRunLog;
use PHPUnit\Framework\TestCase;

final class RunTaskTest extends TestCase
{
    private const FILES = ['README.md', 'src/Order/OrderService.php'];

    public function testShadowModeLaunchesAtAgentDefaultAndLogsBaseline(): void
    {
        $log = new InMemoryRunLog();
        $agent = new FakeAgent(new Usage(1000, 200));
        $useCase = $this->useCase(Policy::defaults(), $log);

        $plan = $useCase->plan(new Task('fix typo in README.md'), $agent);
        $record = $useCase->execute($plan, $agent);

        self::assertNull($agent->launches[0]->nativeLevel);
        self::assertNull($agent->launches[0]->nativeModel);
        self::assertSame(['HACHIBU_RUN' => '1'], $agent->launches[0]->env);
        self::assertSame('shadow', $record['mode']);
        self::assertSame('E1', $record['recommended']);
        self::assertNull($record['applied']);
        self::assertSame('E4', $record['effective']);
        self::assertSame(1200, $record['usage']['total']);
        self::assertCount(1, $log->entries());
    }

    public function testApplyModeUsesNativeLevelAndModel(): void
    {
        $agent = new FakeAgent();
        $useCase = $this->useCase(Policy::fromArray(['mode' => 'apply']), new InMemoryRunLog());

        $record = $useCase->execute($useCase->plan(new Task('fix typo in README.md'), $agent), $agent);

        self::assertSame('e1', $agent->launches[0]->nativeLevel);
        self::assertSame('small-model', $agent->launches[0]->nativeModel);
        self::assertSame('E1', $record['applied']);
        self::assertSame([20, 40, 60, 80], $record['thresholds']);
        self::assertNull($record['usage']);
    }

    public function testOverrideWinsOverShadowMode(): void
    {
        $agent = new FakeAgent();
        $useCase = $this->useCase(Policy::defaults(), new InMemoryRunLog());

        $plan = $useCase->plan(new Task('fix typo in README.md'), $agent, Level::E3);

        self::assertTrue($plan->override);
        self::assertSame('e3', $plan->nativeLevel);
        self::assertNull($plan->nativeModel);
    }

    public function testTestCommandResultIsRecorded(): void
    {
        $runner = new FakeRunner(shellExitCode: 1);
        $agent = new FakeAgent();
        $useCase = $this->useCase(Policy::fromArray(['test_command' => 'composer test']), new InMemoryRunLog(), $runner);

        $record = $useCase->execute($useCase->plan(new Task('refactor OrderService'), $agent), $agent);

        self::assertSame('fail', $record['tests']);
        self::assertSame(['composer test'], $runner->shellCalls);
    }

    public function testRerunAtHigherLevelMarksEscalation(): void
    {
        $log = new InMemoryRunLog();
        $agent = new FakeAgent();
        $useCase = $this->useCase(Policy::fromArray(['mode' => 'apply']), $log);
        $task = new Task('fix typo in README.md');

        $first = $useCase->execute($useCase->plan($task, $agent), $agent);
        $second = $useCase->execute($useCase->plan($task, $agent, Level::E3), $agent);
        $third = $useCase->execute($useCase->plan($task, $agent, Level::E2), $agent);

        self::assertNull($first['escalates']);
        self::assertSame($first['id'], $second['escalates']);
        self::assertNull($third['escalates']);
    }

    public function testTwoPlanStepsRunAsNextAreTwoTasksAndTheAgentStillReceivesNext(): void
    {
        $agent = new FakeAgent();
        $useCase = $this->useCase(Policy::fromArray(['mode' => 'apply']), new InMemoryRunLog());
        $one = new Task('next', new PlanStep(1, 'Fix typo', '', 'in README.md', true));
        $two = new Task('next', new PlanStep(2, 'Refactor', '', 'in OrderService', true));

        $first = $useCase->execute($useCase->plan($one, $agent), $agent);
        $second = $useCase->execute($useCase->plan($two, $agent, Level::E5), $agent);
        $rerun = $useCase->execute($useCase->plan($one, $agent, Level::E5), $agent);

        self::assertSame(['next', 'next', 'next'], array_map(static fn (LaunchRequest $launch): string => $launch->prompt, $agent->launches));
        self::assertNotSame($first['task_hash'], $second['task_hash']);
        self::assertNull($second['escalates']);
        self::assertSame($first['id'], $rerun['escalates']);
    }

    private function useCase(Policy $policy, InMemoryRunLog $log, ?FakeRunner $runner = null): RunTask
    {
        return new RunTask($policy, new Classifier($policy), new InMemoryRepo(self::FILES), $log, $runner ?? new FakeRunner());
    }
}
