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
     * @throws \RuntimeException when hachibu.json maps a level to an effort the agent does not know
     */
    public function __construct(Policy $policy, CommandRunner $runner)
    {
        $claude = $policy->adapter(ClaudeCodeAdapter::NAME);

        try {
            $this->adapters = [
                ClaudeCodeAdapter::NAME => new ClaudeCodeAdapter($runner, ClaudeSessionUsageReader::fromEnvironment(), $claude['levels'], $claude['models']),
            ];
        } catch (\InvalidArgumentException $exception) {
            throw new \RuntimeException(sprintf('Invalid %s: %s', PolicyLoader::FILENAME, $exception->getMessage()), 4, $exception);
        }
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
}
