import { expect, test } from 'claude-code/testing'

const STEP = { index: 0, model: 'claude-opus-5-6', effort: 'xhigh', messageCount: 1 } as const

type Answer = { mode: string; level: string | null; native_effort: string | null; effort: string | null; run: string | null }

const APPLY: Answer = { mode: 'apply', level: 'E1', native_effort: 'low', effort: 'low', run: 'r1' }

function ran(answer: Answer) {
  return {
    value: {
      exitCode: 0,
      stdout: JSON.stringify(answer),
      stderr: '',
      isStdoutTruncated: false,
      isStderrTruncated: false,
    },
  }
}

for (const { name, answer, agentId, sent } of [
  { name: 'apply mode sets the effort', answer: APPLY, agentId: undefined, sent: 'low' },
  { name: 'shadow mode leaves the effort', answer: { ...APPLY, mode: 'shadow', effort: null }, agentId: undefined, sent: 'xhigh' },
  { name: 'a subagent keeps its own effort', answer: APPLY, agentId: 'a1', sent: 'xhigh' },
]) {
  test(name, async ($, on) => {
    let effort: unknown
    on('session.id', () => ({ value: 's1' }))
    on('process.run', () => ran(answer))
    on('ui.status', () => ({ value: undefined }))
    on('turn.start', (_, e) => ({ turnId: e.turnId }))
    on('turn.step', async function* (_, e) {
      effort = e.effort
      yield { kind: 'text', index: 0, text: 'ok' }
      return { turnId: e.turnId, index: e.index, answer: 'ok', toolUses: [], stopReason: 'end_turn', usage: null }
    })

    await $.turn.start({ turnId: 't1', text: 'fix typo in README.md' })
    for await (const _ of $.turn.step({ ...STEP, turnId: 't1', agentId })) {
    }

    expect(effort).toBe(sent)
  })
}

test('each message sends the level of the one before', async ($, on) => {
  const requests: string[] = []
  on('session.id', () => ({ value: 's1' }))
  on('process.run', (_, e) => {
    requests.push(JSON.parse(e.init?.stdin ?? '{}').previous_level)
    return ran(APPLY)
  })
  on('ui.status', () => ({ value: undefined }))
  on('turn.start', (_, e) => ({ turnId: e.turnId }))

  await $.turn.start({ turnId: 't1', text: 'fix typo in README.md' })
  await $.turn.start({ turnId: 't2', text: 'ok' })

  expect(requests).toEqual([null, 'E1'])
})

test('a missing hachibu does not stop the turn', async ($, on) => {
  on('session.id', () => ({ value: 's1' }))
  on('process.run', () => {
    throw new Error('ENOENT')
  })
  on('ui.status', () => ({ value: undefined }))
  on('turn.start', (_, e) => ({ turnId: e.turnId }))

  expect(await $.turn.start({ turnId: 't1', text: 'hello' })).toEqual({ turnId: 't1' })
})

for (const { name, answer, shown } of [
  { name: 'a scored message', answer: APPLY, shown: 'E1 low' },
  { name: 'shadow mode', answer: { ...APPLY, mode: 'shadow', effort: null }, shown: 'E1 low (shadow)' },
  {
    name: 'a message with nothing to score',
    answer: { mode: 'apply', level: null, native_effort: null, effort: null, run: null },
    shown: 'nothing to score, effort unchanged',
  },
  {
    name: 'a project without config',
    answer: { mode: 'off', level: null, native_effort: null, effort: null, run: null },
    shown: undefined,
  },
]) {
  test(`the status line of ${name}`, async ($, on) => {
    const statuses: unknown[] = []
    on('session.id', () => ({ value: 's1' }))
    on('process.run', () => ran(answer))
    on('ui.status', (_, e) => {
      statuses.push(e.text)
      return { value: undefined }
    })
    on('turn.start', (_, e) => ({ turnId: e.turnId }))

    await $.turn.start({ turnId: 't1', text: 'hello' })

    expect(statuses).toEqual([shown])
  })
}

const USAGE = {
  input_tokens: 1,
  output_tokens: 20,
  cache_read_input_tokens: 300,
  cache_creation_input_tokens: 4000,
  model: 'claude-opus-5-6',
}

for (const { name, run, recorded } of [
  {
    name: 'the tokens of a message and its subagents are recorded in its run',
    run: 'r1',
    recorded: [
      {
        run: 'r1',
        usage: { input: 2, output: 40, cache_read: 600, cache_creation: 8000, model: 'claude-opus-5-6' },
        duration_s: 2,
      },
    ],
  },
  { name: 'a message without a run is not recorded', run: null, recorded: [] },
]) {
  test(name, async ($, on) => {
    const records: unknown[] = []
    on('session.id', () => ({ value: 's1' }))
    on('session.waitUntil', () => ({ value: undefined }))
    on('process.run', (_, e) => {
      if (e.argv[1] === 'record') {
        records.push(JSON.parse(e.init?.stdin ?? '{}'))
      }
      return ran({ ...APPLY, run })
    })
    on('ui.status', () => ({ value: undefined }))
    on('turn.start', (_, e) => ({ turnId: e.turnId }))
    on('turn.step', async function* (_, e) {
      yield { kind: 'text', index: 0, text: 'ok' }
      return { turnId: e.turnId, index: e.index, answer: 'ok', toolUses: [], stopReason: 'end_turn', usage: USAGE }
    })
    on('turn.complete', () => ({ text: 'ok' }))

    await $.turn.start({ turnId: 't1', text: 'fix typo in README.md' })
    for (const agentId of [undefined, 'a1']) {
      for await (const _ of $.turn.step({ ...STEP, turnId: 't1', agentId })) {
      }
    }
    await $.turn.complete({ turnId: 't1', answer: 'ok', durationMs: 1900, isAborted: false, reason: 'answer' })

    expect(records).toEqual(recorded)
  })
}
