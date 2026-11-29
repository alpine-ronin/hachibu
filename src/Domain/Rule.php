<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Domain;

final readonly class Rule
{
    /**
     * @param list<string> $paths
     * @param list<Intent> $intents
     */
    public function __construct(
        public array $paths = [],
        public array $intents = [],
        public ?Level $minLevel = null,
        public ?Level $maxLevel = null,
        public ?Tier $tier = null,
    ) {
        if ($paths === [] && $intents === []) {
            throw new \InvalidArgumentException('A rule needs at least "paths" or "intents".');
        }
    }

    /**
     * @param list<string> $candidates
     */
    public function appliesTo(Intent $intent, array $candidates): bool
    {
        if ($this->intents !== [] && !in_array($intent, $this->intents, true)) {
            return false;
        }

        if ($this->paths === []) {
            return true;
        }

        foreach ($candidates as $candidate) {
            foreach ($this->paths as $pattern) {
                if (Glob::matches($pattern, $candidate)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function describe(): string
    {
        $scope = [];

        if ($this->paths !== []) {
            $scope[] = 'paths ' . implode(', ', $this->paths);
        }

        if ($this->intents !== []) {
            $scope[] = 'intent ' . implode('|', array_map(static fn (Intent $intent): string => $intent->value, $this->intents));
        }

        $effects = [];

        if ($this->minLevel !== null) {
            $effects[] = 'min ' . $this->minLevel->name;
        }

        if ($this->maxLevel !== null) {
            $effects[] = 'max ' . $this->maxLevel->name;
        }

        if ($this->tier !== null) {
            $effects[] = 'tier ' . $this->tier->value;
        }

        return implode(' and ', $scope) . ': ' . implode(', ', $effects);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            array_values(array_map('strval', (array) ($data['paths'] ?? []))),
            array_values(array_map(static fn (mixed $intent): Intent => Intent::fromName((string) $intent), (array) ($data['intents'] ?? []))),
            isset($data['min_level']) ? Level::fromName((string) $data['min_level']) : null,
            isset($data['max_level']) ? Level::fromName((string) $data['max_level']) : null,
            isset($data['tier']) ? Tier::fromName((string) $data['tier']) : null,
        );
    }
}
