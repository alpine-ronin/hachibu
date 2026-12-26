<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Infrastructure;

use AlpineRonin\Hachibu\Domain\PlanStep;
use AlpineRonin\Hachibu\Infrastructure\Plan\MarkdownPlanReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MarkdownPlanReaderTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/hachibu-plan-' . bin2hex(random_bytes(4)) . '.md';
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
    }

    public function testNoFileMeansNoSteps(): void
    {
        self::assertSame([], (new MarkdownPlanReader($this->path))->steps());
    }

    public function testReadsTitleGoalAndBodyWithoutTheHandoff(): void
    {
        $steps = $this->read(<<<'MD'
            # Plan

            ## Environment
            - Goal: not a step

            ## Step 1: Port the importer
            - Goal: read `Importer.php`
              in one pass
            - Done when: tests pass
            - Handoff (merged): done in `Secret.php`
              - more

            ## Notes
            nothing

            ## Step 12: No goal
            - Done when: green
            MD);

        self::assertCount(2, $steps);
        self::assertSame(1, $steps[0]->number);
        self::assertSame('Port the importer', $steps[0]->title);
        self::assertSame('read `Importer.php` in one pass', $steps[0]->goal);
        self::assertSame("- Goal: read `Importer.php`\n  in one pass\n- Done when: tests pass", $steps[0]->body);
        self::assertFalse($steps[0]->isOpen);
        self::assertSame(12, $steps[1]->number);
        self::assertSame('', $steps[1]->goal);
        self::assertSame('- Done when: green', $steps[1]->body);
        self::assertTrue($steps[1]->isOpen);
    }

    #[DataProvider('handoffs')]
    public function testAStepIsOpenUntilItsHandoffIsWritten(string $handoff, bool $isOpen): void
    {
        self::assertSame($isOpen, $this->read("## Step 1: Title\n- Goal: x\n" . $handoff)[0]->isOpen);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function handoffs(): iterable
    {
        yield 'none' => ['', true];
        yield 'only mentioned in the text' => ["  - Handoffs are prose\n- Rules: Handoff last", true];
        yield 'empty' => ['- Handoff:', true];
        yield 'bold and empty' => ['- **Handoff:**', true];
        yield 'template placeholder' => ["- Handoff: <written at the end of the step:\n  done, numbers>", true];
        yield 'not started' => ['- Handoff: not started. Next action: branch from main.', true];
        yield 'done' => ['- Handoff: done', false];
        yield 'in progress' => ['- Handoff (2026-12-24, in progress): spend `$0`', false];
        yield 'text on the next line' => ["- Handoff:\n  - merged", false];
        yield 'not started, then done' => ["- Handoff: not started\n- Handoff (final): done", false];
    }

    public function testStepsInsideACodeBlockAreExamples(): void
    {
        $steps = $this->read("```markdown\n## Step 1: Example\n```\n\n## Step 2: Real\n- Goal: x\n```\n# comment\n## Step 3: Example\n```\n- Done when: y");

        self::assertSame(['Real'], array_map(static fn (PlanStep $step): string => $step->title, $steps));
        self::assertStringContainsString('Done when: y', $steps[0]->body);
    }

    public function testWindowsLineEndings(): void
    {
        $step = $this->read("## Step 1: Title\r\n- Goal: x\r\n- Handoff: done\r\n")[0];

        self::assertSame('Title', $step->title);
        self::assertSame('x', $step->goal);
        self::assertFalse($step->isOpen);
    }

    /**
     * @return list<PlanStep>
     */
    private function read(string $markdown): array
    {
        file_put_contents($this->path, $markdown);

        return (new MarkdownPlanReader($this->path))->steps();
    }
}
