<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Infrastructure\Agent;

use AlpineRonin\Hachibu\Application\Port\AgentAdapter;
use AlpineRonin\Hachibu\Application\Port\CommandRunner;
use AlpineRonin\Hachibu\Domain\Policy;
use AlpineRonin\Hachibu\Infrastructure\Config\PolicyLoader;

final readonly class AdapterRegistry
{
    /**
     * @var array<string, AgentAdapter>
     */
    private array $adapters;

    /**
     * @throws \RuntimeException when hachibu.json names an unknown agent or maps a level to an effort the agent does not know
     */
    public function __construct(Policy $policy, CommandRunner $runner)
    {
        $claude = $policy->adapter(ClaudeCodeAdapter::NAME);
        $codex = $policy->adapter(CodexAdapter::NAME);

        try {
            $this->adapters = [
                ClaudeCodeAdapter::NAME => new ClaudeCodeAdapter($runner, ClaudeSessionUsageReader::fromEnvironment(), $claude['levels'], $claude['models']),
                CodexAdapter::NAME => new CodexAdapter($runner, CodexSessionUsageReader::fromEnvironment(), $codex['levels'], $codex['models']),
            ];
        } catch (\InvalidArgumentException $exception) {
            throw self::invalidConfig($exception->getMessage(), $exception);
        }

        $this->assertKnownAgents($policy);
    }

    public function get(string $name): AgentAdapter
    {
        return $this->adapters[$name] ?? throw new \InvalidArgumentException(sprintf(
            'Unknown agent "%s". Available: %s.',
            $name,
            implode(', ', array_keys($this->adapters)),
        ));
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->adapters);
    }

    private function assertKnownAgents(Policy $policy): void
    {
        $known = implode(', ', $this->names());

        foreach (array_keys($policy->adapters) as $agent) {
            if (!isset($this->adapters[$agent])) {
                throw self::invalidConfig(sprintf('adapters has an unknown agent "%s", expected one of: %s.', $agent, $known));
            }
        }

        if (!isset($this->adapters[$policy->defaultAgent])) {
            throw self::invalidConfig(sprintf('default_agent is "%s", expected one of: %s.', $policy->defaultAgent, $known));
        }
    }

    private static function invalidConfig(string $reason, ?\Throwable $previous = null): \RuntimeException
    {
        return new \RuntimeException(sprintf('Invalid %s: %s', PolicyLoader::FILENAME, $reason), 4, $previous);
    }
}
