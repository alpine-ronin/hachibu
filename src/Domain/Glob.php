<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Domain;

final class Glob
{
    /**
     * @var array<string, string>
     */
    private static array $cache = [];

    public static function matches(string $pattern, string $path): bool
    {
        $normalized = preg_replace('#^\./#', '', str_replace('\\', '/', $path)) ?? $path;

        return preg_match(self::toRegex($pattern), $normalized) === 1;
    }

    public static function toRegex(string $pattern): string
    {
        if (isset(self::$cache[$pattern])) {
            return self::$cache[$pattern];
        }

        $regex = '';
        $length = strlen($pattern);

        for ($i = 0; $i < $length; ++$i) {
            $char = $pattern[$i];

            if ($char === '*' && ($pattern[$i + 1] ?? '') === '*') {
                if (($pattern[$i + 2] ?? '') === '/') {
                    $regex .= '(?:.*/)?';
                    $i += 2;
                } else {
                    $regex .= '.*';
                    ++$i;
                }
            } elseif ($char === '*') {
                $regex .= '[^/]*';
            } elseif ($char === '?') {
                $regex .= '[^/]';
            } else {
                $regex .= preg_quote($char, '#');
            }
        }

        return self::$cache[$pattern] = '#^' . $regex . '$#i';
    }
}
