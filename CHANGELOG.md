# Changelog

Hachibu follows [semantic versioning](https://semver.org) from 1.0.0. Until then, a minor version may change commands, `hachibu.json` or the log format, and says so here.

## 0.1.0 (2026-12-28)

First public beta.

- `run` and `explain`: a deterministic score picks one of five effort levels and says why.
- Claude Code and Codex adapters, with token usage read from their session files.
- Shadow mode (default) logs the level hachibu would pick; apply mode uses it.
- Automatic mode: a Claude Code plugin sets the effort at every message; `decide` and `record` let other agents do the same.
- `rate`, `report` and `calibrate`: outcomes, token usage, and threshold changes proposed from them.
- Plan steps: `next` scores the first open step of `PLAN.md`.
- `init` and `doctor`: starter config and read-only checks.

Known limits: the default weights and thresholds are estimates, and `calibrate` has not been validated on enough real runs yet.
