import React from 'react'
import moment from 'moment'

import { GUTTER_WIDTH, Geometry, minuteToX } from './geometry'
import { nowMinutes } from './time'
import { useNowTick } from '../useNowTick'

type Props = {
  geometry: Geometry
  dayStart: moment.Moment
}

/** Where the day has got to, drawn across every row. Absent on another day. */
export default function NowCursor({ geometry, dayStart }: Props) {

  useNowTick()

  const minutes = nowMinutes(dayStart)

  if (minutes === null) {
    return null
  }

  const x = minuteToX(geometry, minutes)

  if (x < 0 || x > geometry.contentWidth) {
    return null
  }

  return (
    <span
      className="dashboard__timeline__now"
      style={{ left: GUTTER_WIDTH + x }}
      aria-hidden="true"
    />
  )
}
