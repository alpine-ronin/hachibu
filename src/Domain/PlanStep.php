<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Domain;

final readonly class PlanStep
{
    /**
     * @param string $body everything under the title except the handoff
     */
    public function __construct(
        public int $number,
        public string $title,
        public string $goal,
        public string $body,
        public bool $isOpen,
    ) {
    }

    public function intentText(): string
    {
        return trim($this->title . "\n" . $this->goal);
    }

    public function scopeText(): string
    {
        return trim($this->title . "\n" . $this->body);
    }
}
