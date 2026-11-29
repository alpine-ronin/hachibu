<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Domain;

final readonly class Task
{
    public string $text;

    public function __construct(string $text)
    {
        $trimmed = trim($text);

        if ($trimmed === '') {
            throw new \InvalidArgumentException('A task description is required.');
        }

        $this->text = $trimmed;
    }

    public function hash(): string
    {
        $normalized = preg_replace('/\s+/u', ' ', mb_strtolower($this->text)) ?? $this->text;

        return substr(hash('sha256', $normalized), 0, 12);
    }

    public function lowercase(): string
    {
        return mb_strtolower($this->text);
    }

    public function isQuestion(): bool
    {
        return str_ends_with($this->text, '?');
    }
}
