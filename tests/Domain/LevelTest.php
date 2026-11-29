<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Domain;

use AlpineRonin\Hachibu\Domain\Level;
use AlpineRonin\Hachibu\Domain\Tier;
use PHPUnit\Framework\TestCase;

final class LevelTest extends TestCase
{
    public function testScoreMapsToLevelThroughThresholds(): void
    {
        $thresholds = [20, 40, 60, 80];

        self::assertSame(Level::E1, Level::fromScore(0, $thresholds));
        self::assertSame(Level::E1, Level::fromScore(19, $thresholds));
        self::assertSame(Level::E2, Level::fromScore(20, $thresholds));
        self::assertSame(Level::E3, Level::fromScore(59, $thresholds));
        self::assertSame(Level::E4, Level::fromScore(60, $thresholds));
        self::assertSame(Level::E5, Level::fromScore(80, $thresholds));
        self::assertSame(Level::E5, Level::fromScore(100, $thresholds));
    }

    public function testFloorAndCap(): void
    {
        self::assertSame(Level::E4, Level::E2->atLeast(Level::E4));
        self::assertSame(Level::E5, Level::E5->atLeast(Level::E4));
        self::assertSame(Level::E2, Level::E4->atMost(Level::E2));
        self::assertSame(Level::E1, Level::E1->atMost(Level::E2));
    }

    public function testFromNameIsCaseInsensitive(): void
    {
        self::assertSame(Level::E3, Level::fromName('e3'));
    }

    public function testUnknownNameIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Level::fromName('E9');
    }

    public function testDefaultTierFollowsLevel(): void
    {
        self::assertSame(Tier::S, Level::E2->defaultTier());
        self::assertSame(Tier::M, Level::E3->defaultTier());
        self::assertSame(Tier::L, Level::E4->defaultTier());
    }
}
