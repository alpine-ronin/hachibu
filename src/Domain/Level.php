<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Domain;

enum Level: int
{
    case E1 = 1;
    case E2 = 2;
    case E3 = 3;
    case E4 = 4;
    case E5 = 5;

    /**
     * @param list<int> $thresholds
     */
    public static function fromScore(int $score, array $thresholds): self
    {
        foreach ($thresholds as $index => $threshold) {
            if ($score < $threshold) {
                return self::from($index + 1);
            }
        }

        return self::E5;
    }

    public static function fromName(string $name): self
    {
        $normalized = strtoupper(trim($name));

        foreach (self::cases() as $case) {
            if ($case->name === $normalized) {
                return $case;
            }
        }

        throw new \InvalidArgumentException(sprintf('Unknown level "%s", expected E1 to E5.', $name));
    }

    public function isHigherThan(self $other): bool
    {
        return $this->value > $other->value;
    }

    public function isLowerThan(self $other): bool
    {
        return $this->value < $other->value;
    }

    public function atLeast(self $floor): self
    {
        return $this->isLowerThan($floor) ? $floor : $this;
    }

    public function atMost(self $cap): self
    {
        return $this->isHigherThan($cap) ? $cap : $this;
    }

    public function defaultTier(): Tier
    {
        return match ($this) {
            self::E1, self::E2 => Tier::S,
            self::E3 => Tier::M,
            self::E4, self::E5 => Tier::L,
        };
    }

    public function describe(): string
    {
        return match ($this) {
            self::E1 => 'mechanical, no design',
            self::E2 => 'local change, clear spec',
            self::E3 => 'multi-file, some design',
            self::E4 => 'cross-module or risky',
            self::E5 => 'open-ended or architectural',
        };
    }
}
