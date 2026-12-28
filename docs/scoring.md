# How hachibu decides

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

## Working from a plan

When the whole task is `next`, `go`, `continue` or `suivant`, hachibu scores the plan step it stands for: the first `## Step N: title` section of `PLAN.md` (repository root) whose `- Handoff` line is missing, empty, a `<placeholder>` or starts with "not started".

- The intent comes from the title and the `- Goal:` line, the scope from the whole step. The handoff is left out.
- The agent still receives your text unchanged.
- `--step=N` scores that step instead, to resume or rerun it. If the number appears more than once, the last one wins.
- With no plan or no open step, the text itself is scored, and the output says so.

## Calibrate

`hachibu calibrate` reads the apply-mode runs logged under the current thresholds (shadow runs and `--level` overrides are left out, since the thresholds did not choose their level; so are runs scored under other thresholds or logged before runs recorded them, so calibrating twice on the same log moves nothing the second time; so are runs with no test result, no rating and no escalation, which say nothing about their level) and, for each level with 10+ runs, proposes moving one threshold by 5 points:

- success rate of 90% or more (tests pass, or rated `ok`/`too-high`, and not escalated): the threshold under the level rises, so its easiest tasks drop one level;
- failure rate (tests fail or rated `too-low`) or escalation rate over 30%: the threshold above the level drops, so its hardest tasks move up one level.

Two levels pulling one threshold in opposite directions, or a move that would leave a level narrower than 5 points, are skipped and reported. The default is a dry run; `--apply` rewrites only `thresholds` in `hachibu.json`, so the change is reviewed in git.
