<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Console\Command;

use AlpineRonin\Hachibu\Console\Command;
use AlpineRonin\Hachibu\Console\Input;
use AlpineRonin\Hachibu\Console\Kernel;
use AlpineRonin\Hachibu\Console\Output;
use AlpineRonin\Hachibu\Console\RecordRequest;

final class RecordCommand implements Command
{
    private const PROTOCOL = 1;

    /**
     * @param resource $stdin
     */
    public function __construct(private readonly Kernel $kernel, private $stdin = STDIN)
    {
    }

    public function name(): string
    {
        return 'record';
    }

    public function summary(): string
    {
        return 'Log one answered message, for agent integrations (JSON in, JSON out)';
    }

    public function usage(): string
    {
        return <<<'TXT'
              echo '{"run": "r_t1abc", "usage": {"input": 12, "output": 340}}' | hachibu record

            Input, one JSON object on stdin
              run              "run" of the answer hachibu decide gave for this message
              usage            optional, tokens of this message only: input, output, cache_read, cache_creation, model
              duration_s       optional, seconds the agent worked on it

            Runs test_command when files changed since the run's previous message, so it can take as long as your tests:
            call it in the background.

            Output
              tests            "pass", "fail", or "none" when not run or when files changed meanwhile
            TXT;
    }

    /**
     * @return list<string>
     */
    public function valueOptions(): array
    {
        return [];
    }

    public function execute(Input $input, Output $output): int
    {
        $request = RecordRequest::fromJson((string) stream_get_contents($this->stdin));
        $tests = $this->kernel->recordMessage()->finish($request->run, $request->usage, $request->durationSeconds);
        $output->json(['protocol' => self::PROTOCOL, 'tests' => $tests]);

        return 0;
    }
}
