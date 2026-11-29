<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Infrastructure\Config;

use AlpineRonin\Hachibu\Domain\Policy;

final class PolicyLoader
{
    public const FILENAME = 'hachibu.json';

    public function load(string $root): Policy
    {
        $path = $root . '/' . self::FILENAME;

        if (!is_file($path)) {
            return Policy::defaults();
        }

        try {
            $data = json_decode((string) file_get_contents($path), true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \RuntimeException(sprintf('Invalid %s: %s', self::FILENAME, $exception->getMessage()), 4, $exception);
        }

        if (!is_array($data)) {
            throw new \RuntimeException(sprintf('Invalid %s: the root must be an object.', self::FILENAME), 4);
        }

        unset($data['$schema']);

        try {
            return Policy::fromArray($data);
        } catch (\InvalidArgumentException $exception) {
            throw new \RuntimeException(sprintf('Invalid %s: %s', self::FILENAME, $exception->getMessage()), 4, $exception);
        }
    }

    public function starter(): string
    {
        $starter = [
            'mode' => 'shadow',
            'default_agent' => 'claude-code',
            'test_command' => null,
            'baseline_level' => 'E4',
            'thresholds' => [20, 40, 60, 80],
            'rules' => Policy::defaultData()['rules'],
            'adapters' => Policy::defaultData()['adapters'],
        ];

        return json_encode($starter, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
    }
}
