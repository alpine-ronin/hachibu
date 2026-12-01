<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Infrastructure;

use AlpineRonin\Hachibu\Infrastructure\Log\JsonlRunLog;
use PHPUnit\Framework\TestCase;

final class JsonlRunLogTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/hachibu-log-' . bin2hex(random_bytes(4)) . '.jsonl';
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            chmod($this->path, 0o644);
            unlink($this->path);
        }
    }

    public function testMissingLogHasNoBadLines(): void
    {
        self::assertSame(0, (new JsonlRunLog($this->path))->badLines());
    }

    public function testCountsLinesThatAreNotJsonObjects(): void
    {
        file_put_contents($this->path, "{\"type\":\"run\"}\nnot json\n\n\"a string\"\n{\"type\":\"rating\"}\n");
        $log = new JsonlRunLog($this->path);

        self::assertSame(2, $log->badLines());
        self::assertCount(2, $log->entries());
    }

    public function testUnreadableLogThrowsOnBadLinesButEntriesStayEmpty(): void
    {
        file_put_contents($this->path, "{\"type\":\"run\"}\n");
        chmod($this->path, 0o000);

        $log = new JsonlRunLog($this->path);

        self::assertSame([], $log->entries());
        $this->expectException(\RuntimeException::class);
        $log->badLines();
    }
}
