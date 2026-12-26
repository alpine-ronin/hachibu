<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Domain;

use AlpineRonin\Hachibu\Domain\Classifier;
use AlpineRonin\Hachibu\Domain\Intent;
use AlpineRonin\Hachibu\Domain\Level;
use AlpineRonin\Hachibu\Domain\PlanStep;
use AlpineRonin\Hachibu\Domain\Policy;
use AlpineRonin\Hachibu\Domain\Signal;
use AlpineRonin\Hachibu\Domain\Task;
use AlpineRonin\Hachibu\Domain\Tier;
use AlpineRonin\Hachibu\Tests\Fake\InMemoryRepo;
use PHPUnit\Framework\TestCase;

final class ClassifierTest extends TestCase
{
    private const FILES = [
        'README.md',
        'src/Billing/Invoice.php',
        'src/Billing/InvoiceRepository.php',
        'src/Order/OrderService.php',
        'src/Auth/LoginController.php',
        'src/auth/TokenGuard.php',
        'migrations/Version20260101.php',
        'tests/Billing/InvoiceTest.php',
    ];

    private Classifier $classifier;

    protected function setUp(): void
    {
        $this->classifier = new Classifier(Policy::defaults());
    }

    public function testDocsTaskStaysCheap(): void
    {
        $recommendation = $this->classifier->recommend(new Task('fix typo in README.md'), new InMemoryRepo(self::FILES));

        self::assertSame(Level::E1, $recommendation->level);
        self::assertSame(Tier::S, $recommendation->tier);
        self::assertSame(['README.md'], $recommendation->candidates);
    }

    public function testTestedSingleFileBugfixIsLocal(): void
    {
        $recommendation = $this->classifier->recommend(new Task('fix rounding bug in Invoice'), new InMemoryRepo(self::FILES));

        self::assertSame(Level::E2, $recommendation->level);
        self::assertNotContains('no_tests', $this->signalNames($recommendation->signals));
    }

    public function testUntestedHotFileRaisesTheLevel(): void
    {
        $repo = new InMemoryRepo(self::FILES, ['src/Order/OrderService.php' => 12]);
        $recommendation = $this->classifier->recommend(new Task('refactor OrderService'), $repo);

        self::assertContains('no_tests', $this->signalNames($recommendation->signals));
        self::assertContains('hot_file', $this->signalNames($recommendation->signals));
        self::assertSame(Level::E4, $recommendation->level);
    }

    public function testRiskPathRuleSetsAFloor(): void
    {
        $recommendation = $this->classifier->recommend(new Task('fix typo in TokenGuard'), new InMemoryRepo(self::FILES));

        self::assertSame(Level::E4, $recommendation->level);
        self::assertSame(Tier::L, $recommendation->tier);
        self::assertCount(2, $recommendation->appliedRules);
    }

    public function testUnresolvedScopeAddsUncertainty(): void
    {
        $recommendation = $this->classifier->recommend(new Task('investigate the slow nightly import'), new InMemoryRepo(self::FILES));

        self::assertContains('uncertainty', $this->signalNames($recommendation->signals));
        self::assertSame(Level::E4, $recommendation->level);
    }

    public function testUnresolvedTaskWithoutIntentStaysAtE2(): void
    {
        $recommendation = $this->classifier->recommend(new Task('https proxy over http'), new InMemoryRepo(self::FILES));

        self::assertSame(Intent::Unknown, $recommendation->intent);
        self::assertSame(Level::E2, $recommendation->level);
    }

    public function testUnresolvedFeatureReachesE3(): void
    {
        $recommendation = $this->classifier->recommend(new Task('create webhook notification'), new InMemoryRepo(self::FILES));

        self::assertSame(Level::E3, $recommendation->level);
    }

    public function testSymbolMatchesAModuleDirectory(): void
    {
        $files = [
            'config/modules/LogisticsOnSales/services.php',
            'src/LogisticsOnSales/Application/ShipOrder.php',
            'src/LogisticsOnSales/Domain/Shipment.php',
            'src/Billing/Invoice.php',
            'src/Billing/LogisticsOnSalesReport.php',
        ];
        $recommendation = $this->classifier->recommend(new Task('apply ADR-13 on LogisticsOnSales'), new InMemoryRepo($files));

        self::assertSame(array_slice($files, 0, 3), $recommendation->candidates);
        self::assertNotContains('uncertainty', $this->signalNames($recommendation->signals));
    }

    public function testFileNameMatchesSurviveTheCandidateCap(): void
    {
        $files = array_map(static fn (int $i): string => sprintf('src/Catalog/Product%02d.php', $i), range(1, 60));
        $files[] = 'src/Billing/Invoice.php';
        $recommendation = $this->classifier->recommend(new Task('show Catalog prices on the Invoice'), new InMemoryRepo($files));

        self::assertContains('src/Billing/Invoice.php', $recommendation->candidates);
        self::assertCount(50, $recommendation->candidates);
    }

