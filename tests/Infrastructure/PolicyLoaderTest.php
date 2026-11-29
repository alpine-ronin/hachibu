<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Infrastructure;

use AlpineRonin\Hachibu\Infrastructure\Config\PolicyLoader;
use PHPUnit\Framework\TestCase;

final class PolicyLoaderTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/hachibu-test-' . bin2hex(random_bytes(4));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        if (is_file($this->path())) {
            unlink($this->path());
        }

        rmdir($this->root);
    }

    public function testWriteThresholdsKeepsTheOtherKeysAndEmptyObjects(): void
    {
        file_put_contents($this->path(), '{"mode": "apply", "thresholds": [20, 40, 60, 80], "adapters": {"claude-code": {"models": {}}}}');

        (new PolicyLoader())->writeThresholds($this->root, [20, 45, 60, 80]);

        self::assertSame(
            "{\n    \"mode\": \"apply\",\n    \"thresholds\": [\n        20,\n        45,\n        60,\n        80\n    ],\n    \"adapters\": {\n        \"claude-code\": {\n            \"models\": {}\n        }\n    }\n}\n",
            file_get_contents($this->path()),
        );
        self::assertSame([20, 45, 60, 80], (new PolicyLoader())->load($this->root)->thresholds);
    }

    public function testWriteThresholdsCreatesTheFileWhenMissing(): void
    {
        (new PolicyLoader())->writeThresholds($this->root, [25, 40, 60, 80]);

        self::assertSame([25, 40, 60, 80], (new PolicyLoader())->load($this->root)->thresholds);
    }

    private function path(): string
    {
        return $this->root . '/' . PolicyLoader::FILENAME;
    }
}
