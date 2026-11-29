<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application\Port;

final readonly class ProcessResult
{
    public function __construct(
        public int $exitCode,
        public string $stdout,
        public string $stderr,
    ) {
    }

    public function isSuccessful(): bool
    {
        return $this->exitCode === 0;
    }

    /**
     * @return list<string>
     */
    public function lines(): array
    {
        return array_values(array_filter(explode("\n", str_replace("\r", '', $this->stdout)), static fn (string $line): bool => $line !== ''));
    }
}
