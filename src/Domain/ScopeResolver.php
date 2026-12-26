<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Domain;

use AlpineRonin\Hachibu\Domain\Port\RepoContext;

final readonly class ScopeResolver
{
    private const MAX_CANDIDATES = 50;
    private const DIRECTORY_DEPTH = 3;
    private const PATH_PATTERN = '#(?<![\w./-])(?:[\w.-]+/)+[\w.-]+#u';
    private const PATH_PLACEHOLDER = '-';
    private const NON_CODE_EXTENSIONS = ['md', 'txt', 'rst', 'json', 'yml', 'yaml', 'lock', 'xml', 'toml', 'ini', 'csv', 'svg', 'png', 'jpg', 'jpeg', 'gif', 'env', 'dist', 'neon'];

    /**
     * @return list<string>
     */
    private function tokens(string $text): array
    {
        $tokens = [];

        if (preg_match_all('/`([^`]+)`/', $text, $matches) > 0) {
            foreach ($matches[1] as $quoted) {
                $tokens[] = trim($quoted);
            }
        }

        $patterns = [
            self::PATH_PATTERN,
            '#\b[\w-]+\.[a-zA-Z][a-zA-Z0-9]{0,4}\b#u',
            '#\b[A-Z][a-z0-9]+(?:[A-Z][a-z0-9]*)+\b#u',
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

        if (preg_match_all('#\b[A-Z][a-z0-9]{3,}\b#u', $text, $matches, PREG_OFFSET_CAPTURE) > 0) {
            foreach ($matches[0] as [$word, $offset]) {
                if (!self::startsSentence($text, $offset)) {
                    $tokens[] = $word;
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

        $files = $repo->trackedFiles();
        $text = $task->scopeText();
        $paths = $this->knownPaths($text, $files);
        $textWithoutPaths = str_replace($paths, self::PATH_PLACEHOLDER, $text);
        $tokens = [...$paths, ...$this->tokens($textWithoutPaths)];

        if ($tokens === []) {
            return [];
        }

        [$inName, $inDirectory] = $this->matches($tokens, $files);
        $ranked = array_unique([...$inName, ...$inDirectory]);

        $candidates = array_slice(array_values($ranked), 0, self::MAX_CANDIDATES);
        sort($candidates);

        return $candidates;
    }

    /**
     * @param list<string> $files
     * @return list<string> longest first, so that replacing one never cuts into a longer one
     */
    private function knownPaths(string $text, array $files): array
    {
        preg_match_all(self::PATH_PATTERN, $text, $matches);
        $known = [];

        foreach (array_unique($matches[0] ?? []) as $match) {
            $path = rtrim($match, '.');

            if ($this->matches([$path], $files) !== [[], []]) {
                $known[] = $path;
            }
        }

        usort($known, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return $known;
    }

    /**
     * @param list<string> $tokens
     * @param list<string> $files
     * @return array{list<string>, list<string>}
     */
    private function matches(array $tokens, array $files): array
    {
        $inName = [];
        $inDirectory = [];

        foreach ($tokens as $token) {
            $isPath = str_contains($token, '/') || preg_match('/\.[a-zA-Z][a-zA-Z0-9]{0,4}$/', $token) === 1;
            $needle = mb_strtolower(ltrim($token, '/'));

            foreach ($files as $file) {
                $lower = mb_strtolower($file);

                if ($isPath) {
                    if ($lower === $needle || str_ends_with($lower, '/' . $needle) || (str_contains($needle, '/') && str_contains($lower, $needle))) {
                        $inName[$file] = true;
                    }

                    continue;
                }

                if (mb_strtolower(pathinfo($file, PATHINFO_FILENAME)) === $needle) {
                    $inName[$file] = true;

                    continue;
                }

                if (in_array($needle, array_slice(explode('/', $lower), 0, -1), true)) {
                    $inDirectory[$file] = true;
                }
            }
        }

        return [array_map('strval', array_keys($inName)), array_map('strval', array_keys($inDirectory))];
    }

    private static function startsSentence(string $text, int $offset): bool
    {
        return preg_match('/(?:^\s*|[.!?]\s+)$/u', substr($text, 0, $offset)) === 1;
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
            $dirs[$parts === [] ? '.' : implode('/', array_slice($parts, 0, self::DIRECTORY_DEPTH))] = true;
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
