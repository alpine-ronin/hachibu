<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Infrastructure;

use AlpineRonin\Hachibu\Domain\Level;
use AlpineRonin\Hachibu\Domain\Policy;
use AlpineRonin\Hachibu\Infrastructure\Agent\AdapterRegistry;
use AlpineRonin\Hachibu\Infrastructure\Agent\ClaudeCodeAdapter;
use AlpineRonin\Hachibu\Infrastructure\Agent\CodexAdapter;
use AlpineRonin\Hachibu\Infrastructure\Config\PolicyLoader;
use AlpineRonin\Hachibu\Tests\Fake\FakeRunner;
use PHPUnit\Framework\TestCase;

final class AdapterRegistryTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/hachibu-test-' . bin2hex(random_bytes(4));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        if (is_file($this->root . '/' . PolicyLoader::FILENAME)) {
            unlink($this->root . '/' . PolicyLoader::FILENAME);
        }

        rmdir($this->root);
    }

    public function testUnknownEffortInConfigFailsWithTheLevelAndValue(): void
    {
        $this->writeConfig(['adapters' => ['claude-code' => ['levels' => ['E3' => 'hihg']]]]);
        $policy = (new PolicyLoader())->load($this->root);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(4);
        $this->expectExceptionMessage('Invalid hachibu.json: adapters.claude-code.levels.E3 is "hihg", expected one of: low, medium, high, xhigh, max.');

        new AdapterRegistry($policy, new FakeRunner());
    }

    public function testUnknownAgentUnderAdaptersFailsWithTheKeyAndKnownAgents(): void
    {
        $this->writeConfig(['adapters' => ['claude' => ['levels' => ['E3' => 'high']]]]);
        $policy = (new PolicyLoader())->load($this->root);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(4);
        $this->expectExceptionMessage('Invalid hachibu.json: adapters has an unknown agent "claude", expected one of: claude-code, codex.');

        new AdapterRegistry($policy, new FakeRunner());
    }

    public function testUnknownDefaultAgentFailsWithTheValueAndKnownAgents(): void
    {
        $this->writeConfig(['default_agent' => 'claude']);
        $policy = (new PolicyLoader())->load($this->root);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(4);
        $this->expectExceptionMessage('Invalid hachibu.json: default_agent is "claude", expected one of: claude-code, codex.');

        new AdapterRegistry($policy, new FakeRunner());
    }

    public function testDefaultEffortMapIsAccepted(): void
    {
        $registry = new AdapterRegistry(Policy::defaults(), new FakeRunner());

        self::assertSame('high', $registry->get(ClaudeCodeAdapter::NAME)->nativeLevel(Level::E3));
        self::assertSame('max', $registry->get(CodexAdapter::NAME)->nativeLevel(Level::E5));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function writeConfig(array $config): void
    {
        file_put_contents($this->root . '/' . PolicyLoader::FILENAME, json_encode($config, JSON_THROW_ON_ERROR));
    }
}
