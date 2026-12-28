# Hachibu

[![CI](https://github.com/alpine-ronin/hachibu/actions/workflows/ci.yml/badge.svg)](https://github.com/alpine-ronin/hachibu/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue)](LICENSE)
![PHP 8.2+](https://img.shields.io/badge/php-8.2%2B-777bb4)

> 八分, from *hara hachi bu*: stop at 80%. Your coding agent rarely needs its maximum effort.

Hachibu picks the reasoning effort of each task **before** your coding agent starts, explains why, and learns from the outcomes which level was enough. It works with Claude Code and Codex, and makes no LLM or network call of its own.

```
$ hachibu run "fix rounding bug in Invoice"
hachibu E2 (claude-code: medium)  score 35 · tier S · local change, clear spec
   +10 no tests found for Invoice.php
    -5 bugfix intent ("fix")
    +5 1 file in 1 dir
  apply: launching at E2 (medium)
```

> **Beta.** Commands, `hachibu.json` and the log format may change before 1.0. The default weights and thresholds are estimates, and calibration has not been validated on enough real runs yet: start in shadow mode, which never changes your agent's effort.

## Why

- Agents default to a high effort level for everything, from a typo fix to a cross-module refactor.
- Built-in adaptive thinking decides per turn, but has no memory of what worked in *your* repo.
- An MCP tool cannot fix this: it runs inside a turn whose effort is already set. Hachibu decides at **launch time**.

## Install

Requires git and PHP 8.2+ with `mbstring`.

```bash
curl -fLO https://github.com/alpine-ronin/hachibu/releases/download/v0.1.0/hachibu.phar
chmod +x hachibu.phar && sudo mv hachibu.phar /usr/local/bin/hachibu
hachibu --version
```

Or from source, with no dependency to install:

```bash
git clone https://github.com/alpine-ronin/hachibu.git
sudo ln -s "$PWD/hachibu/bin/hachibu" /usr/local/bin/hachibu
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

With Claude Code, a plugin sets the effort at every message, without `hachibu run`. Type this at its prompt:

```
/plugin install hachibu --marketplace alpine-ronin/hachibu
```

See [automatic mode](docs/automatic-mode.md), which also covers other agents.

## Shadow first, then apply

`hachibu init` starts in **shadow mode**: hachibu logs the level it *would* pick, while your agent runs at its usual default (`baseline_level`). After a week of normal work, `hachibu report` shows how many runs could have used a lower level.

Switch to `"mode": "apply"` in `hachibu.json` (or use `--apply` per run) to launch at the recommended level. The report then compares token usage per intent against your shadow baseline, once each side has at least 3 measured runs.

Once a level has 10 usable runs, `hachibu calibrate` proposes threshold changes from their outcomes ([how](docs/scoring.md#calibrate)).

## Levels

A deterministic score from 0 to 100 (intent, files named, missing tests, recent churn) maps to five levels:

| Level | Meaning | Claude Code | Codex |
| --- | --- | --- | --- |
| E1 | mechanical, no design | `low` | `low` |
| E2 | local change, clear spec | `medium` | `medium` |
| E3 | multi-file, some design | `high` | `high` |
| E4 | cross-module or risky | `xhigh` | `xhigh` |
| E5 | open-ended or architectural | `max` | `max` |

[How hachibu decides](docs/scoring.md) lists every signal and rule.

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

## Documentation

- [How hachibu decides](docs/scoring.md): signals, rules, plan steps, calibration
- [Automatic mode](docs/automatic-mode.md): the Claude Code plugin, integrating another agent
- [Configuration](docs/configuration.md): `hachibu.json`, agents, what is logged

## Roadmap

- Gemini CLI adapter
- MCP server (`recommend_effort`, `report_outcome`) for orchestrators that spawn sub-agents
- Budgets and aggregated reports for teams

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Changes are listed in [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](LICENSE)
