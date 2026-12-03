import React from 'react'

import { Geometry, RULER_HEIGHT } from './geometry'

type Props = {
  geometry: Geometry
}

/**
 * The hour scale along the top. Sticky, so it stays put while the rows scroll
 * under it, and inside the same scroll container as the rows so the two can
 * never drift out of step.
 */
export default function HourRuler({ geometry }: Props) {

  const hours = []

  for (let hour = geometry.startHour; hour <= geometry.endHour; hour++) {
    hours.push(hour)
  }

  return (
    <div
      className="dashboard__timeline__ruler"
      style={{ width: geometry.contentWidth, height: RULER_HEIGHT }}>
      { hours.map(hour => (
        <span
          key={ hour }
          className="dashboard__timeline__ruler__hour"
          style={{ left: (hour - geometry.startHour) * geometry.pxPerHour }}>
          { String(hour).padStart(2, '0') }:00
        </span>
      )) }
    </div>
  )
}
