<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Domain;

enum Intent: string
{
    case Docs = 'docs';
    case Rename = 'rename';
    case Chore = 'chore';
    case Test = 'test';
    case Bugfix = 'bugfix';
    case Feature = 'feature';
    case Refactor = 'refactor';
    case Migrate = 'migrate';
    case Investigate = 'investigate';
    case Unknown = 'unknown';

    public static function fromName(string $name): self
    {
        return self::tryFrom(strtolower(trim($name)))
            ?? throw new \InvalidArgumentException(sprintf('Unknown intent "%s".', $name));
    }
}
