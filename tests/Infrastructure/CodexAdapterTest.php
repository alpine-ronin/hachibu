<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Infrastructure;

use AlpineRonin\Hachibu\Application\Port\LaunchRequest;
use AlpineRonin\Hachibu\Infrastructure\Agent\CodexAdapter;
use AlpineRonin\Hachibu\Infrastructure\Agent\CodexSessionUsageReader;
use AlpineRonin\Hachibu\Tests\Fake\FakeRunner;
use PHPUnit\Framework\TestCase;

final class CodexAdapterTest extends TestCase
{
    private string $home;

    private CodexSessionUsageReader $reader;

    protected function setUp(): void
    {
        $this->home = sys_get_temp_dir() . '/hachibu-test-' . bin2hex(random_bytes(4));
        mkdir($this->home . '/sessions/2026/12/25', 0o777, true);
        $this->reader = new CodexSessionUsageReader($this->home);
    }

    protected function tearDown(): void
    {
        foreach ($this->reader->sessionFiles() as $file) {
            unlink($file);
        }

        foreach (['/sessions/2026/12/25', '/sessions/2026/12', '/sessions/2026', '/sessions', ''] as $dir) {
            rmdir($this->home . $dir);
        }
    }

    public function testPrintCommandUsesExecWithEffortAndModel(): void
    {
        $command = $this->adapter()->command(new LaunchRequest('fix it', '/repo', 'medium', 'gpt-6-luna', true));

        self::assertSame(['codex', 'exec', '--effort', 'medium', '--model', 'gpt-6-luna', '--', 'fix it'], $command);
    }

    public function testInteractiveCommandSetsTheEffortThroughConfig(): void
    {
        $command = $this->adapter()->command(new LaunchRequest('fix it', '/repo', 'high', null));

        self::assertSame(['codex', '-c', 'model_reasoning_effort=high', '--', 'fix it'], $command);
    }

    public function testShadowCommandHasNoEffort(): void
    {
        self::assertSame(['codex', '--', 'review'], $this->adapter()->command(new LaunchRequest('review', '/repo', null, null)));
    }

    public function testUnknownEffortIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('adapters.codex.levels.E3 is "hihg", expected one of: none, minimal, low, medium, high, xhigh, max, ultra.');

        new CodexAdapter(new FakeRunner(), $this->reader, ['E3' => 'hihg'], []);
    }

    public function testCacheTokensAreTakenOutOfInputAndTotalMatchesCodex(): void
    {
        $this->writeSession('root', 'root', [
            $this->tokenCount([11252, 9088, 100, 121], [11252, 9088, 100, 121]),
            $this->tokenCount([23242, 20337, 100, 280], [11990, 11249, 0, 159]),
        ]);

        $usage = $this->reader->read('root');

        self::assertNotNull($usage);
        self::assertSame(2805, $usage->inputTokens);
        self::assertSame(20337, $usage->cacheReadTokens);
        self::assertSame(100, $usage->cacheCreationTokens);
        self::assertSame(280, $usage->outputTokens);
        self::assertSame(23522, $usage->total());
        self::assertSame('gpt-6-luna', $usage->model);
    }

    public function testRepeatedCountIsNotAddedTwice(): void
    {
        $count = $this->tokenCount([100, 0, 0, 10], [100, 0, 0, 10]);
        $this->writeSession('root', 'root', [$count, $count]);

        self::assertSame(110, $this->reader->read('root')?->total());
    }

    public function testCountingContinuesAfterCodexResetsItsTotals(): void
    {
        $this->writeSession('root', 'root', [
            $this->tokenCount([100, 0, 0, 10], [100, 0, 0, 10]),
            $this->tokenCount([0, 0, 0, 0], [0, 0, 0, 0]),
            $this->tokenCount([50, 0, 0, 5], [50, 0, 0, 5]),
        ]);

        self::assertSame(165, $this->reader->read('root')?->total());
    }

    public function testForkedSubagentAddsOnlyItsOwnTokens(): void
    {
        $this->writeSession('root', 'root', [$this->tokenCount([100, 0, 0, 10], [100, 0, 0, 10])]);
        $this->writeSession('child', 'root', [$this->tokenCount([130, 0, 0, 15], [30, 0, 0, 5])]);

        self::assertSame(145, $this->reader->read('root')?->total());
    }

    public function testSessionWithoutTokenCountGivesNoUsage(): void
    {
        $this->writeSession('root', 'root', [['type' => 'event_msg', 'payload' => ['type' => 'token_count', 'info' => null]]]);

        self::assertNull($this->reader->read('root'));
    }

    public function testNewSessionIsFoundAmongOtherFiles(): void
    {
        $this->writeSession('old', 'old', []);
        $known = $this->reader->sessionFiles();
        $this->writeSession('mine', 'mine', []);
        $this->writeSession('child', 'mine', []);
        $this->writeSession('elsewhere', 'elsewhere', [], cwd: '/other');
        $this->writeSession('editor', 'editor', [], source: 'vscode');

        self::assertSame('mine', $this->reader->findNewSession($known, '/repo', CodexSessionUsageReader::SOURCE_EXEC));
    }

    public function testTwoPossibleSessionsGiveNone(): void
    {
        $this->writeSession('one', 'one', []);
        $this->writeSession('two', 'two', []);

        self::assertNull($this->reader->findNewSession([], '/repo', CodexSessionUsageReader::SOURCE_EXEC));
    }

    private function adapter(): CodexAdapter
    {
        return new CodexAdapter(new FakeRunner(), $this->reader, [], []);
    }

    /**
     * @param array{int, int, int, int} $total input, cached, cache write, output
     * @param array{int, int, int, int} $last
     * @return array{type: string, payload: array<string, mixed>}
     */
    private function tokenCount(array $total, array $last): array
    {
        $names = ['input_tokens', 'cached_input_tokens', 'cache_write_input_tokens', 'output_tokens'];

        return ['type' => 'event_msg', 'payload' => ['type' => 'token_count', 'info' => [
            'total_token_usage' => array_combine($names, $total),
            'last_token_usage' => array_combine($names, $last),
        ]]];
    }

    /**
     * @param list<array{type: string, payload: array<string, mixed>}> $events
     */
    private function writeSession(string $id, string $sessionId, array $events, string $cwd = '/repo', string $source = 'exec'): void
    {
        $lines = [
            ['type' => 'session_meta', 'payload' => ['id' => $id, 'session_id' => $sessionId, 'cwd' => $cwd, 'source' => $source]],
            ['type' => 'turn_context', 'payload' => ['model' => 'gpt-6-luna', 'effort' => 'low']],
            ...$events,
        ];
        $json = array_map(static fn (array $line): string => json_encode($line, JSON_THROW_ON_ERROR), $lines);
        file_put_contents(sprintf('%s/sessions/2026/12/25/rollout-2026-12-25T10-00-00-%s.jsonl', $this->home, $id), implode("\n", $json) . "\n");
    }
}
