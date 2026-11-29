<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Domain;

final readonly class Signal
{
    public function __construct(
        public string $name,
        public int $weight,
        public string $reason,
    ) {
    }

    public function format(): string
    {
        return sprintf('%s %s%d', $this->reason, $this->weight >= 0 ? '+' : '', $this->weight);
    }

    /**
     * @return array{name: string, weight: int, reason: string}
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'weight' => $this->weight, 'reason' => $this->reason];
    }
}
