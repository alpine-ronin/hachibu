<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application\Port;

interface CommandRunner
{
    /**
     * @param list<string> $command
     */
    public function capture(array $command, string $cwd): ProcessResult;

    /**
     * @param list<string> $command
     * @param array<string, string> $env
     */
    public function passthrough(array $command, string $cwd, array $env = []): int;

    public function shell(string $command, string $cwd): ProcessResult;

    public function exists(string $binary): bool;
}
