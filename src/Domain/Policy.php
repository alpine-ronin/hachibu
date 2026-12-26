<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Domain;

final readonly class Policy
{
    public const MODE_SHADOW = 'shadow';
    public const MODE_APPLY = 'apply';

    /**
     * @param list<int> $thresholds
     * @param array<string, list<string>> $intentKeywords
     * @param array<string, int> $intentWeights
     * @param array<string, int> $weights
     * @param list<Rule> $rules
     * @param array<string, array{levels: array<string, string>, models: array<string, string>}> $adapters
     */
    public function __construct(
        public string $mode,
        public string $defaultAgent,
        public ?string $testCommand,
        public Level $baselineLevel,
        public int $base,
        public array $thresholds,
        public array $intentKeywords,
        public array $intentWeights,
        public array $weights,
        public array $rules,
        public array $adapters,
    ) {
        if (!in_array($mode, [self::MODE_SHADOW, self::MODE_APPLY], true)) {
            throw new \InvalidArgumentException(sprintf('Unknown mode "%s", expected "shadow" or "apply".', $mode));
        }

        if (count($thresholds) !== 4) {
            throw new \InvalidArgumentException('"thresholds" must hold exactly 4 ascending numbers (E1/E2, E2/E3, E3/E4, E4/E5).');
        }

        $sorted = $thresholds;
        sort($sorted);

        if ($sorted !== $thresholds) {
            throw new \InvalidArgumentException('"thresholds" must be in ascending order.');
        }

        foreach ($adapters as $agent => $adapter) {
            self::assertLevelKeys($agent, $adapter['levels']);
            self::assertModels($agent, $adapter['models']);
        }
    }

    public function intentWeight(Intent $intent): int
    {
        return $this->intentWeights[$intent->value] ?? 0;
    }

    public function weight(string $name): int
    {
        return $this->weights[$name] ?? throw new \InvalidArgumentException(sprintf('Unknown weight "%s".', $name));
    }

    /**
     * @return array{levels: array<string, string>, models: array<string, string>}
     */
    public function adapter(string $agent): array
    {
        return $this->adapters[$agent] ?? ['levels' => [], 'models' => []];
    }

    public function isShadow(): bool
    {
        return $this->mode === self::MODE_SHADOW;
    }

    public static function defaults(): self
    {
        return self::fromArray([]);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    public static function fromArray(array $overrides): self
    {
        $data = self::merge(self::defaultData(), $overrides);

        return new self(
            (string) $data['mode'],
            (string) $data['default_agent'],
            isset($data['test_command']) && $data['test_command'] !== '' ? (string) $data['test_command'] : null,
            Level::fromName((string) $data['baseline_level']),
            (int) $data['base'],
            array_values(array_map('intval', (array) $data['thresholds'])),
            array_map(static fn (mixed $list): array => array_values(array_map(static fn (mixed $keyword): string => mb_strtolower((string) $keyword), (array) $list)), (array) $data['intents']['keywords']),
            array_map('intval', (array) $data['intents']['weights']),
            array_map('intval', (array) $data['weights']),
            array_values(array_map(static fn (mixed $rule): Rule => Rule::fromArray((array) $rule), (array) $data['rules'])),
            self::adaptersFromData((array) $data['adapters']),
        );
    }

    /**
     * @param array<array-key, mixed> $adapters
     * @return array<string, array{levels: array<string, string>, models: array<string, string>}>
     */
    private static function adaptersFromData(array $adapters): array
    {
        $result = [];

        foreach ($adapters as $agent => $adapter) {
            $adapter = (array) $adapter;
            $result[(string) $agent] = [
                'levels' => array_map('strval', (array) ($adapter['levels'] ?? [])),
                'models' => self::modelNames((string) $agent, (array) ($adapter['models'] ?? [])),
            ];
        }

        return $result;
    }

    /**
     * @param array<array-key, mixed> $models
     * @return array<string, string>
     */
    private static function modelNames(string $agent, array $models): array
    {
        $names = [];

        foreach ($models as $tier => $model) {
            if (!is_string($model)) {
                throw new \InvalidArgumentException(sprintf(
                    'adapters.%s.models.%s is %s, expected a model name in quotes.',
                    $agent,
                    $tier,
                    self::jsonType($model),
                ));
            }

            $names[(string) $tier] = $model;
        }

        return $names;
    }

    private static function jsonType(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            is_bool($value) => 'a boolean',
            is_int($value), is_float($value) => 'a number',
            is_array($value) && array_is_list($value) => 'an array',
            default => 'an object',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaultData(): array
    {
        return [
            'mode' => self::MODE_SHADOW,
            'default_agent' => 'claude-code',
            'test_command' => null,
            'baseline_level' => 'E4',
            'base' => 25,
            'thresholds' => [20, 40, 60, 80],
            'intents' => [
                'weights' => [
                    'docs' => -20,
                    'rename' => -20,
                    'chore' => -15,
                    'test' => -5,
                    'bugfix' => -5,
                    'feature' => 10,
                    'refactor' => 10,
                    'migrate' => 20,
                    'investigate' => 25,
                    'unknown' => 0,
                ],
                'keywords' => [
                    'docs' => ['^typo', 'fix ... typo', 'readme', 'docs', 'documentation', 'docblock', 'phpdoc', 'changelog', 'code comment', '^document', 'coquille', 'faute'],
                    'rename' => ['rename', 'renommer', 'renomme'],
                    'chore' => ['bump', 'format', 'lint', 'cleanup', 'clean up', 'update dependenc', 'update lib', 'upgrade lib', 'update librar', 'upgrade librar', 'nettoyer', 'nettoyage'],
                    'test' => ['test', 'coverage', 'couverture'],
                    'bugfix' => ['fix', 'bug', 'broken', 'error', 'crash', 'regression', 'correct', 'corrige', 'bogue', 'erreur', 'plante', 'incohérence', 'incohérent', 'impossible d', 'ne fonctionne pas', 'ne marche pas'],
                    'feature' => ['add', 'implement', 'create', '^build', 'support', '^let', '^allow', '^translate', 'ajoute', 'implémente', 'créer', 'crée', 'nouvelle', 'nouveau'],
                    'refactor' => ['refactor', 'restructure', 'extract', 'split', 'decouple', 'simplify', 'standardize', 'standardise', 'harmonize', 'harmonise', 'adr', 'hardcod', 'refacto', 'harmoniser', 'extraire', 'découper', 'simplifier'],
                    'migrate' => ['migrate', 'migration', 'upgrade to', 'port to', 'rewrite', 'migrer', 'réécrire', 'montée de version'],
                    'investigate' => ['why', 'investigate', 'root cause', 'debug', 'figure out', 'analyze', 'analyse', 'audit', 'pourquoi', 'enquête', 'comprendre', 'analyser'],
                ],
            ],
            'weights' => [
                'scope_per_dir' => 5,
                'scope_cap' => 20,
                'no_tests' => 10,
                'hot_file' => 10,
                'hot_file_commits' => 8,
                'uncertainty' => 10,
            ],
            'rules' => [
                ['paths' => ['**/migrations/**', '**/auth/**', '**/security/**', '**/payment/**'], 'min_level' => 'E4'],
                ['intents' => ['docs', 'rename'], 'max_level' => 'E2', 'tier' => 'S'],
            ],
            'adapters' => [
                'claude-code' => [
                    'levels' => ['E1' => 'low', 'E2' => 'medium', 'E3' => 'high', 'E4' => 'xhigh', 'E5' => 'max'],
                    'models' => [],
                ],
                'codex' => [
                    'levels' => ['E1' => 'low', 'E2' => 'medium', 'E3' => 'high', 'E4' => 'xhigh', 'E5' => 'max'],
                    'models' => [],
                ],
            ],
        ];
    }

    /**
     * @param array<string, string> $levels
     */
    private static function assertLevelKeys(string $agent, array $levels): void
    {
        $names = array_map(static fn (Level $level): string => $level->name, Level::cases());

        foreach (array_keys($levels) as $key) {
            if (!in_array((string) $key, $names, true)) {
                throw new \InvalidArgumentException(sprintf(
                    'adapters.%s.levels has an unknown key "%s", expected %s.',
                    $agent,
                    $key,
                    implode(', ', $names),
                ));
            }
        }
    }

    /**
     * @param array<string, string> $models
     */
    private static function assertModels(string $agent, array $models): void
    {
        $tiers = array_map(static fn (Tier $tier): string => $tier->value, Tier::cases());

        foreach ($models as $key => $model) {
            if (!in_array((string) $key, $tiers, true)) {
                throw new \InvalidArgumentException(sprintf(
                    'adapters.%s.models has an unknown key "%s", expected %s.',
                    $agent,
                    $key,
                    implode(', ', $tiers),
                ));
            }

            if (trim($model) === '') {
                throw new \InvalidArgumentException(sprintf('adapters.%s.models.%s is empty, expected a model name.', $agent, $key));
            }
        }
    }

    /**
     * @param array<string, mixed> $base
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private static function merge(array $base, array $overrides): array
    {
        foreach ($overrides as $key => $value) {
            if (is_array($value) && isset($base[$key]) && is_array($base[$key]) && !array_is_list($value) && !array_is_list($base[$key])) {
                $base[$key] = self::merge($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }

        return $base;
    }
}
