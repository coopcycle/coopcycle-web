import { laneCount, packLanes } from '../layout'

type Span = { id: string; start: number; end: number }

const pack = (spans: Span[]) =>
  packLanes(spans, s => s.start, s => s.end)

// Throws rather than returning undefined, so a span going missing fails with
// its own name rather than as a null dereference three lines later.
const laneOf = (result: ReturnType<typeof pack>, id: string) => {
  const found = result.find(l => l.item.id === id)

  if (!found) {
    throw new Error(`packLanes dropped the span "${id}"`)
  }

  return found
}

describe('packLanes', () => {

  it('gives an empty list an empty packing', () => {
    expect(pack([])).toEqual([])
    expect(laneCount(pack([]))).toBe(0)
  })

  it('keeps disjoint spans in one lane', () => {
    const result = pack([
      { id: 'a', start: 0, end: 60 },
      { id: 'b', start: 60, end: 120 },
      { id: 'c', start: 180, end: 240 },
    ])

    expect(result.every(l => l.lane === 0)).toBe(true)
    expect(result.every(l => l.lanes === 1)).toBe(true)
  })

  it('treats touching spans as not overlapping', () => {
    // b starts exactly when a ends -- they can share a lane
    const result = pack([
      { id: 'a', start: 0, end: 60 },
      { id: 'b', start: 60, end: 120 },
    ])

    expect(laneCount(result)).toBe(1)
  })

  it('stacks overlapping spans', () => {
    const result = pack([
      { id: 'a', start: 0, end: 120 },
      { id: 'b', start: 60, end: 180 },
    ])

    expect(laneOf(result, 'a').lane).toBe(0)
    expect(laneOf(result, 'b').lane).toBe(1)
    expect(result.every(l => l.lanes === 2)).toBe(true)
  })

  it('stacks a span nested inside another', () => {
    const result = pack([
      { id: 'outer', start: 0, end: 600 },
      { id: 'inner', start: 120, end: 180 },
    ])

    expect(laneCount(result)).toBe(2)
    expect(laneOf(result, 'outer').lanes).toBe(2)
  })

  it('reuses a lane once it is free again', () => {
    const result = pack([
      { id: 'a', start: 0, end: 60 },
      { id: 'b', start: 30, end: 90 },
      { id: 'c', start: 60, end: 120 },
    ])

    // c does not overlap a, so it drops back into lane 0
    expect(laneOf(result, 'c').lane).toBe(0)
    expect(laneCount(result)).toBe(2)
  })

  it('sizes each overlap cluster independently', () => {
    const result = pack([
      // a three-deep pile early on
      { id: 'a', start: 0, end: 90 },
      { id: 'b', start: 10, end: 90 },
      { id: 'c', start: 20, end: 90 },
      // a lone span much later, in no cluster of its own
      { id: 'z', start: 600, end: 660 },
    ])

    expect(laneOf(result, 'a').lanes).toBe(3)
    expect(laneOf(result, 'z').lanes).toBe(1)
    expect(laneOf(result, 'z').lane).toBe(0)
  })

  it('carries a chained overlap through one cluster', () => {
    // a-b overlap, b-c overlap, a-c do not: still one cluster, two lanes
    const result = pack([
      { id: 'a', start: 0, end: 100 },
      { id: 'b', start: 50, end: 150 },
      { id: 'c', start: 120, end: 200 },
    ])

    expect(laneCount(result)).toBe(2)
    expect(result.every(l => l.lanes === 2)).toBe(true)
    expect(laneOf(result, 'c').lane).toBe(0)
  })

  it('returns every item it was given, with its span', () => {
    const spans = [
      { id: 'a', start: 10, end: 20 },
      { id: 'b', start: 5, end: 30 },
    ]
    const result = pack(spans)

    expect(result).toHaveLength(2)
    expect(laneOf(result, 'a').start).toBe(10)
    expect(laneOf(result, 'b').end).toBe(30)
  })

  it('does not care what order it is given them in', () => {
    const spans = [
      { id: 'a', start: 0, end: 120 },
      { id: 'b', start: 60, end: 180 },
      { id: 'c', start: 200, end: 260 },
    ]

    const forwards = pack(spans)
    const backwards = pack([...spans].reverse())

    for (const id of [ 'a', 'b', 'c' ]) {
      expect(laneOf(backwards, id).lane).toBe(laneOf(forwards, id).lane)
      expect(laneOf(backwards, id).lanes).toBe(laneOf(forwards, id).lanes)
    }
  })
})
