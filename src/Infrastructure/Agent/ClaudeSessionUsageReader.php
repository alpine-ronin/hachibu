<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Infrastructure\Agent;

use AlpineRonin\Hachibu\Domain\Usage;

final readonly class ClaudeSessionUsageReader
{
    public function __construct(private string $configDir)
    {
    }

    public static function fromEnvironment(): self
    {
        $configured = getenv('CLAUDE_CONFIG_DIR');

        if (is_string($configured) && $configured !== '') {
            return new self($configured);
        }

        return new self(rtrim((string) (getenv('HOME') ?: sys_get_temp_dir()), '/') . '/.claude');
    }

    public function read(string $sessionId): ?Usage
    {
        $files = [
            ...(glob(sprintf('%s/projects/*/%s.jsonl', $this->configDir, $sessionId)) ?: []),
            ...(glob(sprintf('%s/projects/*/%s/subagents/*.jsonl', $this->configDir, $sessionId)) ?: []),
        ];

        if ($files === []) {
            return null;
        }

        $messages = [];
        $models = [];

        foreach ($files as $file) {
            foreach ($this->lines($file) as $entry) {
                $message = $entry['message'] ?? null;

                if (!is_array($message) || !is_array($message['usage'] ?? null)) {
                    continue;
                }

                $id = (string) ($message['id'] ?? ($entry['uuid'] ?? 'line-' . count($messages)));
                $messages[$file . '#' . $id] = $message['usage'];

                if (isset($message['model']) && is_string($message['model'])) {
                    $models[$message['model']] = ($models[$message['model']] ?? 0) + 1;
                }
            }
        }

        if ($messages === []) {
            return null;
        }

        $input = 0;
        $output = 0;
        $cacheRead = 0;
        $cacheCreation = 0;

        foreach ($messages as $usage) {
            $input += (int) ($usage['input_tokens'] ?? 0);
            $output += (int) ($usage['output_tokens'] ?? 0);
            $cacheRead += (int) ($usage['cache_read_input_tokens'] ?? 0);
            $cacheCreation += (int) ($usage['cache_creation_input_tokens'] ?? 0);
        }

        arsort($models);

        return new Usage($input, $output, $cacheRead, $cacheCreation, array_key_first($models));
    }

    /**
     * @return \Generator<array<string, mixed>>
     */
    private function lines(string $file): \Generator
    {
        $handle = fopen($file, 'rb');

        if ($handle === false) {
            return;
        }

        while (($line = fgets($handle)) !== false) {
            $decoded = json_decode($line, true);

            if (is_array($decoded)) {
                yield $decoded;
            }
        }

        fclose($handle);
    }
}
