<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Console;

final class Application
{
    public const VERSION = '0.1.0';

    /**
     * @var array<string, Command>
     */
    private array $commands = [];

    /**
     * @param list<Command> $commands
     */
    public function __construct(array $commands, private readonly Output $output = new Output())
    {
        foreach ($commands as $command) {
            $this->commands[$command->name()] = $command;
        }
    }

    /**
     * @param list<string> $argv
     */
    public function run(array $argv): int
    {
        $name = $argv[0] ?? null;

        if ($name === null || in_array($name, ['help', '--help', '-h'], true)) {
            $this->help(isset($argv[1]) ? $this->commands[$argv[1]] ?? null : null);

            return 0;
        }

        if (in_array($name, ['--version', '-V', 'version'], true)) {
            $this->output->writeln('hachibu ' . self::VERSION);

            return 0;
        }

        $command = $this->commands[$name] ?? null;

        if ($command === null) {
            $this->output->error(sprintf('Unknown command "%s". Run "hachibu help".', $name));

            return 1;
        }

        try {
            $input = Input::parse(array_slice($argv, 1), $command->valueOptions());

            if ($input->has('help') || $input->has('h')) {
                $this->help($command);

                return 0;
            }

            return $command->execute($input, $this->output);
        } catch (\InvalidArgumentException $exception) {
            $this->output->error($exception->getMessage());

            return 1;
        } catch (\RuntimeException $exception) {
            $this->output->error($exception->getMessage());

            return $exception->getCode() > 0 ? $exception->getCode() : 1;
        }
    }

    private function help(?Command $command): void
    {
        if ($command !== null) {
            $this->output->writeln($command->summary());
            $this->output->writeln();
            $this->output->writeln($this->output->style('bold', 'Usage'));
            $this->output->writeln($command->usage());

            return;
        }

        $this->output->writeln($this->output->style('bold', 'hachibu ' . self::VERSION) . ': spend your coding agent\'s tokens where they matter');
        $this->output->writeln();
        $this->output->writeln($this->output->style('bold', 'Commands'));

        foreach ($this->commands as $command) {
            $this->output->writeln(sprintf('  %-10s %s', $command->name(), $command->summary()));
        }

        $this->output->writeln();
        $this->output->writeln('Run "hachibu help <command>" for details.');
    }
}
