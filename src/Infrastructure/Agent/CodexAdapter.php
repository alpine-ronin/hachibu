<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Infrastructure\Agent;

use AlpineRonin\Hachibu\Application\Port\AgentAdapter;
use AlpineRonin\Hachibu\Application\Port\CommandRunner;
use AlpineRonin\Hachibu\Application\Port\LaunchRequest;
use AlpineRonin\Hachibu\Application\Port\LaunchResult;
use AlpineRonin\Hachibu\Domain\Level;
use AlpineRonin\Hachibu\Domain\Tier;

final readonly class CodexAdapter implements AgentAdapter
{
    public const NAME = 'codex';

    public const EFFORTS = ['none', 'minimal', 'low', 'medium', 'high', 'xhigh', 'max', 'ultra'];

    /**
     * @param array<string, string> $levels
     * @param array<string, string> $models
     *
     * @throws \InvalidArgumentException when a level maps to an effort Codex does not know
     */
    public function __construct(
        private CommandRunner $runner,
        private CodexSessionUsageReader $usage,
        private array $levels,
        private array $models,
        private string $binary = 'codex',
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
    public function command(LaunchRequest $request): array
    {
        $command = [$this->binary];

        if ($request->print) {
            $command[] = 'exec';
        }

        if ($request->nativeLevel !== null) {
            // Only "codex exec" has an --effort flag.
            array_push($command, ...($request->print
                ? ['--effort', $request->nativeLevel]
                : ['-c', 'model_reasoning_effort=' . $request->nativeLevel]));
        }

        if ($request->nativeModel !== null) {
            $command[] = '--model';
            $command[] = $request->nativeModel;
        }

        // Without "--", a task such as "review" would run the Codex subcommand of that name.
        $command[] = '--';
        $command[] = $request->prompt;

        return $command;
    }

    public function launch(LaunchRequest $request): LaunchResult
    {
        $knownFiles = $this->usage->sessionFiles();
        $exitCode = $this->runner->passthrough($this->command($request), $request->cwd, $request->env);
        $source = $request->print ? CodexSessionUsageReader::SOURCE_EXEC : CodexSessionUsageReader::SOURCE_INTERACTIVE;
        $sessionId = $this->usage->findNewSession($knownFiles, $request->cwd, $source);

        return new LaunchResult($exitCode, $sessionId, $sessionId === null ? null : $this->usage->read($sessionId, $knownFiles));
    }
}
