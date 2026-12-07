import React from 'react'
import clsx from 'clsx'

import { Geometry, RULER_HEIGHT } from './geometry'

type Props = {
  geometry: Geometry
}

/**
 * How many hours apart the labels are.
 *
 * A label is about 30px wide and sits centred on its line, so below roughly
 * 48px to the hour consecutive labels would touch. The gridlines stay hourly
 * either way -- it is only the text that thins out.
 */
function labelStep(pxPerHour: number): number {
  if (pxPerHour >= 48) {
    return 1
  }

  return 2
}

/**
 * Which hours get a label.
 *
 * Both ends of the chart are always named, since they are its bounds. When the
 * range does not divide by the step the closing hour lands off the grid, close
 * enough to its neighbour that the two would overlap -- so that neighbour
 * gives way to it.
 */
export function labelledHours(startHour: number, endHour: number, pxPerHour: number): Set<number> {
  const step = labelStep(pxPerHour)
  const labelled = new Set<number>()

  for (let hour = startHour; hour <= endHour; hour += step) {
    labelled.add(hour)
  }

  if (!labelled.has(endHour)) {
    const crowded = endHour - ((endHour - startHour) % step)

    // Never the opening hour, which is a bound of the chart in its own right:
    // on a range shorter than one step it is the only other label there is.
    if (crowded !== startHour) {
      labelled.delete(crowded)
    }

    labelled.add(endHour)
  }

  return labelled
}

/**
 * The hour scale along the top.
 *
 * Each label straddles the line it names rather than sitting inside the cell
 * to its right: a label floating in the middle of a column does not say
 * whether it belongs to the boundary before it or the one after. The two at
 * the ends are pulled inwards, since half of midnight would otherwise hang off
 * the edge of the chart.
 *
 * Sticky, and inside the same scroll container as the rows, so the scale and
 * the work underneath it can never drift apart.
 */
export default function HourRuler({ geometry }: Props) {

  const hours = []

  for (let hour = geometry.startHour; hour <= geometry.endHour; hour++) {
    hours.push(hour)
  }

  const labelled = labelledHours(
    geometry.startHour,
    geometry.endHour,
    geometry.pxPerHour,
  )

  return (
    <div
      className="dashboard__timeline__ruler"
      style={{ width: geometry.contentWidth, height: RULER_HEIGHT }}>
      { hours.map(hour => {
        const isFirst = hour === geometry.startHour
        const isLast = hour === geometry.endHour

        return (
          <span
            key={ hour }
            className="dashboard__timeline__ruler__hour"
            style={{ left: (hour - geometry.startHour) * geometry.pxPerHour }}>
            { labelled.has(hour) && (
              <span
                className={ clsx('dashboard__timeline__ruler__label', {
                  'dashboard__timeline__ruler__label--first': isFirst,
                  'dashboard__timeline__ruler__label--last': isLast,
                }) }>
                { String(hour).padStart(2, '0') }:00
              </span>
            ) }
          </span>
        )
      }) }
    </div>
  )
}
