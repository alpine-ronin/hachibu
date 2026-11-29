<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Domain;

use AlpineRonin\Hachibu\Domain\Intent;
use AlpineRonin\Hachibu\Domain\Level;
use AlpineRonin\Hachibu\Domain\Policy;
use PHPUnit\Framework\TestCase;

final class PolicyTest extends TestCase
{
    public function testDefaultsAreShadowMode(): void
    {
        $policy = Policy::defaults();

        self::assertTrue($policy->isShadow());
        self::assertSame(Level::E4, $policy->baselineLevel);
        self::assertSame('xhigh', $policy->adapter('claude-code')['levels']['E4']);
    }

    public function testOverridesMergeMapsAndReplaceLists(): void
    {
        $policy = Policy::fromArray([
            'mode' => 'apply',
            'thresholds' => [10, 30, 50, 70],
            'intents' => ['weights' => ['refactor' => 5]],
            'rules' => [['paths' => ['legacy/**'], 'min_level' => 'E3']],
        ]);

        self::assertFalse($policy->isShadow());
        self::assertSame([10, 30, 50, 70], $policy->thresholds);
        self::assertSame(5, $policy->intentWeight(Intent::Refactor));
        self::assertSame(25, $policy->intentWeight(Intent::Investigate));
        self::assertCount(1, $policy->rules);
    }

    public function testThresholdsMustBeAscending(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Policy::fromArray(['thresholds' => [40, 20, 60, 80]]);
    }

    public function testModeIsValidated(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Policy::fromArray(['mode' => 'yolo']);
    }

    public function testRuleNeedsAScope(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Policy::fromArray(['rules' => [['min_level' => 'E3']]]);
    }
}
