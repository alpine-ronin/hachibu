<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Console;

use AlpineRonin\Hachibu\Console\Input;
use PHPUnit\Framework\TestCase;

final class InputTest extends TestCase
{
    public function testParsesArgumentsFlagsAndValues(): void
    {
        $input = Input::parse(['--level', 'E3', 'fix', '--apply', 'the', '--agent=claude-code', 'bug'], ['level', 'agent']);

        self::assertSame('fix the bug', $input->joinedArguments());
        self::assertSame('E3', $input->option('level'));
        self::assertSame('claude-code', $input->option('agent'));
        self::assertTrue($input->has('apply'));
        self::assertFalse($input->has('shadow'));
    }

    public function testDoubleDashStopsOptionParsing(): void
    {
        $input = Input::parse(['--', '--not-an-option'], []);

        self::assertSame('--not-an-option', $input->joinedArguments());
    }

    public function testValueOptionWithoutValueFails(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Input::parse(['--level'], ['level']);
    }
}
