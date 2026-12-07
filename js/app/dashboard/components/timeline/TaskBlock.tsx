import React from 'react'
import { Tooltip } from 'antd'
import moment from 'moment'
import clsx from 'clsx'

import {
  Geometry,
  LANE_HEIGHT,
  RESIZE_HANDLE_WIDTH,
  ROW_PADDING_Y,
  minuteToX,
  minutesToWidth,
} from './geometry'
import { Span } from './time'
import { Task } from './types'
import { DragMode, DragSubject } from './useTimelineDrag'

type Props = {
  task: Task
  span: Span
  lane: number
  geometry: Geometry
  color?: string
  selected: boolean
  loading: boolean
  draggable: boolean
  /** Being dragged right now, so the ghost is the live one */
  dragging: boolean
  /** Drawn as a stop on a tour's line rather than a block of its own */
  onPointerDown: (e: React.PointerEvent, mode: DragMode, subject: DragSubject) => void
  onClick: (e: React.MouseEvent) => void
  onDoubleClick: (e: React.MouseEvent) => void
  onContextMenu: (e: React.MouseEvent) => void
  username: string | null
  label: string
}

/**
 * One task, as the stretch of time it may be done in.
 *
 * A task has no duration of its own -- only a window between `after` and
 * `before` -- so that window is what the block shows. The left and right edges
 * are grab handles for changing one bound without the other.
 */
function TaskBlock({
  task, span, lane, geometry, color, selected, loading, draggable, dragging,
  onPointerDown, onClick, onDoubleClick, onContextMenu, username, label,
}: Props) {

  const subject: DragSubject = {
    id: task['@id'],
    start: span.start,
    end: span.end,
    username,
  }

  const left = minuteToX(geometry, span.start)
  const width = minutesToWidth(geometry, span.end - span.start)

  // A window reaching outside the hours on screen is pulled back to the edge
  // and marked, rather than disappearing.
  const clippedStart = left < 0
  const clippedEnd = left + width > geometry.contentWidth

  const title = (
    <span>
      <strong>{ label }</strong>
      <br />
      { moment(task.after ?? task.doneAfter).format('LT') }
      { ' – ' }
      { moment(task.before ?? task.doneBefore).format('LT') }
    </span>
  )

  return (
    <Tooltip title={ title } mouseEnterDelay={ 0.4 }>
      <div
        className={ clsx('dashboard__timeline__block', {
          'dashboard__timeline__block--selected': selected,
          'dashboard__timeline__block--loading': loading,
          'dashboard__timeline__block--dragging': dragging,
          'dashboard__timeline__block--clipped-start': clippedStart,
          'dashboard__timeline__block--clipped-end': clippedEnd,
          [`dashboard__timeline__block--${String(task.status).toLowerCase()}`]: true,
          [`dashboard__timeline__block--${String(task.type).toLowerCase()}`]: true,
        }) }
        data-task-id={ task['@id'] }
        style={{
          left: Math.max(0, left),
          width: Math.max(4, Math.min(left + width, geometry.contentWidth) - Math.max(0, left)),
          top: lane * LANE_HEIGHT + ROW_PADDING_Y,
          borderLeftColor: color,
        }}
        onPointerDown={ draggable ? e => onPointerDown(e, 'move', subject) : undefined }
        onClick={ onClick }
        onDoubleClick={ onDoubleClick }
        onContextMenu={ onContextMenu }>

        { draggable && !clippedStart && (
          <span
            className="dashboard__timeline__block__handle dashboard__timeline__block__handle--start"
            style={{ width: RESIZE_HANDLE_WIDTH }}
            onPointerDown={ e => onPointerDown(e, 'resize-start', subject) }
          />
        ) }

        <span className="dashboard__timeline__block__label">{ label }</span>

        { draggable && !clippedEnd && (
          <span
            className="dashboard__timeline__block__handle dashboard__timeline__block__handle--end"
            style={{ width: RESIZE_HANDLE_WIDTH }}
            onPointerDown={ e => onPointerDown(e, 'resize-end', subject) }
          />
        ) }
      </div>
    </Tooltip>
  )
}

export default React.memo(TaskBlock)
