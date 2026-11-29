<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Console;

final readonly class Input
{
    /**
     * @param list<string> $arguments
     * @param array<string, string|bool> $options
     */
    public function __construct(
        public array $arguments,
        public array $options,
    ) {
    }

    /**
     * @param list<string> $argv
     * @param list<string> $valueOptions
     */
    public static function parse(array $argv, array $valueOptions): self
    {
        $arguments = [];
        $options = [];
        $count = count($argv);
        $onlyArguments = false;

        for ($i = 0; $i < $count; ++$i) {
            $token = $argv[$i];

            if ($onlyArguments || !str_starts_with($token, '-') || $token === '-') {
                $arguments[] = $token;
                continue;
            }

            if ($token === '--') {
                $onlyArguments = true;
                continue;
            }

            $name = ltrim($token, '-');

            if (str_contains($name, '=')) {
                [$name, $value] = explode('=', $name, 2);
                $options[$name] = $value;
                continue;
            }

            if (in_array($name, $valueOptions, true)) {
                $value = $argv[$i + 1] ?? throw new \InvalidArgumentException(sprintf('Option --%s needs a value.', $name));
                $options[$name] = $value;
                ++$i;
                continue;
            }

            $options[$name] = true;
        }

        return new self($arguments, $options);
    }

    public function has(string $name): bool
    {
        return isset($this->options[$name]) && $this->options[$name] !== false;
    }

    public function option(string $name): ?string
    {
        $value = $this->options[$name] ?? null;

        return is_string($value) ? $value : null;
    }

    public function argument(int $index): ?string
    {
        return $this->arguments[$index] ?? null;
    }

    public function joinedArguments(int $from = 0): string
    {
        return trim(implode(' ', array_slice($this->arguments, $from)));
    }
}
