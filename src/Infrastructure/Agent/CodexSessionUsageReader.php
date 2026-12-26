<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Infrastructure\Agent;

use AlpineRonin\Hachibu\Domain\Usage;

/**
 * Codex cannot be given a session id, so a run is recognised by the session files that appeared while it ran.
 */
final readonly class CodexSessionUsageReader
{
    public const SOURCE_EXEC = 'exec';
    public const SOURCE_INTERACTIVE = 'cli';

    private const COUNTERS = ['input_tokens', 'cached_input_tokens', 'cache_write_input_tokens', 'output_tokens'];

    public function __construct(private string $codexHome)
    {
    }

    public static function fromEnvironment(): self
    {
        $configured = getenv('CODEX_HOME');

        if (is_string($configured) && $configured !== '') {
            return new self($configured);
        }

        return new self(rtrim((string) (getenv('HOME') ?: sys_get_temp_dir()), '/') . '/.codex');
    }

    /**
     * @return list<string>
     */
    public function sessionFiles(): array
    {
        return glob($this->codexHome . '/sessions/*/*/*/rollout-*.jsonl') ?: [];
    }

    /**
     * Returns null when no session, or more than one, could be this run: a wrong count is worse than none.
     *
     * @param list<string> $knownFiles the session files that existed before the run
     */
    public function findNewSession(array $knownFiles, string $cwd, string $source): ?string
    {
        $candidates = [];

        foreach ($this->newFiles($knownFiles) as $file) {
            $meta = $this->sessionMeta($file);
            $id = $meta['id'] ?? null;

            // A subagent's file carries the session id of the thread that started it.
            $isRoot = is_string($id) && $id === ($meta['session_id'] ?? null);

            if ($isRoot && ($meta['source'] ?? null) === $source && $this->isSameDirectory($meta['cwd'] ?? null, $cwd)) {
                $candidates[] = $id;
            }
        }

        return count($candidates) === 1 ? $candidates[0] : null;
    }

    /**
     * @param list<string> $knownFiles the session files that existed before the run
     */
    public function read(string $sessionId, array $knownFiles = []): ?Usage
    {
        $totals = array_fill_keys(self::COUNTERS, 0);
        $models = [];
        $hasUsage = false;

        foreach ($this->newFiles($knownFiles) as $file) {
            if (($this->sessionMeta($file)['session_id'] ?? null) !== $sessionId) {
                continue;
            }

            $previous = null;

            foreach ($this->lines($file) as $entry) {
                $payload = $entry['payload'] ?? null;

                if (!is_array($payload)) {
                    continue;
                }

                if (($entry['type'] ?? null) === 'turn_context' && is_string($payload['model'] ?? null)) {
                    $models[$payload['model']] = ($models[$payload['model']] ?? 0) + 1;
                }

                $info = $payload['info'] ?? null;

                if (($payload['type'] ?? null) !== 'token_count' || !is_array($info)) {
                    continue;
                }

                $current = $this->counters($info['total_token_usage'] ?? null);
                // A forked thread starts from its parent's totals: only the last response is its own.
                $spent = $previous === null
                    ? $this->counters($info['last_token_usage'] ?? null)
                    : $this->increase($previous, $current);

                foreach ($spent as $name => $tokens) {
                    $totals[$name] += $tokens;
                }

                $previous = $current;
                $hasUsage = true;
            }
        }

        if (!$hasUsage) {
            return null;
        }

        arsort($models);

        $cacheRead = $totals['cached_input_tokens'];
        $cacheWrite = $totals['cache_write_input_tokens'];
        // Codex counts cache reads and writes inside input_tokens.
        $freshInput = max(0, $totals['input_tokens'] - $cacheRead - $cacheWrite);

        return new Usage($freshInput, $totals['output_tokens'], $cacheRead, $cacheWrite, array_key_first($models));
    }

    /**
     * @param list<string> $knownFiles
     * @return list<string>
     */
    private function newFiles(array $knownFiles): array
    {
        return array_values(array_diff($this->sessionFiles(), $knownFiles));
    }

    /**
     * @return array<string, int>
     */
    private function counters(mixed $usage): array
    {
        $counters = [];

        foreach (self::COUNTERS as $name) {
            $counters[$name] = is_array($usage) ? (int) ($usage[$name] ?? 0) : 0;
        }

        return $counters;
    }

    /**
     * @param array<string, int> $previous
     * @param array<string, int> $current
     * @return array<string, int>
     */
    private function increase(array $previous, array $current): array
    {
        $increase = [];

        foreach ($current as $name => $tokens) {
            $increase[$name] = max(0, $tokens - $previous[$name]);
        }

        return $increase;
    }

    private function isSameDirectory(mixed $recorded, string $cwd): bool
    {
        if (!is_string($recorded)) {
            return false;
        }

        return $recorded === $cwd || $recorded === realpath($cwd);
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionMeta(string $file): array
    {
        foreach ($this->lines($file) as $entry) {
            $isMeta = ($entry['type'] ?? null) === 'session_meta' && is_array($entry['payload'] ?? null);

            return $isMeta ? $entry['payload'] : [];
        }

        return [];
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

        try {
            while (($line = fgets($handle)) !== false) {
                $decoded = json_decode($line, true);

                if (is_array($decoded)) {
                    yield $decoded;
                }
            }
        } finally {
            fclose($handle);
        }
    }
}
