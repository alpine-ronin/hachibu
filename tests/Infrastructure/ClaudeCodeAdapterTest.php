<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Infrastructure;

use AlpineRonin\Hachibu\Application\Port\LaunchRequest;
use AlpineRonin\Hachibu\Infrastructure\Agent\ClaudeCodeAdapter;
use AlpineRonin\Hachibu\Infrastructure\Agent\ClaudeSessionUsageReader;
use AlpineRonin\Hachibu\Tests\Fake\FakeRunner;
use PHPUnit\Framework\TestCase;

final class ClaudeCodeAdapterTest extends TestCase
{
    private string $configDir;

    protected function setUp(): void
    {
        $this->configDir = sys_get_temp_dir() . '/hachibu-test-' . bin2hex(random_bytes(4));
        mkdir($this->configDir . '/projects/-repo', 0o777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->configDir . '/projects/*/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->configDir . '/projects/-repo');
        rmdir($this->configDir . '/projects');
        rmdir($this->configDir);
    }

    public function testCommandCarriesEffortModelAndSessionId(): void
    {
        $adapter = new ClaudeCodeAdapter(new FakeRunner(), new ClaudeSessionUsageReader($this->configDir), [], []);

        $command = $adapter->command(new LaunchRequest('fix it', '/repo', 'medium', 'sonnet', true), 'abc');

        self::assertSame(['claude', '--session-id', 'abc', '--effort', 'medium', '--model', 'sonnet', '--print', 'fix it'], $command);
    }

    public function testShadowCommandHasNoEffortFlag(): void
    {
        $adapter = new ClaudeCodeAdapter(new FakeRunner(), new ClaudeSessionUsageReader($this->configDir), [], []);

        $command = $adapter->command(new LaunchRequest('fix it', '/repo', null, null), 'abc');

        self::assertSame(['claude', '--session-id', 'abc', 'fix it'], $command);
    }

    public function testUsageIsSummedOncePerMessage(): void
    {
        $lines = [
            ['type' => 'user', 'message' => ['role' => 'user', 'content' => 'fix it']],
            ['type' => 'assistant', 'message' => ['id' => 'm1', 'model' => 'claude-sonnet', 'usage' => ['input_tokens' => 10, 'output_tokens' => 5, 'cache_read_input_tokens' => 100, 'cache_creation_input_tokens' => 50]]],
            ['type' => 'assistant', 'message' => ['id' => 'm1', 'model' => 'claude-sonnet', 'usage' => ['input_tokens' => 10, 'output_tokens' => 5, 'cache_read_input_tokens' => 100, 'cache_creation_input_tokens' => 50]]],
            ['type' => 'assistant', 'message' => ['id' => 'm2', 'model' => 'claude-sonnet', 'usage' => ['input_tokens' => 1, 'output_tokens' => 20]]],
        ];
        file_put_contents($this->configDir . '/projects/-repo/sess-1.jsonl', implode("\n", array_map('json_encode', $lines)) . "\n");

        $usage = (new ClaudeSessionUsageReader($this->configDir))->read('sess-1');

        self::assertNotNull($usage);
        self::assertSame(11, $usage->inputTokens);
        self::assertSame(25, $usage->outputTokens);
        self::assertSame(186, $usage->total());
        self::assertSame('claude-sonnet', $usage->model);
    }

    public function testMissingSessionGivesNoUsage(): void
    {
        self::assertNull((new ClaudeSessionUsageReader($this->configDir))->read('nope'));
    }
}
