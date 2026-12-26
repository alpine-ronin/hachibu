<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Application;

use AlpineRonin\Hachibu\Application\ResolveTask;
use AlpineRonin\Hachibu\Domain\PlanStep;
use AlpineRonin\Hachibu\Tests\Fake\InMemoryPlan;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ResolveTaskTest extends TestCase
{
    #[DataProvider('continueWords')]
    public function testAContinueWordStandsForTheFirstOpenStep(string $text): void
    {
        $task = $this->resolver()->resolve($text);

        self::assertSame('Second', $task->step?->title);
        self::assertSame(trim($text), $task->text);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function continueWords(): iterable
    {
        yield 'next' => ['next'];
        yield 'go' => ['go'];
        yield 'continue' => ['continue'];
        yield 'suivant' => ['suivant'];
        yield 'case and spaces' => [' Next '];
    }

    public function testAnyOtherTextIsScoredAsItIs(): void
    {
        foreach (['next step', 'go fix the import', 'next.'] as $text) {
            self::assertNull($this->resolver()->resolve($text)->step, $text);
        }
    }

    public function testAllStepsDoneFallsBackToTheTaskText(): void
    {
        $task = (new ResolveTask(new InMemoryPlan([$this->step(1, 'First', isOpen: false)])))->resolve('next');

        self::assertNull($task->step);
        self::assertTrue($task->isContinueWord());
    }

    public function testNoPlanFallsBackToTheTaskText(): void
    {
        self::assertNull((new ResolveTask(new InMemoryPlan()))->resolve('next')->step);
    }

    public function testAnExplicitStepIsUsedEvenWhenItHasAHandoff(): void
    {
        $task = $this->resolver()->resolve('resume the first step', '1');

        self::assertSame('First', $task->step?->title);
        self::assertSame('resume the first step', $task->text);
    }

    public function testTheLastStepWinsWhenANumberRepeats(): void
    {
        $plan = new InMemoryPlan([$this->step(2, 'Old plan'), $this->step(1, 'Other'), $this->step(2, 'New plan')]);

        self::assertSame('New plan', (new ResolveTask($plan))->resolve('next', '2')->step?->title);
    }

    #[DataProvider('invalidSteps')]
    public function testAnExplicitStepThatCannotBeUsedIsRefused(string $step, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $this->resolver()->resolve('next', $step);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidSteps(): iterable
    {
        yield 'unknown' => ['9', 'No "## Step 9: title" section found in PLAN.md.'];
        yield 'not a number' => ['two', 'Option --step needs a step number, got "two".'];
        yield 'empty' => ['', 'Option --step needs a step number, got "".'];
    }

    private function resolver(): ResolveTask
    {
        return new ResolveTask(new InMemoryPlan([
            $this->step(1, 'First', isOpen: false),
            $this->step(2, 'Second'),
            $this->step(3, 'Third'),
        ]));
    }

    private function step(int $number, string $title, bool $isOpen = true): PlanStep
    {
        return new PlanStep($number, $title, '', '', $isOpen);
    }
}
