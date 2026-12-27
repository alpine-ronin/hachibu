import type { EngineInterface, ModelEffort, Register } from 'claude-code'

type Decision = {
  mode: 'off' | 'shadow' | 'apply'
  level: string | null
  native_effort: string | null
  effort: ModelEffort | null
}

const TIMEOUT_MS = 5000

async function decide(
  $: EngineInterface,
  prompt: string,
  previousLevel: string | null,
): Promise<Decision | null> {
  try {
    const request = { prompt, agent: 'claude-code', previous_level: previousLevel }
    const run = await $.process.run(['hachibu', 'decide'], {
      stdin: JSON.stringify(request),
      timeoutMs: TIMEOUT_MS,
    })

    if (run.exitCode !== 0) {
      $.ui.status(`hachibu: ${run.stderr.trim().slice(0, 100)}`)
      return null
    }

    const decision = JSON.parse(run.stdout) as Decision
    $.ui.status(describe(decision))

    return decision
  } catch {
    $.ui.status('hachibu: not available, effort unchanged')
    return null
  }
}

function describe(decision: Decision): string | undefined {
  if (decision.level === null) {
    return undefined
  }

  const suffix = decision.mode === 'shadow' ? ' (shadow)' : ''

  return `hachibu ${decision.level} ${decision.native_effort ?? 'agent default'}${suffix}`
}

export const register: Register = on => {
  let previousLevel: string | null = null
  let effort: ModelEffort | null = null

  on('turn.start', async ($, e, next) => {
    // A turn without text continues the previous one, at its effort.
    if (e.agentId === undefined && e.text.trim() !== '') {
      const decision = await decide($, e.text, previousLevel)
      previousLevel = decision?.level ?? previousLevel
      effort = decision?.effort ?? null
    }

    return next(e)
  })

  on('turn.step', async function* ($, e, next) {
    // A request without an effort is for a model that takes none.
    if (e.agentId !== undefined || effort === null || e.effort === undefined) {
      return yield* next(e)
    }

    return yield* next({ ...e, effort })
  })

  on('session.end', ($, e, next) => {
    previousLevel = null
    effort = null

    return next(e)
  })
}
