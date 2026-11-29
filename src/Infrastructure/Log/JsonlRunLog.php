<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Infrastructure\Log;

use AlpineRonin\Hachibu\Application\Port\RunLog;

final readonly class JsonlRunLog implements RunLog
{
    public function __construct(private string $path)
    {
    }

    /**
     * @param array<string, mixed> $entry
     */
    public function append(array $entry): void
    {
        $dir = dirname($this->path);

        if (!is_dir($dir) && !mkdir($dir, 0o755, true) && !is_dir($dir)) {
            throw new \RuntimeException(sprintf('Could not create "%s".', $dir));
        }

        $line = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";

        if (file_put_contents($this->path, $line, FILE_APPEND | LOCK_EX) === false) {
            throw new \RuntimeException(sprintf('Could not write to "%s".', $this->path));
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function entries(): array
    {
        if (!is_file($this->path)) {
            return [];
        }

        $entries = [];
        $handle = fopen($this->path, 'rb');

        if ($handle === false) {
            return [];
        }

        while (($line = fgets($handle)) !== false) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $decoded = json_decode($line, true);

            if (is_array($decoded)) {
                $entries[] = $decoded;
            }
        }

        fclose($handle);

        return $entries;
    }

    public function path(): string
    {
        return $this->path;
    }
}
