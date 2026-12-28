# Hachibu

> 八分, from *hara hachi bu*: stop at 80%. Your coding agent rarely needs its maximum effort.

Hachibu picks the reasoning effort for each task **before** your coding agent starts, then learns from outcomes which level was actually enough. Fewer tokens, same results, every decision explained.

```
$ hachibu run "fix rounding bug in Invoice"
hachibu E2 (claude-code: medium)  score 35 · tier S · local change, clear spec
   +10 no tests found for Invoice.php
    -5 bugfix intent ("fix")
    +5 1 file in 1 dir
  apply: launching at E2 (medium)
```

## Why

- Agents default to a high effort level for everything, from a typo fix to a cross-module refactor.
- Built-in adaptive thinking decides per turn, but has no memory of what worked in *your* repo.
- An MCP tool cannot fix this: it runs inside a turn whose effort is already set. Hachibu decides at **launch time**.

## Install

Requires PHP 8.2+ and git. No runtime dependencies.

```bash
git clone https://github.com/alpine-ronin/hachibu.git
cd hachibu && composer install
ln -s "$PWD/bin/hachibu" /usr/local/bin/hachibu
```

## Quick start

```bash
cd your-project
hachibu init                                 # writes hachibu.json (shadow mode), ignores .hachibu/
hachibu explain "refactor OrderService"     # what level, and why
hachibu run "refactor OrderService"         # launch the agent, log tokens and test result
hachibu rate last ok                         # optional feedback: too-low | ok | too-high
hachibu report                               # tokens, pass rate, escalations, savings
```

## Automatic mode

Instead of typing `hachibu run`, let your agent ask hachibu at every message. A project takes part once it has a `hachibu.json`; its `mode` still decides whether the effort is only shown (`shadow`) or set (`apply`).

| Agent | Automatic effort | How |
| --- | --- | --- |
| Claude Code | every message | the plugin below |
| Codex | at launch only | `hachibu run --agent=codex "task"`: its hooks cannot change the effort |
| Any other | every message, if its hooks can set the effort | call `hachibu decide` |

Claude Code, with `hachibu` on your PATH, typed at its prompt:

```
/plugin install hachibu --marketplace alpine-ronin/hachibu
```

Then use `claude` as usual: the line under the prompt shows the level of the current message (`hachibu: E3 high`), or says that there was nothing to score. In `apply` mode it replaces the effort set with `/effort`. Subagents keep their own effort, and `models` is not used.

A message that names nothing in the repo ("yes, go on", "now add a test") never lowers the level of the task it follows. A first message with nothing to score leaves the agent's effort alone.

Automatic runs are logged, so `report`, `rate` and `calibrate` see them. A run is a task with its follow-ups: the message that chose the level starts it, the next ones add their tokens to it. Messages before anything was scored are not logged.

After a message that changed files (a commit counts), `test_command` runs in the background and the run keeps the last result. A result is dropped when files change while the tests run, so make git ignore what your tests write. As with any project hook, only open a project whose `hachibu.json` you trust. With `claude -p`, Claude Code waits 30 seconds at most for the tests before it exits.

In a session started by `hachibu run`, the plugin does nothing: `run` already set the effort and logs it.

### Integrating another agent

`hachibu decide` reads one JSON object on stdin and answers with another:

```
$ echo '{"prompt": "refactor OrderService", "agent": "claude-code", "previous_level": "E2", "session_id": "abc"}' | hachibu decide
{
    "protocol": 1,
    "mode": "apply",
    "level": "E3",
    "native_effort": "high",
    "effort": "high",
    "run": "r_t1a2b3c4d5",
    "reason": "score 50, multi-file, some design"
}
```

Set `effort` when it is not null, and send `level` back as `previous_level` with the next message of the session.

To log the run, send a `session_id`, and send `run` back with the next message. Once the message is answered, if `run` is not null, call `hachibu record` in the background (it may run the tests). `usage` holds the tokens of this message only, and can be left out:

```
$ echo '{"run": "r_t1a2b3c4d5", "usage": {"input": 8, "output": 1084, "cache_read": 85648, "cache_creation": 17532}, "duration_s": 10}' | hachibu record
```

## Shadow first, then apply

`hachibu init` starts in **shadow mode**: hachibu logs the level it *would* pick, while your agent runs at its usual default (`baseline_level`). After a week of normal work, `hachibu report` shows how many runs could have used a lower level.

Switch to `"mode": "apply"` in `hachibu.json` (or use `--apply` per run) to launch at the recommended level. The report then compares token usage per intent against your shadow baseline, once each side has at least 3 measured runs.

## Calibrate

`hachibu calibrate` reads the apply-mode runs logged under the current thresholds (shadow runs and `--level` overrides are left out, since the thresholds did not choose their level; so are runs scored under other thresholds or logged before runs recorded them, so calibrating twice on the same log moves nothing the second time; so are runs with no test result, no rating and no escalation, which say nothing about their level) and, for each level with 10+ runs, proposes moving one threshold by 5 points:

