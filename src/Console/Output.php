<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Console;

final class Output
{
    private const STYLES = [
        'bold' => "\033[1m",
        'dim' => "\033[2m",
        'green' => "\033[32m",
        'yellow' => "\033[33m",
        'red' => "\033[31m",
        'cyan' => "\033[36m",
    ];

    private readonly bool $decorated;

    /**
     * @param resource $stream
     * @param resource $errorStream
     */
    public function __construct(
        private $stream = STDOUT,
        private $errorStream = STDERR,
        ?bool $decorated = null,
    ) {
        $this->decorated = $decorated ?? (getenv('NO_COLOR') === false && function_exists('posix_isatty') && @posix_isatty($this->stream));
    }

    public function writeln(string $line = ''): void
    {
        fwrite($this->stream, $line . PHP_EOL);
    }

    public function error(string $line): void
    {
        fwrite($this->errorStream, $this->style('red', 'error') . ' ' . $line . PHP_EOL);
    }

    public function json(mixed $data): void
    {
        $this->writeln(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    public function style(string $style, string $text): string
    {
        if (!$this->decorated || !isset(self::STYLES[$style])) {
            return $text;
        }

        return self::STYLES[$style] . $text . "\033[0m";
    }

    /**
     * @param list<string> $headers
     * @param list<list<string>> $rows
     */
    public function table(array $headers, array $rows): void
    {
        $widths = array_map('mb_strlen', $headers);

        foreach ($rows as $row) {
            foreach ($row as $index => $cell) {
                $widths[$index] = max($widths[$index] ?? 0, mb_strlen($cell));
            }
        }

        $format = static function (array $cells) use ($widths): string {
            $padded = [];

            foreach ($cells as $index => $cell) {
                $padded[] = $cell . str_repeat(' ', $widths[$index] - mb_strlen($cell));
            }

            return '  ' . rtrim(implode('   ', $padded));
        };

        $this->writeln($this->style('bold', $format($headers)));

        foreach ($rows as $row) {
            $this->writeln($format($row));
        }
    }
}
