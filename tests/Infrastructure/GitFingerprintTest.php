<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Tests\Infrastructure;

use AlpineRonin\Hachibu\Infrastructure\Git\GitRepoContext;
use AlpineRonin\Hachibu\Infrastructure\Process\ProcRunner;
use PHPUnit\Framework\TestCase;

final class GitFingerprintTest extends TestCase
{
    private string $root;
    private ProcRunner $runner;

    protected function setUp(): void
    {
        $this->runner = new ProcRunner();
        $this->root = sys_get_temp_dir() . '/hachibu-git-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/.hachibu', 0o755, true);
        $this->git('init', '--quiet');
        file_put_contents($this->root . '/.gitignore', "ignored\n");
        file_put_contents($this->root . '/tracked', 'one');
        $this->git('add', '.');
        $this->git('-c', 'user.name=t', '-c', 'user.email=t@example.org', 'commit', '--quiet', '-m', 'init');
    }

    protected function tearDown(): void
    {
        $this->runner->capture(['rm', '-rf', $this->root], sys_get_temp_dir());
    }

    public function testOnlyFilesThatCountMoveIt(): void
    {
        $clean = $this->fingerprint();
        self::assertNotNull($clean);

        file_put_contents($this->root . '/ignored', 'x');
        file_put_contents($this->root . '/.hachibu/runs.jsonl', 'x');
        self::assertSame($clean, $this->fingerprint());

        file_put_contents($this->root . '/tracked', 'edited');
        $edited = $this->fingerprint();
        self::assertNotSame($clean, $edited);

        file_put_contents($this->root . '/tracked', 'edited again');
        self::assertNotSame($edited, $this->fingerprint());
    }

    public function testAnEditInsideAnUntrackedFileMovesIt(): void
    {
        mkdir($this->root . '/new');
        file_put_contents($this->root . '/new/file', 'one');
        $before = $this->fingerprint();
        file_put_contents($this->root . '/new/file', 'longer');

        self::assertNotSame($before, $this->fingerprint());
    }

    private function fingerprint(): ?string
    {
        return (new GitRepoContext($this->runner, $this->root))->fingerprint();
    }

    private function git(string ...$arguments): void
    {
        $result = $this->runner->capture(['git', ...array_values($arguments)], $this->root);
        self::assertTrue($result->isSuccessful(), $result->stderr);
    }
}
