<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Application;

use AlpineRonin\Hachibu\Application\DecideEffort;
use AlpineRonin\Hachibu\Application\ResolveTask;
use AlpineRonin\Hachibu\Domain\Classifier;
use AlpineRonin\Hachibu\Domain\Level;
use AlpineRonin\Hachibu\Domain\PlanStep;
use AlpineRonin\Hachibu\Domain\Policy;
use AlpineRonin\Hachibu\Tests\Fake\InMemoryPlan;
use AlpineRonin\Hachibu\Tests\Fake\InMemoryRepo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DecideEffortTest extends TestCase
{
    #[DataProvider('messages')]
    public function testLevelOfAMessage(string $prompt, ?Level $previous, ?Level $expected): void
    {
        self::assertSame($expected, $this->decider()->decide($prompt, $previous)->level);
    }

    /**
     * @return iterable<string, array{string, ?Level, ?Level}>
     */
    public static function messages(): iterable
    {
        yield 'a task naming a file is scored' => ['refactor OrderService', null, Level::E3];
        yield 'a new task may lower the level' => ['fix typo in README.md', Level::E4, Level::E1];
        yield 'an answer keeps the level' => ['oui, vas-y', Level::E4, Level::E4];
        yield 'an answer keeps a low level too' => ['oui, vas-y', Level::E1, Level::E1];
        yield 'a follow-up never lowers the level' => ['now add a test', Level::E4, Level::E4];
        yield 'a follow-up may raise the level' => ['migrate everything to the new schema', Level::E1, Level::E3];
        yield 'a short question keeps the level' => ['is it done?', Level::E2, Level::E2];
        yield 'a greeting picks nothing' => ['bonjour', null, null];
        yield 'a first task without a file is scored' => ['migrate everything to the new schema', null, Level::E3];
    }

    public function testAContinueWordScoresTheOpenPlanStep(): void
    {
        $plan = new InMemoryPlan([new PlanStep(1, 'Fix typo in README.md', '', 'README.md', true)]);

        self::assertSame(Level::E1, $this->decider($plan)->decide('next', Level::E4)->level);
    }

    public function testAnEmptyPromptIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->decider()->decide('  ', Level::E2);
    }

    private function decider(InMemoryPlan $plan = new InMemoryPlan()): DecideEffort
    {
        return new DecideEffort(
            new ResolveTask($plan),
            new Classifier(Policy::defaults()),
            new InMemoryRepo(['README.md', 'src/Order/OrderService.php']),
        );
    }
}
