<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Domain;

final readonly class Usage
{
    public function __construct(
        public int $inputTokens,
        public int $outputTokens,
        public int $cacheReadTokens = 0,
        public int $cacheCreationTokens = 0,
        public ?string $model = null,
    ) {
    }

    public function total(): int
    {
        return $this->inputTokens + $this->outputTokens + $this->cacheReadTokens + $this->cacheCreationTokens;
    }

    /**
     * @return array{input: int, output: int, cache_read: int, cache_creation: int, total: int, model: ?string}
     */
    public function toArray(): array
    {
        return [
            'input' => $this->inputTokens,
            'output' => $this->outputTokens,
            'cache_read' => $this->cacheReadTokens,
            'cache_creation' => $this->cacheCreationTokens,
            'total' => $this->total(),
            'model' => $this->model,
        ];
    }
}
