<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Domain;

use AlpineRonin\Hachibu\Domain\Glob;
use PHPUnit\Framework\TestCase;

final class GlobTest extends TestCase
{
    public function testDoubleStarMatchesAnyDepthIncludingRoot(): void
    {
        self::assertTrue(Glob::matches('**/migrations/**', 'migrations/Version1.php'));
        self::assertTrue(Glob::matches('**/migrations/**', 'src/Billing/migrations/Version1.php'));
        self::assertFalse(Glob::matches('**/migrations/**', 'src/MigrationsHelper.php'));
    }

    public function testSingleStarStaysInOneSegment(): void
    {
        self::assertTrue(Glob::matches('src/*.php', 'src/Kernel.php'));
        self::assertFalse(Glob::matches('src/*.php', 'src/Domain/Level.php'));
    }

    public function testDotDirectoriesAreKept(): void
    {
        self::assertTrue(Glob::matches('.github/**', '.github/workflows/ci.yml'));
        self::assertTrue(Glob::matches('.github/**', './.github/workflows/ci.yml'));
    }
}
