<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application;

final readonly class Check
{
    public function __construct(
        public string $name,
        public CheckStatus $status,
        public string $message,
    ) {
    }

    public function isFailure(): bool
    {
        return $this->status === CheckStatus::Fail;
    }
}
