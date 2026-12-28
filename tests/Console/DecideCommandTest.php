<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Console;

use AlpineRonin\Hachibu\Console\Command\DecideCommand;
use AlpineRonin\Hachibu\Console\Input;
use AlpineRonin\Hachibu\Console\Kernel;
use AlpineRonin\Hachibu\Console\Output;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DecideCommandTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/hachibu-decide-' . bin2hex(random_bytes(4));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        putenv('HACHIBU_RUN');

        if (is_file($this->root . '/.hachibu/runs.jsonl')) {
            unlink($this->root . '/.hachibu/runs.jsonl');
            rmdir($this->root . '/.hachibu');
        }

        if (is_file($this->root . '/hachibu.json')) {
            unlink($this->root . '/hachibu.json');
        }

        rmdir($this->root);
    }

    public function testAProjectWithoutConfigIsLeftAlone(): void
    {
        $answer = $this->decide('{"prompt": "migrate the database"}');

        self::assertSame('off', $answer['mode']);
        self::assertNull($answer['effort']);
    }

    public function testShadowModeShowsTheEffortWithoutSettingIt(): void
    {
        $this->configure('{"mode": "shadow"}');
        $answer = $this->decide('{"prompt": "migrate the database"}');

        self::assertSame(['E3', 'high', null], [$answer['level'], $answer['native_effort'], $answer['effort']]);
    }

    public function testApplyModeSetsTheNativeEffortOfTheRequestedAgent(): void
    {
        $this->configure('{"mode": "apply", "adapters": {"codex": {"levels": {"E4": "high"}}}}');
        $answer = $this->decide('{"prompt": "ok", "agent": "codex", "previous_level": "E4"}');

        self::assertSame(['E4', 'high'], [$answer['level'], $answer['effort']]);
    }

    public function testASessionLogsOneRunForATaskAndItsFollowUp(): void
    {
        $this->configure('{"mode": "apply"}');
        $task = $this->decide('{"prompt": "migrate the database", "session_id": "s1"}');
        $followUp = $this->decide(sprintf('{"prompt": "ok", "session_id": "s1", "previous_level": "E3", "run": "%s"}', $task['run']));

        self::assertIsString($task['run']);
        self::assertSame($task['run'], $followUp['run']);
        self::assertCount(1, file($this->root . '/.hachibu/runs.jsonl') ?: []);
    }

    public function testWithoutASessionNothingIsLogged(): void
    {
        $this->configure('{"mode": "apply"}');

        self::assertNull($this->decide('{"prompt": "migrate the database"}')['run']);
        self::assertDirectoryDoesNotExist($this->root . '/.hachibu');
    }

    public function testASessionStartedByHachibuRunIsLeftAlone(): void
    {
        $this->configure('{"mode": "apply"}');
        putenv('HACHIBU_RUN=1');

        self::assertSame('off', $this->decide('{"prompt": "migrate the database", "session_id": "s1"}')['mode']);
    }

    #[DataProvider('invalidRequests')]
    public function testAnInvalidRequestIsRefused(string $json, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $this->decide($json);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidRequests(): iterable
    {
        yield 'empty' => ['', 'Expected a JSON object on stdin'];
        yield 'not an object' => ['3', 'Expected a JSON object on stdin.'];
        yield 'no prompt' => ['{}', '"prompt" is required.'];
        yield 'wrong type' => ['{"prompt": ["a"]}', '"prompt" must be a string.'];
        yield 'unknown level' => ['{"prompt": "a", "previous_level": "E9"}', 'Unknown level "E9"'];
    }

    private function configure(string $json): void
    {
        file_put_contents($this->root . '/hachibu.json', $json);
    }

    /**
     * @return array{mode: string, level: ?string, native_effort: ?string, effort: ?string, run: ?string}
     */
    private function decide(string $json): array
    {
        $stdin = $this->stream($json);
        $stdout = $this->stream();
        (new DecideCommand(new Kernel($this->root), $stdin))->execute(new Input([], []), new Output($stdout, $stdout, false));
        rewind($stdout);

        return json_decode((string) stream_get_contents($stdout), true, 16, JSON_THROW_ON_ERROR);
    }

    /**
     * @return resource
     */
    private function stream(string $content = '')
    {
        $stream = fopen('php://memory', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, $content);
        rewind($stream);

        return $stream;
    }
}
