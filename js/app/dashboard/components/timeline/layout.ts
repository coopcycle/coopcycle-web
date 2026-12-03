/**
 * Packs overlapping spans into lanes, so a row can show them stacked rather
 * than on top of each other.
 *
 * Two passes, the same algorithm the shift planning calendar uses to lay a day
 * out into side-by-side columns (js/app/admin/shift-planning/utils/date.ts):
 * greedily drop each span into the first lane free at its start time, then
 * group the spans into connected overlap clusters so every span in a cluster
 * reports the same lane count and they line up.
 *
 * Generic over the item, and over minutes rather than ISO strings, because the
 * timeline packs tasks, tours and shifts with the same code.
 */

export type Lane<T> = {
  item: T
  start: number
  end: number
  lane: number
  lanes: number
}

export function packLanes<T>(
  items: T[],
  getStart: (item: T) => number,
  getEnd: (item: T) => number,
): Lane<T>[] {

  const sorted = items
    .map(item => ({ item, start: getStart(item), end: getEnd(item) }))
    .sort((a, b) => a.start - b.start || a.end - b.end)

  // Pass 1 -- first lane whose last span has ended by this one's start.
  const laneEnds: number[] = []
  const placed = sorted.map(span => {
    let lane = laneEnds.findIndex(laneEnd => laneEnd <= span.start)

    if (lane === -1) {
      lane = laneEnds.length
      laneEnds.push(span.end)
    } else {
      laneEnds[lane] = span.end
    }

    return { ...span, lane }
  })

  // Pass 2 -- a new cluster starts where a span begins after every span of the
  // current one has ended; each cluster is as tall as its widest point.
  const result: Lane<T>[] = []
  let clusterStart = 0
  let clusterEnd = -Infinity

  const flush = (from: number, to: number) => {
    const lanes = Math.max(...placed.slice(from, to).map(p => p.lane)) + 1

    for (let i = from; i < to; i++) {
      result.push({ ...placed[i], lanes })
    }
  }

  placed.forEach((span, i) => {
    if (i > clusterStart && span.start >= clusterEnd) {
      flush(clusterStart, i)
      clusterStart = i
      clusterEnd = span.end
    } else {
      clusterEnd = Math.max(clusterEnd, span.end)
    }
  })

  if (clusterStart < placed.length) {
    flush(clusterStart, placed.length)
  }

  return result
}

/** How many lanes a packing needs. */
export function laneCount<T>(lanes: Lane<T>[]): number {
  return lanes.reduce((max, l) => Math.max(max, l.lane + 1), 0)
}
