<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Infrastructure\Plan;

use AlpineRonin\Hachibu\Domain\PlanStep;
use AlpineRonin\Hachibu\Domain\Port\PlanReader;

final readonly class MarkdownPlanReader implements PlanReader
{
    private const STEP_HEADING = '/^## Step (\d+): *(.+)$/';
    private const SECTION_HEADING = '/^##? /';
    private const CODE_FENCE = '/^\s*(?:```|~~~)/';
    private const HANDOFF = '/^- (?:\*\*)?Handoff\b/';
    private const HANDOFF_LABEL = '/^- (?:\*\*)?Handoff(?:\*\*)?:?(?:\*\*)?/';
    private const OPEN_HANDOFF = '/^(?:|not started\b.*|<[^>]*>)$/is';

    public function __construct(private string $path)
    {
    }

    /**
     * @return list<PlanStep>
     */
    public function steps(): array
    {
        if (!is_file($this->path) || !is_readable($this->path)) {
            return [];
        }

        $steps = [];

        foreach ($this->sections((string) file_get_contents($this->path)) as $section) {
            $steps[] = $this->step($section['number'], $section['title'], $section['lines']);
        }

        return $steps;
    }

    /**
     * @return list<array{number: int, title: string, lines: list<string>}>
     */
    private function sections(string $markdown): array
    {
        $sections = [];
        $current = null;
        $isInCodeBlock = false;

        foreach (preg_split('/\r\n|\n|\r/', $markdown) ?: [] as $line) {
            if (preg_match(self::CODE_FENCE, $line) === 1) {
                $isInCodeBlock = !$isInCodeBlock;
            }

            if (!$isInCodeBlock && preg_match(self::SECTION_HEADING, $line) === 1) {
                if ($current !== null) {
                    $sections[] = $current;
                }

                $isStep = preg_match(self::STEP_HEADING, $line, $matches) === 1;
                $current = $isStep ? ['number' => (int) $matches[1], 'title' => trim($matches[2]), 'lines' => []] : null;

                continue;
            }

            if ($current !== null) {
                $current['lines'][] = $line;
            }
        }

        if ($current !== null) {
            $sections[] = $current;
        }

        return $sections;
    }

    /**
     * @param list<string> $lines
     */
    private function step(int $number, string $title, array $lines): PlanStep
    {
        $body = [];
        $handoffs = [];

        foreach ($lines as $line) {
            if (preg_match(self::HANDOFF, $line) === 1) {
                $handoffs[] = (string) preg_replace(self::HANDOFF_LABEL, '', $line);
            } elseif ($handoffs !== []) {
                $handoffs[array_key_last($handoffs)] .= "\n" . $line;
            } else {
                $body[] = $line;
            }
        }

        return new PlanStep($number, $title, $this->goal($body), trim(implode("\n", $body)), $this->isOpen($handoffs));
    }

    /**
     * @param list<string> $handoffs
     */
    private function isOpen(array $handoffs): bool
    {
        foreach ($handoffs as $handoff) {
            if (preg_match(self::OPEN_HANDOFF, trim($handoff)) !== 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<string> $body
     */
    private function goal(array $body): string
    {
        $goal = [];

        foreach ($body as $line) {
            if ($goal === []) {
                if (preg_match('/^- (?:\*\*)?Goal(?:\*\*)?:(?:\*\*)?(.*)$/', $line, $matches) === 1) {
                    $goal[] = trim($matches[1]);
                }

                continue;
            }

            if (preg_match('/^\s+\S/', $line) !== 1) {
                break;
            }

            $goal[] = trim($line);
        }

        return trim(implode(' ', $goal));
    }
}