    public function testSentenceInitialWordIsNotASymbol(): void
    {
        $files = ['src/SalesOrder/Domain/Update/UpdateQuotation.php', 'src/Billing/Invoice.php'];
        $recommendation = $this->classifier->recommend(new Task('Update libs'), new InMemoryRepo($files));

        self::assertSame([], $recommendation->candidates);
        self::assertContains('uncertainty', $this->signalNames($recommendation->signals));
    }

    public function testScopeCountsDirectoriesThreeLevelsDeep(): void
    {
        $files = [
            'src/SalesOrder/EstimateQuotation/EstimateHandler.php',
            'src/SalesOrder/CustomerOrder/CustomerOrderHandler.php',
            'tests/SalesOrder/EstimateHandlerTest.php',
            'tests/SalesOrder/CustomerOrderHandlerTest.php',
        ];
        $recommendation = $this->classifier->recommend(new Task('refactor EstimateHandler and CustomerOrderHandler'), new InMemoryRepo($files));

        $scope = array_values(array_filter($recommendation->signals, static fn (Signal $signal): bool => $signal->name === 'scope'))[0];
        self::assertSame(10, $scope->weight);
    }

    public function testWorksOutsideAGitRepository(): void
    {
        $recommendation = $this->classifier->recommend(new Task('implement CSV export'), new InMemoryRepo(repository: false));

        self::assertSame(Level::E3, $recommendation->level);
        self::assertSame([], $recommendation->candidates);
    }

    public function testScoreIsClamped(): void
    {
        $policy = Policy::fromArray(['base' => 95, 'weights' => ['uncertainty' => 50]]);
        $recommendation = (new Classifier($policy))->recommend(new Task('investigate everything'), new InMemoryRepo(repository: false));

        self::assertSame(100, $recommendation->score);
    }

    /**
     * @param list<Signal> $signals
     * @return list<string>
     */
    private function signalNames(array $signals): array
    {
        return array_map(static fn (Signal $signal): string => $signal->name, $signals);
    }

    public function testAPlanStepTakesItsIntentFromTitleAndGoalAndItsScopeFromTheBody(): void
    {
        $step = new PlanStep(
            3,
            'Refactor the billing',
            'split the class',
            "- Goal: split the class\n- Scope: `Invoice.php`, README.md documentation\n- Done when: tests pass, bug fixed",
            true,
        );

        $recommendation = $this->classifier->recommend(new Task('next', $step), new InMemoryRepo(self::FILES));

        self::assertSame(Intent::Refactor, $recommendation->intent);
        self::assertSame(['README.md', 'src/Billing/Invoice.php'], $recommendation->candidates);
        self::assertSame([], $recommendation->appliedRules);
        self::assertSame(['number' => 3, 'title' => 'Refactor the billing'], $recommendation->toArray()['plan_step']);
    }

    public function testAnOrdinaryTaskHasNoPlanStep(): void
    {
        $recommendation = $this->classifier->recommend(new Task('fix rounding bug'), new InMemoryRepo(self::FILES));

        self::assertNull($recommendation->toArray()['plan_step']);
    }

    public function testThePartsOfAKnownPathAreNotSymbols(): void
    {
        $files = ['src/Domain/Task.php', 'src/Domain/Level.php', 'tests/Domain/LevelTest.php', 'src/Billing/Invoice.php'];
        $cases = [
            'fix src/Domain/Task.php' => ['src/Domain/Task.php'],
            'fix `src/Domain/Task.php` and `src/Domain/Level.php`' => ['src/Domain/Level.php', 'src/Domain/Task.php'],
            'fix src/Domain/Task.php used by Billing' => ['src/Billing/Invoice.php', 'src/Domain/Task.php'],
            'clean the src/Domain directory' => ['src/Domain/Level.php', 'src/Domain/Task.php'],
        ];

        foreach ($cases as $text => $expected) {
            self::assertSame($expected, $this->classifier->recommend(new Task($text), new InMemoryRepo($files))->candidates, $text);
        }
    }

    public function testThePartsOfAnUnknownPathAreStillSymbols(): void
    {
        $files = ['src/Domain/Task.php', 'src/Billing/Invoice.php'];

        $newFile = $this->classifier->recommend(new Task('add src/Domain/Plan.php'), new InMemoryRepo($files));
        $eitherOr = $this->classifier->recommend(new Task('check the Task/Invoice link'), new InMemoryRepo($files));

        self::assertSame(['src/Domain/Task.php'], $newFile->candidates);
        self::assertSame(['src/Billing/Invoice.php', 'src/Domain/Task.php'], $eitherOr->candidates);
    }
}
