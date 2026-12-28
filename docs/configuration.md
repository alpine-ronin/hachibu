# Configuration

`hachibu.json` at the repository root. Everything is optional; omitted keys keep their defaults.

```json
{
    "mode": "shadow",
    "default_agent": "claude-code",
    "test_command": "composer test",
    "baseline_level": "E4",
    "base": 25,
    "thresholds": [20, 40, 60, 80],
    "intents": {
        "weights": { "refactor": 10 },
        "keywords": { "migrate": ["migrate", "upgrade to", "port to"] }
    },
    "weights": { "no_tests": 10, "hot_file": 10, "uncertainty": 10 },
    "rules": [
        { "paths": ["**/migrations/**", "**/auth/**"], "min_level": "E4" },
        { "intents": ["docs", "rename"], "max_level": "E2", "tier": "S" }
    ],
    "adapters": {
        "claude-code": {
            "levels": { "E1": "low", "E2": "medium", "E3": "high", "E4": "xhigh", "E5": "max" },
            "models": {}
        },
        "codex": {
            "levels": { "E1": "low", "E2": "medium", "E3": "high", "E4": "xhigh", "E5": "max" },
            "models": {}
        }
    }
}
```

- `baseline_level`: the level your agent uses when hachibu does not set one. Shadow runs are counted at this level.
- `test_command`: run after each `hachibu run`, and in automatic mode after each message that changed files; its exit code is logged as `pass` or `fail`.
- `default_agent` and the keys of `adapters`: an agent hachibu knows (`claude-code` or `codex`). An unknown name (e.g. `"claude"`) is refused with an error instead of being silently ignored.
- `adapters.*.levels`: the agent's native effort per level, keyed `E1` to `E5` (exact case). An unknown key (e.g. `"E6"`, `"e3"`) or a value the agent does not know (e.g. `"hihg"`) is refused with an error instead of silently running at the agent's default.
- `adapters.*.models`: optional model per tier (`S`, `M`, `L`), e.g. `{"S": "sonnet"}`. An unknown tier (e.g. `"XL"`), an empty model name or a value that is not a string (e.g. `1`, `null`) is refused with an error. Empty by default: hachibu only changes effort unless you opt in.

## Agents

The core is agent-agnostic: an adapter maps E1 to E5 to the agent's own knobs and reads its usage. Claude Code and Codex are supported.

Codex notes:

- `--print` runs `codex exec`. Codex's own sandbox and approval settings apply.
- Codex accepts any effort name, and the supported ones depend on the model: check the model you use if you change `levels`.
- Codex cannot be given a session id, so hachibu looks for the session file created during the run. If two Codex sessions start in the same repository during a run, its tokens are logged as unmeasured rather than guessed.

## What is logged

JSON lines in `.hachibu/runs.jsonl` (gitignored by `init`), one per run, plus one per message and test result in automatic mode: level recommended and applied, score, the thresholds it was scored under, signals, agent exit code, duration, test result, and token usage read from the agent's own session file or sent by its integration. The task text is stored as a hash only (for a plan step, the hash of the step without its handoff).

Token totals include cache reads and writes, as reported by the agent.
