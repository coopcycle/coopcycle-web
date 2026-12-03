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
} from './geometry'
import { Placement, TimelineLayout } from './useTimelineLayout'

type Props = {
  geometry: Geometry
  layout: TimelineLayout
  /** Task IRIs that belong to one delivery, one group per delivery */
  groups: string[][]
  selected: string[]
}

type Point = { x: number; y: number }

/** The middle of a mark, in the coordinates of the rows area. */
function centreOf(placement: Placement, layout: TimelineLayout, geometry: Geometry): Point {
  const row = layout.rows[placement.rowIndex]

  return {
    x: minuteToX(geometry, (placement.span.start + placement.span.end) / 2),
    y: row.top
      + ROW_PADDING_Y
      + placement.lane * LANE_HEIGHT
      + BLOCK_HEIGHT / 2,
  }
}

/**
 * The deliveries, drawn as lines joining the tasks that make them up.
 *
 * A pickup and its dropoff are one job, and on a board sorted by courier and
 * by hour they can end up a long way apart -- different lanes, or different
 * riders entirely. Without this the connection exists only in the task
 * numbers.
 *
 * One SVG over all the rows rather than something inside each of them, since a
 * line has no reason to respect a row boundary. It sits under the blocks and
 * takes no pointer events, so it can never get between a dispatcher and the
 * thing they are trying to grab.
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
        const points = group
          .map(iri => layout.placement.get(iri))
          .filter((placement): placement is Placement => placement !== undefined)
          .sort((a, b) => a.span.start - b.span.start)
          .map(placement => centreOf(placement, layout, geometry))

        if (points.length < 2) {
          return null
        }

        const highlighted = group.some(iri => picked.has(iri))

        return (
          <polyline
            key={ group.join('|') }
            className={ clsx('dashboard__timeline__links__line', {
              'dashboard__timeline__links__line--selected': highlighted,
            }) }
            points={ points.map(point => `${point.x},${point.y}`).join(' ') }
          />
        )
      }) }
    </svg>
  )
}
