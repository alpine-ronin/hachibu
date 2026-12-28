# Automatic mode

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

## Integrating another agent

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
