<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Domain;

final readonly class IntentDetector
{
    private const SUFFIXES = 's|es|ed|d|ing|ion|ions|er|ers|y|ies|e|ée|és|ées|ent|ons';
    private const START_ANCHOR = '^';
    private const GAP = ' ... ';
    private const GAP_PATTERN = '(?:[^\p{L}\p{N}.!?;\n]+[\p{L}\p{N}_]+){0,3}[^\p{L}\p{N}.!?;\n]+';
    private const INTERROGATIVES = ['why', 'how', 'what', 'where', 'when', 'which', 'pourquoi', 'comment', 'quoi', 'où', 'quand', 'quel', 'quelle'];

    public function __construct(private Policy $policy)
    {
    }

    /**
     * @return array{intent: Intent, keyword: ?string}
     */
    public function detect(Task $task): array
    {
        $text = mb_strtolower($task->intentText());

        if ($this->startsWithInterrogative($text) || $task->isQuestion()) {
            return ['intent' => Intent::Investigate, 'keyword' => 'question'];
        }

        $best = null;
        $bestKeyword = null;

        foreach ($this->policy->intentKeywords as $intentName => $keywords) {
            $intent = Intent::tryFrom($intentName);

            if ($intent === null) {
                continue;
            }

            foreach ($keywords as $keyword) {
                if (!$this->contains($text, $keyword)) {
                    continue;
                }

                $word = $this->rankedWord($keyword);

                if ($best === null || $this->isBetterMatch($word, $intent, (string) $bestKeyword, $best)) {
                    $best = $intent;
                    $bestKeyword = $word;
                }
            }
        }

        return ['intent' => $best ?? Intent::Unknown, 'keyword' => $bestKeyword];
    }

    private function isBetterMatch(string $keyword, Intent $intent, string $currentKeyword, Intent $current): bool
    {
        $length = mb_strlen($keyword);
        $currentLength = mb_strlen($currentKeyword);

        if ($length !== $currentLength) {
            return $length > $currentLength;
        }

        return $this->policy->intentWeight($intent) > $this->policy->intentWeight($current);
    }

    private function contains(string $text, string $keyword): bool
    {
        $word = $this->withoutAnchor($keyword);
        $start = $word === $keyword ? '(?<![\p{L}\p{N}_])' : '^\s*';
        $suffix = sprintf('(?:%s)?', self::SUFFIXES);
        $parts = array_map(static fn (string $part): string => preg_quote($part, '/') . $suffix, explode(self::GAP, $word));
        $pattern = sprintf('/%s%s(?![\p{L}\p{N}_])/u', $start, implode(self::GAP_PATTERN, $parts));

        return preg_match($pattern, $text) === 1;
    }

    private function rankedWord(string $keyword): string
    {
        $parts = explode(self::GAP, $this->withoutAnchor($keyword));

        return $parts[array_key_last($parts)];
    }

    private function withoutAnchor(string $keyword): string
    {
        if (str_starts_with($keyword, self::START_ANCHOR)) {
            return mb_substr($keyword, 1);
        }

        return $keyword;
    }

    private function startsWithInterrogative(string $text): bool
    {
        $first = preg_split('/[^\p{L}]+/u', $text, 2, PREG_SPLIT_NO_EMPTY)[0] ?? '';

        return in_array($first, self::INTERROGATIVES, true);
    }
}
