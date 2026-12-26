<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Domain;

final readonly class Task
{
    private const CONTINUE_WORDS = ['next', 'go', 'continue', 'suivant'];

    public string $text;

    /**
     * @param string $text what the agent receives
     * @param ?PlanStep $step the plan step scored in place of the text
     */
    public function __construct(string $text, public ?PlanStep $step = null)
    {
        $trimmed = trim($text);

        if ($trimmed === '') {
            throw new \InvalidArgumentException('A task description is required.');
        }

        $this->text = $trimmed;
    }

    public function hash(): string
    {
        $scored = $this->scopeText();
        $normalized = preg_replace('/\s+/u', ' ', mb_strtolower($scored)) ?? $scored;

        return substr(hash('sha256', $normalized), 0, 12);
    }

    public function intentText(): string
    {
        return $this->step?->intentText() ?? $this->text;
    }

    public function scopeText(): string
    {
        return $this->step?->scopeText() ?? $this->text;
    }

    public function isQuestion(): bool
    {
        return str_ends_with($this->intentText(), '?');
    }

    public function isContinueWord(): bool
    {
        return in_array(mb_strtolower($this->text), self::CONTINUE_WORDS, true);
    }
}
