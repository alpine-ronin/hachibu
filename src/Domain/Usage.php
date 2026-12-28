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

    public function plus(self $other): self
    {
        return new self(
            $this->inputTokens + $other->inputTokens,
            $this->outputTokens + $other->outputTokens,
            $this->cacheReadTokens + $other->cacheReadTokens,
            $this->cacheCreationTokens + $other->cacheCreationTokens,
            $other->model ?? $this->model,
        );
    }

    /**
     * @param array<array-key, mixed> $usage what toArray() returns; "total" is ignored
     *
     * @throws \InvalidArgumentException when a count is not a positive integer or the model is not a string
     */
    public static function fromArray(array $usage): self
    {
        $counts = [];

        foreach (['input', 'output', 'cache_read', 'cache_creation'] as $key) {
            $count = $usage[$key] ?? 0;

            if (!is_int($count) || $count < 0) {
                throw new \InvalidArgumentException(sprintf('"usage.%s" must be a positive integer.', $key));
            }

            $counts[] = $count;
        }

        $model = $usage['model'] ?? null;

        if ($model !== null && !is_string($model)) {
            throw new \InvalidArgumentException('"usage.model" must be a string.');
        }

        return new self(...$counts, model: $model);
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
