import React from 'react'
import clsx from 'clsx'

import {
  BLOCK_HEIGHT,
  GUTTER_WIDTH,
  Geometry,
  LANE_HEIGHT,
  ROW_PADDING_Y,
  RULER_HEIGHT,
  minuteToX,
  minutesToWidth,
} from './geometry'
import { Placement, TimelineLayout } from './useTimelineLayout'

type Props = {
  geometry: Geometry
  layout: TimelineLayout
  /** Task IRIs that belong to one delivery, one group per delivery */
  groups: string[][]
  selected: string[]
}

export type Point = { x: number; y: number }

/** How far a connector runs straight out of a block before it turns. */
export const STUB = 10
/** Length of the arrowhead, measured back along the line from its tip. */
export const ARROW = 6

/** Where a mark's line leaves it, and where a line arrives at it. */
function anchorsOf(
  placement: Placement,
  layout: TimelineLayout,
  geometry: Geometry,
): { out: Point; in: Point } {

  const row = layout.rows[placement.rowIndex]
  const y = row.top + ROW_PADDING_Y + placement.lane * LANE_HEIGHT + BLOCK_HEIGHT / 2
  const left = minuteToX(geometry, placement.span.start)
  // The painted width, not the arithmetic one: a narrow window is floored to
  // MIN_BLOCK_WIDTH and a tour stop has no width at all, and in both cases the
  // line has to start where the mark actually ends on screen.
  const width = minutesToWidth(geometry, placement.span.end - placement.span.start)

  return { out: { x: left + width, y }, in: { x: left, y } }
}

/**
 * The dogleg from one mark's right edge to the next one's left edge.
 *
 * The shape a Gantt chart uses for "this one, then that one": out of the
 * finish, across, into the start. A straight line between the two centres is
 * the obvious alternative and it is the one we had -- but across rows it reads
 * as a faint diagonal scratch, it says nothing about which end came first, and
 * it crosses the blocks in between rather than going around them.
 *
 * Three cases, because the windows of a delivery routinely overlap:
 *  - same lane: a plain horizontal run, and packing guarantees the second mark
 *    is to the right of the first, so there is nothing to route around;
 *  - room to turn: out, down, and in;
 *  - tight or backwards -- the dropoff's window opening before the pickup's
 *    closes: out, down to halfway, back left past the target, down, and in.
 */
export function elbowPoints(from: Point, to: Point): Point[] {

  if (from.y === to.y) {
    return [ from, to ]
  }

  const outX = from.x + STUB

  if (to.x >= from.x + 2 * STUB) {
    return [ from, { x: outX, y: from.y }, { x: outX, y: to.y }, to ]
  }

  const midY = (from.y + to.y) / 2
  // Never off the left edge of the chart, where the sticky gutter would eat it.
  const backX = Math.max(0, to.x - STUB)

  return [
    from,
    { x: outX, y: from.y },
    { x: outX, y: midY },
    { x: backX, y: midY },
    { x: backX, y: to.y },
    to,
  ]
}

/** A triangle pointing right, its tip on the target's left edge. */
function arrowPoints(tip: Point): string {
  return [
    `${tip.x},${tip.y}`,
    `${tip.x - ARROW},${tip.y - ARROW / 2}`,
    `${tip.x - ARROW},${tip.y + ARROW / 2}`,
  ].join(' ')
}

/**
 * A delivery's halves run in order: pickup, then dropoff.
 *
 * Usually the windows say so by themselves, but a delivery whose halves were
 * given the same window -- the whole day, most often -- would otherwise have
 * its arrow pointing whichever way the IRIs happened to sort.
 */
function inOrder(a: Placement, b: Placement): number {
  if (a.span.start !== b.span.start) {
    return a.span.start - b.span.start
  }

  const rank = (type: string) => (type === 'PICKUP' ? 0 : 1)

  return rank(a.type) - rank(b.type)
}

/**
 * The deliveries, drawn as connectors joining the tasks that make them up.
 *
 * A pickup and its dropoff are one job, and on a board sorted by courier and
 * by hour they can end up a long way apart -- different lanes, or different
 * riders entirely. Without this the connection exists only in the task
 * numbers.
 *
 * One SVG over all the rows rather than something inside each of them, since a
 * connector has no reason to respect a row boundary. It sits under the blocks
 * and takes no pointer events, so it can never get between a dispatcher and
 * the thing they are trying to grab.
 */
export default function LinkedTasks({ geometry, layout, groups, selected }: Props) {

  const picked = new Set(selected)

  return (
    <svg
      className="dashboard__timeline__links"
      style={{
        top: RULER_HEIGHT,
        left: GUTTER_WIDTH,
        width: geometry.contentWidth,
        height: layout.height,
      }}
      aria-hidden="true">

      { groups.map(group => {
        // Only the halves actually on the chart: a filter may be hiding one,
        // and a line running off to nothing is worse than no line.
        const stops = group
          .map(iri => layout.placement.get(iri))
          .filter((placement): placement is Placement => placement !== undefined)
          .sort(inOrder)

        if (stops.length < 2) {
          return null
        }

        const highlighted = group.some(iri => picked.has(iri))

        const className = clsx({
          'dashboard__timeline__links--selected': highlighted,
        })

        return (
          <g key={ group.join('|') } className={ className }>
            { stops.slice(1).map((stop, index) => {
              const from = anchorsOf(stops[index], layout, geometry).out
              const to = anchorsOf(stop, layout, geometry).in

              return (
                <g key={ index }>
                  <polyline
                    className="dashboard__timeline__links__line"
                    points={ elbowPoints(from, to).map(p => `${p.x},${p.y}`).join(' ') }
                  />
                  <polygon
                    className="dashboard__timeline__links__arrow"
                    points={ arrowPoints(to) }
                  />
                </g>
              )
            }) }
          </g>
        )
      }) }
    </svg>
  )
}
