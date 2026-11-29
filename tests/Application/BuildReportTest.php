<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Application;

use AlpineRonin\Hachibu\Application\BuildReport;
use AlpineRonin\Hachibu\Domain\Level;
use AlpineRonin\Hachibu\Tests\Fake\InMemoryRunLog;
use PHPUnit\Framework\TestCase;

final class BuildReportTest extends TestCase
{
    public function testShadowInsightCountsRunsBelowBaseline(): void
    {
        $log = new InMemoryRunLog([
            $this->runEntry('r1', 'shadow', 'E1', null, 'docs', 10000),
            $this->runEntry('r2', 'shadow', 'E2', null, 'bugfix', 30000),
            $this->runEntry('r3', 'shadow', 'E4', null, 'refactor', 90000),
            $this->runEntry('r4', 'shadow', 'E5', null, 'investigate', null),
        ]);

        $report = (new BuildReport($log, Level::E4))->build();

        self::assertSame(4, $report['totals']['runs']);
        self::assertSame(3, $report['totals']['measured']);
        self::assertSame(2, $report['shadow']['below_baseline']);
        self::assertSame(40000, $report['shadow']['below_baseline_tokens']);
        self::assertSame(['E1' => 1, 'E2' => 1, 'E4' => 1, 'E5' => 1], $report['shadow']['distribution']);
    }

    public function testSavingsNeedEnoughSamplesPerIntent(): void
    {
        $entries = [];

        foreach (['a', 'b', 'c'] as $suffix) {
            $entries[] = $this->runEntry('base' . $suffix, 'shadow', 'E2', null, 'bugfix', 100000);
            $entries[] = $this->runEntry('applied' . $suffix, 'apply', 'E2', 'E2', 'bugfix', 40000);
        }

        $entries[] = $this->runEntry('lonely', 'apply', 'E1', 'E1', 'docs', 5000);

        $report = (new BuildReport(new InMemoryRunLog($entries), Level::E4))->build();

        self::assertCount(1, $report['savings']['by_intent']);
        self::assertSame(-0.6, $report['savings']['by_intent'][0]['delta']);
        self::assertSame(180000, $report['savings']['estimated_tokens_saved']);
    }

    public function testEscalationsAndRatingsAreCounted(): void
    {
        $first = $this->runEntry('r1', 'apply', 'E2', 'E2', 'bugfix', 1000);
        $second = $this->runEntry('r2', 'apply', 'E2', 'E4', 'bugfix', 5000);
        $second['escalates'] = 'r1';
        $second['override'] = true;

        $report = (new BuildReport(new InMemoryRunLog([$first, $second, ['type' => 'rating', 'run' => 'r1', 'rating' => 'too-low']]), Level::E4))->build();

        $e2 = array_values(array_filter($report['levels'], static fn (array $row): bool => $row['level'] === 'E2'))[0];

        self::assertSame(1, $e2['escalated']);
        self::assertSame(['too-low' => 1], $report['ratings']);
    }

    /**
     * @return array<string, mixed>
     */
    private function runEntry(string $id, string $mode, string $recommended, ?string $applied, string $intent, ?int $tokens): array
    {
        return [
            'type' => 'run',
            'id' => $id,
            'ts' => date(DATE_ATOM),
            'mode' => $mode,
            'intent' => $intent,
            'recommended' => $recommended,
            'applied' => $applied,
            'effective' => $applied ?? 'E4',
            'override' => false,
            'usage' => $tokens === null ? null : ['total' => $tokens],
            'tests' => 'pass',
            'escalates' => null,
        ];
    }
}
