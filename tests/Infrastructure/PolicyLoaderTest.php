<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Infrastructure;

use AlpineRonin\Hachibu\Infrastructure\Config\PolicyLoader;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function testUnknownLevelKeyFails(): void
    {
        $this->expectInvalidConfig(
            ['levels' => ['E6' => 'max']],
            'Invalid hachibu.json: adapters.claude-code.levels has an unknown key "E6", expected E1, E2, E3, E4, E5.',
        );
    }

    public function testLowercaseLevelKeyFails(): void
    {
        $this->expectInvalidConfig(
            ['levels' => ['e3' => 'high']],
            'Invalid hachibu.json: adapters.claude-code.levels has an unknown key "e3", expected E1, E2, E3, E4, E5.',
        );
    }

    public function testUnknownTierKeyFails(): void
    {
        $this->expectInvalidConfig(
            ['models' => ['XL' => 'opus']],
            'Invalid hachibu.json: adapters.claude-code.models has an unknown key "XL", expected S, M, L.',
        );
    }

    public function testEmptyModelFails(): void
    {
        $this->expectInvalidConfig(
            ['models' => ['S' => '']],
            'Invalid hachibu.json: adapters.claude-code.models.S is empty, expected a model name.',
        );
    }

    #[DataProvider('nonStringModels')]
    public function testNonStringModelFails(mixed $model, string $type): void
    {
        $this->expectInvalidConfig(
            ['models' => ['M' => $model]],
            sprintf('Invalid hachibu.json: adapters.claude-code.models.M is %s, expected a model name in quotes.', $type),
        );
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function nonStringModels(): iterable
    {
        yield 'number' => [1, 'a number'];
        yield 'boolean' => [true, 'a boolean'];
        yield 'null' => [null, 'null'];
        yield 'array' => [['opus'], 'an array'];
        yield 'object' => [['name' => 'opus'], 'an object'];
    }

    public function testValidLevelAndModelKeysLoad(): void
    {
        file_put_contents($this->path(), json_encode(['adapters' => ['claude-code' => ['levels' => ['E3' => 'max'], 'models' => ['S' => 'sonnet']]]], JSON_THROW_ON_ERROR));

        $adapter = (new PolicyLoader())->load($this->root)->adapter('claude-code');

        self::assertSame('max', $adapter['levels']['E3']);
        self::assertSame(['S' => 'sonnet'], $adapter['models']);
    }

    /**
     * @param array<string, array<string, mixed>> $adapter
     */
    private function expectInvalidConfig(array $adapter, string $message): void
    {
        file_put_contents($this->path(), json_encode(['adapters' => ['claude-code' => $adapter]], JSON_THROW_ON_ERROR));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(4);
        $this->expectExceptionMessage($message);

        (new PolicyLoader())->load($this->root);
    }

    private function path(): string
    {
        return $this->root . '/' . PolicyLoader::FILENAME;
    }
}
