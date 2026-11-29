<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Domain;

use AlpineRonin\Hachibu\Domain\Port\RepoContext;

final readonly class ScopeResolver
{
    private const MAX_CANDIDATES = 50;
    private const NON_CODE_EXTENSIONS = ['md', 'txt', 'rst', 'json', 'yml', 'yaml', 'lock', 'xml', 'toml', 'ini', 'csv', 'svg', 'png', 'jpg', 'jpeg', 'gif', 'env', 'dist', 'neon'];

    /**
     * @return list<string>
     */
    public function tokens(Task $task): array
    {
        $text = $task->text;
        $tokens = [];

        if (preg_match_all('/`([^`]+)`/', $text, $matches) > 0) {
            foreach ($matches[1] as $quoted) {
                $tokens[] = trim($quoted);
            }
        }

        $patterns = [
            '#(?<![\w./-])(?:[\w.-]+/)+[\w.-]+#u',
            '#\b[\w-]+\.[a-zA-Z][a-zA-Z0-9]{0,4}\b#u',
            '#\b[A-Z][a-z0-9]+(?:[A-Z][a-z0-9]*)+\b#u',
            '#\b[A-Z][a-z0-9]{3,}\b#u',
            '#\b[A-Z][A-Z0-9_]{3,}\b#u',
            '#\b[a-z][a-z0-9]*(?:_[a-z0-9]+)+\b#u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $text, $matches) > 0) {
                foreach ($matches[0] as $match) {
                    $tokens[] = rtrim($match, '.');
                }
            }
        }

        $tokens = array_filter($tokens, static fn (string $token): bool => mb_strlen($token) >= 3);

        return array_values(array_unique($tokens));
    }

    /**
     * @return list<string>
     */
    public function candidates(Task $task, RepoContext $repo): array
    {
        if (!$repo->isRepository()) {
            return [];
        }

        $tokens = $this->tokens($task);

        if ($tokens === []) {
            return [];
        }

        $files = $repo->trackedFiles();
        $found = [];
        $inDirectory = [];

        foreach ($tokens as $token) {
            $isPath = str_contains($token, '/') || preg_match('/\.[a-zA-Z][a-zA-Z0-9]{0,4}$/', $token) === 1;
            $needle = strtolower(ltrim($token, '/'));

            foreach ($files as $file) {
                $lower = strtolower($file);

                if ($isPath) {
                    $hit = $lower === $needle || str_ends_with($lower, '/' . $needle) || (str_contains($needle, '/') && str_contains($lower, $needle));
                } else {
                    $hit = strtolower(pathinfo($file, PATHINFO_FILENAME)) === $needle;

                    if (!$hit && in_array($needle, array_slice(explode('/', $lower), 0, -1), true)) {
                        $inDirectory[$file] = true;
                    }
                }

                if ($hit) {
                    $found[$file] = true;

                    if (count($found) >= self::MAX_CANDIDATES) {
                        break 2;
                    }
                }
            }
        }

        foreach (array_keys($inDirectory) as $file) {
            if (count($found) >= self::MAX_CANDIDATES) {
                break;
            }

            $found[$file] = true;
        }

        $candidates = array_map('strval', array_keys($found));
        sort($candidates);

        return $candidates;
    }

    /**
     * @param list<string> $candidates
     * @return list<string>
     */
    public function directories(array $candidates): array
    {
        $dirs = [];

        foreach ($candidates as $candidate) {
            $parts = explode('/', $candidate);
            array_pop($parts);
            $dirs[$parts === [] ? '.' : implode('/', array_slice($parts, 0, 2))] = true;
        }

        return array_map('strval', array_keys($dirs));
    }

    public static function isTestFile(string $path): bool
    {
        return preg_match('#(^|/)(tests?|spec|specs|__tests__)/#i', $path) === 1
            || preg_match('#(Test|_test|\.test|\.spec|Spec|Tests)\.[a-zA-Z0-9]+$#', $path) === 1;
    }

    public static function isCodeFile(string $path): bool
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return $extension !== '' && !in_array($extension, self::NON_CODE_EXTENSIONS, true);
    }

    /**
     * @param list<string> $candidates
     * @param list<string> $files
     * @return list<string>
     */
    public function untested(array $candidates, array $files): array
    {
        $testNames = [];

        foreach ($files as $file) {
            if (self::isTestFile($file)) {
                $testNames[] = strtolower(pathinfo($file, PATHINFO_FILENAME));
            }
        }

        $untested = [];

        foreach ($candidates as $candidate) {
            if (self::isTestFile($candidate) || !self::isCodeFile($candidate)) {
                continue;
            }

            $name = strtolower(pathinfo($candidate, PATHINFO_FILENAME));
            $covered = false;

            foreach ($testNames as $testName) {
                if (str_contains($testName, $name)) {
                    $covered = true;
                    break;
                }
            }

            if (!$covered) {
                $untested[] = $candidate;
            }
        }

        return $untested;
    }
}
