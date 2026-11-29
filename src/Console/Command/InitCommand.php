<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Console\Command;

use AlpineRonin\Hachibu\Console\Command;
use AlpineRonin\Hachibu\Console\Input;
use AlpineRonin\Hachibu\Console\Kernel;
use AlpineRonin\Hachibu\Console\Output;
use AlpineRonin\Hachibu\Infrastructure\Config\PolicyLoader;

final readonly class InitCommand implements Command
{
    public function __construct(private Kernel $kernel)
    {
    }

    public function name(): string
    {
        return 'init';
    }

    public function summary(): string
    {
        return 'Write a starter hachibu.json and ignore the local run log';
    }

    public function usage(): string
    {
        return <<<'TXT'
              hachibu init [--force]

            Options
              --force   overwrite an existing hachibu.json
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
        $root = $this->kernel->root();
        $path = $root . '/' . PolicyLoader::FILENAME;

        if (is_file($path) && !$input->has('force')) {
            $output->writeln(sprintf('%s already exists. Use --force to overwrite it.', PolicyLoader::FILENAME));
        } else {
            file_put_contents($path, $this->kernel->loader()->starter());
            $output->writeln(sprintf('Wrote %s (mode: shadow).', $path));
        }

        $this->ignoreLog($root, $output);

        foreach ($this->kernel->adapters()->names() as $name) {
            $available = $this->kernel->adapters()->get($name)->isAvailable();
            $output->writeln(sprintf('  %s %s', $available ? $output->style('green', 'found') : $output->style('dim', 'missing'), $name));
        }

        $output->writeln();
        $output->writeln('Next: set "test_command", then use "hachibu run \"<task>\"" for your usual tasks.');
        $output->writeln('Shadow mode logs what hachibu would pick while your agent keeps its default level.');

        return 0;
    }

    private function ignoreLog(string $root, Output $output): void
    {
        $gitignore = $root . '/.gitignore';
        $entry = '/' . Kernel::LOG_DIR . '/';
        $content = is_file($gitignore) ? (string) file_get_contents($gitignore) : '';

        foreach (explode("\n", $content) as $line) {
            if (in_array(trim($line), [$entry, Kernel::LOG_DIR, Kernel::LOG_DIR . '/', '/' . Kernel::LOG_DIR], true)) {
                return;
            }
        }

        $prefix = $content === '' || str_ends_with($content, "\n") ? '' : "\n";
        file_put_contents($gitignore, $prefix . $entry . "\n", FILE_APPEND);
        $output->writeln(sprintf('Added %s to .gitignore.', $entry));
    }
}
