<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Console\Command;

use AlpineRonin\Hachibu\Application\RunTask;
use AlpineRonin\Hachibu\Console\Command;
use AlpineRonin\Hachibu\Console\DecideRequest;
use AlpineRonin\Hachibu\Console\Input;
use AlpineRonin\Hachibu\Console\Kernel;
use AlpineRonin\Hachibu\Console\Output;
use AlpineRonin\Hachibu\Domain\Policy;

final class DecideCommand implements Command
{
    private const PROTOCOL = 1;
    private const MODE_OFF = 'off';

    /**
     * @param resource $stdin
     */
    public function __construct(private readonly Kernel $kernel, private $stdin = STDIN)
    {
    }

    public function name(): string
    {
        return 'decide';
    }

    public function summary(): string
    {
        return 'Pick the effort of one message, for agent integrations (JSON in, JSON out)';
    }

    public function usage(): string
    {
        return <<<'TXT'
              echo '{"prompt": "fix the import in Kernel"}' | hachibu decide

            Input, one JSON object on stdin
              prompt           the user's message
              agent            optional, agent whose native effort is returned (default: policy default_agent)
              previous_level   optional, "level" of the previous answer in the same session
              session_id       optional, the agent's session; with it, the run is logged (finish it with hachibu record)
              run              optional, "run" of the previous answer in the same session

            Output
              mode             "apply", "shadow", or "off" without hachibu.json or in a session hachibu run started
              level            E1 to E5, to send back as previous_level; null when there is nothing to score
              native_effort    the level in the agent's own words, to display
              effort           the effort to set now; null means: leave the agent's effort alone
              run              the logged run this message belongs to, for hachibu record; null when it is not logged
              reason           why, in a few words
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
        $request = DecideRequest::fromJson((string) stream_get_contents($this->stdin));

        // hachibu run already chose the effort of this session, and logs it.
        if (getenv(RunTask::ENV_MARKER) !== false) {
            return $this->off($output, 'effort already set by hachibu run');
        }

        if (!$this->kernel->isConfigured()) {
            return $this->off($output, 'no hachibu.json in this project');
        }

        $policy = $this->kernel->policy();
        $agent = $this->kernel->adapters()->get($request->agent ?? $policy->defaultAgent);
        $decision = $this->kernel->decideEffort()->decide($request->prompt, $request->previousLevel);
        $nativeEffort = $decision->level === null ? null : $agent->nativeLevel($decision->level);

        $run = $request->run;

        if ($request->sessionId === null) {
            $run = null;
        } elseif ($decision->recommendation !== null) {
            $run = $this->kernel->recordMessage()->start($decision->recommendation, $agent->name(), $nativeEffort, $request->sessionId);
        }

        $output->json([
            'protocol' => self::PROTOCOL,
            'mode' => $policy->mode,
            'level' => $decision->level?->name,
            'native_effort' => $nativeEffort,
            'effort' => $policy->mode === Policy::MODE_APPLY ? $nativeEffort : null,
            'run' => $run,
            'reason' => $decision->reason,
        ]);

        return 0;
    }

    private function off(Output $output, string $reason): int
    {
        $output->json([
            'protocol' => self::PROTOCOL,
            'mode' => self::MODE_OFF,
            'level' => null,
            'native_effort' => null,
            'effort' => null,
            'run' => null,
            'reason' => $reason,
        ]);

        return 0;
    }
}
