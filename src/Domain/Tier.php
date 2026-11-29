<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Domain;

enum Tier: string
{
    case S = 'S';
    case M = 'M';
    case L = 'L';

    public static function fromName(string $name): self
    {
        return self::tryFrom(strtoupper(trim($name)))
            ?? throw new \InvalidArgumentException(sprintf('Unknown tier "%s", expected S, M or L.', $name));
    }
}
