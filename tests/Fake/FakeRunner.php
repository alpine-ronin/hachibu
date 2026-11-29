<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Fake;

use AlpineRonin\Hachibu\Application\Port\CommandRunner;
use AlpineRonin\Hachibu\Application\Port\ProcessResult;

final class FakeRunner implements CommandRunner
{
    /**
     * @var list<list<string>>
     */
    public array $passthroughCalls = [];

    /**
     * @var list<string>
     */
    public array $shellCalls = [];

    public function __construct(
        private readonly int $shellExitCode = 0,
        private readonly int $passthroughExitCode = 0,
    ) {
    }

    /**
     * @param list<string> $command
     */
    public function capture(array $command, string $cwd): ProcessResult
    {
        return new ProcessResult(0, '', '');
    }

    /**
     * @param list<string> $command
     * @param array<string, string> $env
     */
    public function passthrough(array $command, string $cwd, array $env = []): int
    {
        $this->passthroughCalls[] = $command;

        return $this->passthroughExitCode;
    }

    public function shell(string $command, string $cwd): ProcessResult
    {
        $this->shellCalls[] = $command;

        return new ProcessResult($this->shellExitCode, '', '');
    }

    public function exists(string $binary): bool
    {
        return true;
    }
}
