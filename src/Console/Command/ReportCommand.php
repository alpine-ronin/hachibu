<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Console\Command;

use AlpineRonin\Hachibu\Application\BuildReport;
use AlpineRonin\Hachibu\Console\Command;
use AlpineRonin\Hachibu\Console\Input;
use AlpineRonin\Hachibu\Console\Kernel;
use AlpineRonin\Hachibu\Console\Output;

final readonly class ReportCommand implements Command
{
    public function __construct(private Kernel $kernel)
    {
    }

    public function name(): string
    {
        return 'report';
    }

    public function summary(): string
    {
        return 'Tokens, test pass rate and escalations per level, plus savings once there is enough data';
    }

    public function usage(): string
    {
        return <<<'TXT'
              hachibu report [--since=30d] [--json]

            Options
              --since   time window, e.g. 7d, 30d, 12h (default: everything)
              --json    machine-readable output
            TXT;
    }

    /**
     * @return list<string>
     */
    public function valueOptions(): array
    {
        return ['since'];
    }

    public function execute(Input $input, Output $output): int
    {
        $since = $input->option('since');
        $report = $this->kernel->buildReport()->build($since === null ? null : self::parseSince($since));

        if ($input->has('json')) {
            $output->json($report);

            return 0;
        }

        $totals = $report['totals'];

        if ($totals['runs'] === 0) {
            $output->writeln('No runs logged yet. Start with: hachibu run "<task>"');

            return 0;
        }

        $output->writeln(sprintf(
            '%s %d runs (%d shadow, %d apply) · %d measured · %s tokens · baseline %s',
            $output->style('bold', 'hachibu report'),
            $totals['runs'],
            $totals['shadow'],
            $totals['apply'],
            $totals['measured'],
            number_format($totals['tokens']),
            $report['baseline'],
        ));
        $output->writeln();

        $output->table(
            ['Level', 'Runs', 'Avg tokens', 'Tests pass', 'Escalated'],
            array_map(static fn (array $row): array => [
                $row['level'],
                (string) $row['runs'],
                $row['avg_tokens'] === null ? '-' : number_format($row['avg_tokens']),
                $row['test_pass_rate'] === null ? '-' : sprintf('%d%%', $row['test_pass_rate'] * 100),
                (string) $row['escalated'],
            ], $report['levels']),
        );

        $shadow = $report['shadow'];

        if ($shadow['runs'] > 0) {
            $output->writeln();
            $output->writeln($output->style('bold', 'Shadow'));
            $output->writeln(sprintf(
                '  %d of %d runs (%d%%) would have run below %s, using %s tokens at baseline.',
                $shadow['below_baseline'],
                $shadow['runs'],
                (int) round(($shadow['below_baseline_share'] ?? 0) * 100),
                $report['baseline'],
                number_format($shadow['below_baseline_tokens']),
            ));
            $output->writeln('  Recommended: ' . implode('  ', array_map(static fn (string $level, int $count): string => sprintf('%s %d', $level, $count), array_keys($shadow['distribution']), $shadow['distribution'])));
        }

        $savings = $report['savings'];
        $output->writeln();
        $output->writeln($output->style('bold', 'Savings'));

        if ($savings['by_intent'] === []) {
            $output->writeln(sprintf('  Not enough data yet: needs %d+ measured baseline runs and %d+ applied runs for the same intent.', BuildReport::MIN_SAMPLE, BuildReport::MIN_SAMPLE));
        } else {
            $output->table(
                ['Intent', 'Baseline avg', 'Applied avg', 'Delta', 'Samples'],
                array_map(static fn (array $row): array => [
                    $row['intent'],
                    number_format($row['baseline_avg']),
                    number_format($row['applied_avg']),
                    $row['delta'] === null ? '-' : sprintf('%+d%%', $row['delta'] * 100),
                    sprintf('%d / %d', $row['baseline_runs'], $row['applied_runs']),
                ], $savings['by_intent']),
            );
            $output->writeln(sprintf('  Estimated %s tokens saved over %d applied runs.', number_format($savings['estimated_tokens_saved']), $savings['compared_runs']));
        }

        if ($report['ratings'] !== []) {
            $output->writeln();
            $output->writeln('Ratings: ' . implode('  ', array_map(static fn (string $rating, int $count): string => sprintf('%s %d', $rating, $count), array_keys($report['ratings']), $report['ratings'])));
        }

        return 0;
    }

    public static function parseSince(string $since): int
    {
        if (preg_match('/^(\d+)([dhw])$/', trim($since), $matches) !== 1) {
            throw new \InvalidArgumentException(sprintf('Invalid --since "%s", expected e.g. 7d, 12h or 2w.', $since));
        }

        $seconds = ['h' => 3600, 'd' => 86400, 'w' => 604800][$matches[2]];

        return time() - (int) $matches[1] * $seconds;
    }
}
