<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Console\Command;

use AlpineRonin\Hachibu\Application\Check;
use AlpineRonin\Hachibu\Application\CheckStatus;
use AlpineRonin\Hachibu\Console\Command;
use AlpineRonin\Hachibu\Console\Input;
use AlpineRonin\Hachibu\Console\Kernel;
use AlpineRonin\Hachibu\Console\Output;
use AlpineRonin\Hachibu\Infrastructure\Config\PolicyLoader;

final readonly class DoctorCommand implements Command
{
    private const CONFIG_ERROR = 4;

    public function __construct(private Kernel $kernel)
    {
    }

    public function name(): string
    {
        return 'doctor';
    }

    public function summary(): string
    {
        return 'Check that hachibu can work in this repository, and say what to fix';
    }

    public function usage(): string
    {
        return <<<'TXT'
              hachibu doctor

            Checks the config, the agents, test_command, that git ignores the run log, and the run log itself.
            Writes nothing. Exits 4 on a config error, 1 when another check fails, 0 otherwise (warnings included).
            TXT;
    }

    /**
     * @return list<string>
     */
    public function valueOptions(): array
    {
        return [];
    }

    public function execute(Input $input, Output $output): int
    {
        $configCheck = $this->checkConfig();
        $this->print($configCheck, $output);

        if ($configCheck->isFailure()) {
            return self::CONFIG_ERROR;
        }

        $hasFailure = false;

        foreach ($this->kernel->diagnose()->run() as $check) {
            $this->print($check, $output);
            $hasFailure = $hasFailure || $check->isFailure();
        }

        return $hasFailure ? 1 : 0;
    }

    private function checkConfig(): Check
    {
        $path = $this->kernel->root() . '/' . PolicyLoader::FILENAME;

        try {
            $this->kernel->policy();
            $this->kernel->adapters();
        } catch (\RuntimeException $exception) {
            if ($exception->getCode() !== self::CONFIG_ERROR) {
                throw $exception;
            }

            return new Check('config', CheckStatus::Fail, $exception->getMessage());
        }

        if (!is_file($path)) {
            return new Check('config', CheckStatus::Ok, sprintf('no %s, using the defaults ("hachibu init" writes one)', PolicyLoader::FILENAME));
        }

        return new Check('config', CheckStatus::Ok, PolicyLoader::FILENAME . ' loads');
    }

    private function print(Check $check, Output $output): void
    {
        $label = match ($check->status) {
            CheckStatus::Ok => $output->style('green', 'ok  '),
            CheckStatus::Warn => $output->style('yellow', 'warn'),
            CheckStatus::Fail => $output->style('red', 'fail'),
        };

        $output->writeln(sprintf('  %s  %-18s %s', $label, $check->name, $check->message));
    }
}
