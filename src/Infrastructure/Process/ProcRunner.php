<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Infrastructure\Process;

use AlpineRonin\Hachibu\Application\Port\CommandRunner;
use AlpineRonin\Hachibu\Application\Port\ProcessResult;

final class ProcRunner implements CommandRunner
{
    /**
     * @param list<string> $command
     */
    public function capture(array $command, string $cwd): ProcessResult
    {
        return $this->run($command, $cwd);
    }

    public function shell(string $command, string $cwd): ProcessResult
    {
        return $this->run(['/bin/sh', '-c', $command], $cwd);
    }

    /**
     * @param list<string> $command
     * @param array<string, string> $env
     */
    public function passthrough(array $command, string $cwd, array $env = []): int
    {
        $process = proc_open($command, [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes, $cwd, $env === [] ? null : [...getenv(), ...$env]);

        if (!is_resource($process)) {
            throw new \RuntimeException(sprintf('Could not start "%s".', $command[0] ?? ''));
        }

        return proc_close($process);
    }

    public function exists(string $binary): bool
    {
        if (str_contains($binary, '/')) {
            return is_executable($binary);
        }

        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $dir) {
            if ($dir !== '' && is_executable($dir . DIRECTORY_SEPARATOR . $binary)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $command
     */
    private function run(array $command, string $cwd): ProcessResult
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd);

        if (!is_resource($process)) {
            return new ProcessResult(127, '', sprintf('Could not start "%s".', $command[0] ?? ''));
        }

        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return new ProcessResult(proc_close($process), $stdout, $stderr);
    }
}
