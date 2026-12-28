<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Infrastructure\Agent;

use AlpineRonin\Hachibu\Application\Port\AgentAdapter;
use AlpineRonin\Hachibu\Application\Port\CommandRunner;
use AlpineRonin\Hachibu\Application\Port\LaunchRequest;
use AlpineRonin\Hachibu\Application\Port\LaunchResult;
use AlpineRonin\Hachibu\Domain\Level;
use AlpineRonin\Hachibu\Domain\Tier;

final readonly class ClaudeCodeAdapter implements AgentAdapter
{
    public const NAME = 'claude-code';

    public const EFFORTS = ['low', 'medium', 'high', 'xhigh', 'max'];

    /**
     * @param array<string, string> $levels
     * @param array<string, string> $models
     *
     * @throws \InvalidArgumentException when a level maps to an effort Claude Code does not know
     */
    public function __construct(
        private CommandRunner $runner,
        private ClaudeSessionUsageReader $usage,
        private array $levels,
        private array $models,
        private string $binary = 'claude',
    ) {
        foreach ($levels as $level => $effort) {
            if (!in_array($effort, self::EFFORTS, true)) {
                throw new \InvalidArgumentException(sprintf(
                    'adapters.%s.levels.%s is "%s", expected one of: %s.',
                    self::NAME,
                    $level,
                    $effort,
                    implode(', ', self::EFFORTS),
                ));
            }
        }
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function isAvailable(): bool
    {
        return $this->runner->exists($this->binary);
    }

    public function nativeLevel(Level $level): ?string
    {
        return $this->levels[$level->name] ?? null;
    }

    public function nativeModel(Tier $tier): ?string
    {
        return $this->models[$tier->value] ?? null;
    }

    /**
     * @return list<string>
     */
    public function command(LaunchRequest $request, string $sessionId): array
    {
        $command = [$this->binary, '--session-id', $sessionId];

        if ($request->nativeLevel !== null) {
            $command[] = '--effort';
            $command[] = $request->nativeLevel;
        }

        if ($request->nativeModel !== null) {
            $command[] = '--model';
            $command[] = $request->nativeModel;
        }

        if ($request->print) {
            $command[] = '--print';
        }

        $command[] = $request->prompt;

        return $command;
    }

    public function launch(LaunchRequest $request): LaunchResult
    {
        $sessionId = self::uuid();
        $exitCode = $this->runner->passthrough($this->command($request, $sessionId), $request->cwd, $request->env);

        return new LaunchResult($exitCode, $sessionId, $this->usage->read($sessionId));
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
