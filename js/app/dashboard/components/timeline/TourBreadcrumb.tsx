import React from 'react'
import { Tooltip } from 'antd'
import clsx from 'clsx'

import {
  Geometry,
  LANE_HEIGHT,
  ROW_PADDING_Y,
  minuteToX,
  minutesToWidth,
} from './geometry'
import { Span } from './time'
import { Tour } from './types'
import { DragMode, DragSubject } from './useTimelineDrag'

export type TourStop = {
  id: string
  minute: number
  status: string
  type: string
  label: string
}

type Props = {
  tour: Tour
  span: Span
  stops: TourStop[]
  lane: number
  geometry: Geometry
  color?: string
  draggable: boolean
  /** Being dragged right now, so the ghost is the live one */
  dragging: boolean
  username: string | null
  onPointerDown: (e: React.PointerEvent, mode: DragMode, subject: DragSubject) => void
  onClick: (e: React.MouseEvent) => void
  onContextMenu: (e: React.MouseEvent) => void
}

/**
 * A tour, as a line of stops rather than a block.
 *
 * A tour is an ordered round, not a single piece of work: drawing it as a solid
 * bar would say the rider is occupied from the first window to the last, which
 * is not what it means. The dotted line spans the round, and each stop sits at
 * its own time -- so a round's shape, and where it is thin or crowded, is
 * visible at a glance. The line is the grab handle: a tour moves as one, and
 * its edges are its stops', so it has no resize handles of its own.
 */
function TourBreadcrumb({
  tour, span, stops, lane, geometry, color, draggable, dragging, username,
  onPointerDown, onClick, onContextMenu,
}: Props) {

  const subject: DragSubject = {
    id: `tour:${tour['@id']}`,
    start: span.start,
    end: span.end,
    username,
  }

  const left = minuteToX(geometry, span.start)
  const width = minutesToWidth(geometry, span.end - span.start)

  return (
    <div
      className={ clsx('dashboard__timeline__tour', {
        'dashboard__timeline__tour--draggable': draggable,
        'dashboard__timeline__tour--dragging': dragging,
      }) }
      data-tour-id={ tour['@id'] }
      style={{ left, width, top: lane * LANE_HEIGHT + ROW_PADDING_Y }}
      onPointerDown={ draggable ? e => onPointerDown(e, 'move', subject) : undefined }
      onClick={ onClick }
      onContextMenu={ onContextMenu }>

      <span
        className="dashboard__timeline__tour__line"
        style={{ borderColor: color }}
      />

      <span className="dashboard__timeline__tour__name" style={{ color }}>
        { tour.name }
      </span>

      { stops.map(stop => (
        <Tooltip key={ stop.id } title={ stop.label } mouseEnterDelay={ 0.4 }>
          <span
            className={ clsx(
              'dashboard__timeline__tour__stop',
              `dashboard__timeline__tour__stop--${stop.status.toLowerCase()}`,
              `dashboard__timeline__tour__stop--${stop.type.toLowerCase()}`,
            ) }
            data-task-id={ stop.id }
            style={{
              left: minuteToX(geometry, stop.minute) - left,
              backgroundColor: color,
            }}
          />
        </Tooltip>
      )) }
    </div>
  )
}

export default React.memo(TourBreadcrumb)