- success rate of 90% or more (tests pass, or rated `ok`/`too-high`, and not escalated): the threshold under the level rises, so its easiest tasks drop one level;
- failure rate (tests fail or rated `too-low`) or escalation rate over 30%: the threshold above the level drops, so its hardest tasks move up one level.

Two levels pulling one threshold in opposite directions, or a move that would leave a level narrower than 5 points, are skipped and reported. The default is a dry run; `--apply` rewrites only `thresholds` in `hachibu.json`, so the change is reviewed in git.

## Working from a plan

When the whole task is `next`, `go`, `continue` or `suivant`, hachibu scores the plan step it stands for: the first `## Step N: title` section of `PLAN.md` (repository root) whose `- Handoff` line is missing, empty, a `<placeholder>` or starts with "not started".

- The intent comes from the title and the `- Goal:` line, the scope from the whole step. The handoff is left out.
- The agent still receives your text unchanged.
- `--step=N` scores that step instead, to resume or rerun it. If the number appears more than once, the last one wins.
- With no plan or no open step, the text itself is scored, and the output says so.

## How it decides

A deterministic score from 0 to 100, mapped to five neutral levels:

| Level | Meaning | Claude Code | Codex |
| --- | --- | --- | --- |
| E1 | mechanical, no design | `low` | `low` |
| E2 | local change, clear spec | `medium` | `medium` |
| E3 | multi-file, some design | `high` | `high` |
| E4 | cross-module or risky | `xhigh` | `xhigh` |
| E5 | open-ended or architectural | `max` | `max` |

Signals, all independent of language and framework:

| Signal | Source | Default weight |
| --- | --- | --- |
| Intent | keywords in the task, English and French (fix, rename, refactor, migrate, why...) | -20 to +25 |
| Scope | files and symbols named in the task, resolved with `git ls-files` | +5 per directory, max +20 |
| No tests | no test file found for a touched source file | +10 |
| Hot file | 8+ commits in the last 90 days | +10 |
| Uncertainty | nothing in the task matches the repo, or no git repo | +10 |

A keyword matches whole words plus common English and French endings. A keyword starting with `^` matches only at the start of the task: `"^document"` catches "Document the CLI" but not "fix the document upload". `" ... "` allows up to three words in between: `"fix ... typo"` catches "fix a small typo" but not "a typo in a key is ignored".

Then **rules** apply floors and caps: by default, anything under `migrations/`, `auth/`, `security/` or `payment/` gets at least E4, and docs or rename tasks are capped at E2.

## Configuration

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

## What is logged

JSON lines in `.hachibu/runs.jsonl` (gitignored by `init`), one per run, plus one per message and test result in automatic mode: level recommended and applied, score, the thresholds it was scored under, signals, agent exit code, duration, test result, and token usage read from the agent's own session file or sent by its integration. The task text is stored as a hash only (for a plan step, the hash of the step without its handoff).

Token totals include cache reads and writes, as reported by the agent.

## Commands

| Command | Purpose |
| --- | --- |
| `hachibu run [--agent] [--level] [--step=N] [--apply\|--shadow] [--print] [--no-test] [--dry-run] "task"` | score, launch, log |
| `hachibu explain [--step=N] [--json] "task"` | show the decision without launching |
| `hachibu decide` | effort of one message, JSON in and out, for agent integrations |
| `hachibu record` | log one answered message, JSON in and out, for agent integrations |
| `hachibu rate <run-id\|last> too-low\|ok\|too-high` | explicit feedback |
| `hachibu report [--since=30d] [--json]` | usage and savings |
| `hachibu calibrate [--dry-run\|--apply] [--json]` | propose threshold moves from outcomes; `--apply` writes them to `hachibu.json` |
| `hachibu init [--force]` | starter config |
| `hachibu doctor` | read-only checks: config, agents installed, `test_command`, `.hachibu/` ignored by git, run log and runs `calibrate` can use; exits 4 on a config error, 1 on another failure |

`run` exits with the agent's own exit code, `3` if the agent is not installed, `4` for an invalid `hachibu.json`.

## Agents

The core is agent-agnostic: an adapter maps E1 to E5 to the agent's own knobs and reads its usage. Claude Code and Codex are supported; a Gemini CLI adapter is next.

Codex notes:

- `--print` runs `codex exec`. Codex's own sandbox and approval settings apply.
- Codex accepts any effort name, and the supported ones depend on the model: check the model you use if you change `levels`.
- Codex cannot be given a session id, so hachibu looks for the session file created during the run. If two Codex sessions start in the same repository during a run, its tokens are logged as unmeasured rather than guessed.

## Roadmap

1. **v0.1, measure**: run, explain, report, rate, shadow mode, Claude Code adapter.
2. **v0.2, calibrate**: `hachibu calibrate` proposes threshold changes from outcomes.
3. **v0.3, multi-agent**: Codex and Gemini adapters, `hachibu doctor`.
4. **v0.4, delegate**: MCP server (`recommend_effort`, `report_outcome`) for orchestrators that spawn sub-agents.
5. **v1.0, team**: budgets and aggregated reports.

## Development

```bash
composer install
composer test
claude plugin test integrations/claude-code
```
