import React from 'react'
import clsx from 'clsx'

import {
  Geometry,
  LANE_HEIGHT,
  ROW_PADDING_Y,
  minuteToX,
  minutesToWidth,
} from './geometry'
import { Ghost } from './useDragGhost'

type Props = {
  ghost: Ghost
  /** Which lane of the row it is drawn in */
  lane: number
  geometry: Geometry
}

/**
 * Where the block will land if the pointer is released now.
 *
 * A copy rather than the block itself moving: the original stays put and
 * dimmed, so a gesture shows where the work is going *and* where it came from.
 * Never interactive -- it sits under the pointer for the whole gesture, and
 * the row the pointer is over is read out of the document.
 */
export default function DragGhost({ ghost, lane, geometry }: Props) {

  const left = minuteToX(geometry, ghost.start)
  const width = minutesToWidth(geometry, ghost.end - ghost.start)

  return (
    <div
      className={ clsx(
        'dashboard__timeline__ghost',
        `dashboard__timeline__ghost--${ghost.kind}`,
      ) }
      style={ {
        left,
        width,
        top: lane * LANE_HEIGHT + ROW_PADDING_Y,
        borderColor: ghost.kind === 'task' ? ghost.color : undefined,
      } }
      aria-hidden="true">

      { ghost.kind === 'tour' && (
        <>
          <span
            className="dashboard__timeline__ghost__line"
            style={{ borderColor: ghost.color }}
          />
          { ghost.stops.map((minute, index) => (
            <span
              key={ index }
              className="dashboard__timeline__ghost__stop"
              style={{
                left: minuteToX(geometry, minute) - left,
                backgroundColor: ghost.color,
              }}
            />
          )) }
        </>
      ) }

      <span className="dashboard__timeline__ghost__label">{ ghost.label }</span>
    </div>
  )
}
