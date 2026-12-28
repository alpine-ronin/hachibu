import type { EngineInterface, ModelEffort, Register, TurnUsage } from 'claude-code'

type Decision = {
  mode: 'off' | 'shadow' | 'apply'
  level: string | null
  native_effort: string | null
  effort: ModelEffort | null
  run: string | null
}

type Usage = {
  input: number
  output: number
  cache_read: number
  cache_creation: number
  model: string
}

const TIMEOUT_MS = 5000
// Recording a message runs the project's tests; this is the longest a plugin's command may take.
const RECORD_TIMEOUT_MS = 600_000

async function decide(
  $: EngineInterface,
  prompt: string,
  previousLevel: string | null,
  previousRun: string | null,
): Promise<Decision | null> {
  try {
    const request = {
      prompt,
      agent: 'claude-code',
      previous_level: previousLevel,
      session_id: await $.session.id(),
      run: previousRun,
    }
    const run = await $.process.run(['hachibu', 'decide'], {
      stdin: JSON.stringify(request),
      timeoutMs: TIMEOUT_MS,
    })

    if (run.exitCode !== 0) {
      $.ui.status(run.stderr.trim().slice(0, 100))
      return null
    }

    const decision = JSON.parse(run.stdout) as Decision
    $.ui.status(describe(decision))

    return decision
  } catch {
    $.ui.status('command not available, effort unchanged')
    return null
  }
}

async function record($: EngineInterface, run: string, usage: Usage | null, durationMs: number): Promise<void> {
  try {
    const result = await $.process.run(['hachibu', 'record'], {
      stdin: JSON.stringify({ run, usage, duration_s: Math.round(durationMs / 1000) }),
      timeoutMs: RECORD_TIMEOUT_MS,
    })

    if (result.exitCode !== 0) {
      $.ui.status(`run not logged: ${result.stderr.trim().slice(0, 100)}`)
    }
  } catch {
    $.ui.status('run not fully logged: the command failed or took over 10 minutes')
  }
}

function add(total: Usage | null, usage: TurnUsage): Usage {
  return {
    input: (total?.input ?? 0) + usage.input_tokens,
    output: (total?.output ?? 0) + usage.output_tokens,
    cache_read: (total?.cache_read ?? 0) + usage.cache_read_input_tokens,
    cache_creation: (total?.cache_creation ?? 0) + usage.cache_creation_input_tokens,
    model: total?.model ?? usage.model,
  }
}

// Claude Code puts the plugin's name before the text.
function describe(decision: Decision): string | undefined {
  if (decision.mode === 'off') {
    return undefined
  }

  if (decision.level === null) {
    return 'nothing to score, effort unchanged'
  }

  const suffix = decision.mode === 'shadow' ? ' (shadow)' : ''

  return `${decision.level} ${decision.native_effort ?? 'agent default'}${suffix}`
}

export const register: Register = on => {
  let previousLevel: string | null = null
  let effort: ModelEffort | null = null
  let run: string | null = null
  let usage: Usage | null = null

  on('turn.start', async ($, e, next) => {
    // A turn without text continues the previous one, at its effort.
    if (e.agentId === undefined && e.text.trim() !== '') {
      const decision = await decide($, e.text, previousLevel, run)
      previousLevel = decision?.level ?? previousLevel
      effort = decision?.effort ?? null
      run = decision?.run ?? null
    }

    return next(e)
  })

  on('turn.step', async function* ($, e, next) {
    // A request without an effort is for a model that takes none.
    const request = e.agentId !== undefined || effort === null || e.effort === undefined ? e : { ...e, effort }
    const response = yield* next(request)

    // Subagents work for the task too: their tokens count.
    if (response.usage !== null) {
      usage = add(usage, response.usage)
    }

    return response
  })

  on('turn.complete', ($, e, next) => {
    if (e.agentId === undefined) {
      if (run !== null) {
        $.session.waitUntil(record($, run, usage, e.durationMs), { label: 'hachibu record' })
      }

      usage = null
    }

    return next(e)
  })

  on('session.end', ($, e, next) => {
    previousLevel = null
    effort = null
    run = null
    usage = null

    return next(e)
  })
}
