import React from 'react'
import { Popover, Tooltip } from 'antd'
import { useTranslation } from 'react-i18next'

import { activityColor } from '../../admin/shift-planning/utils/shiftTypeColor'
import { activityLabel } from '../../admin/shift-planning/utils/activityLabel'
import { sortByStart, wallClockTime } from '../../admin/shift-planning/utils/date'
import { useDayShifts } from './useDayShifts'

/**
 * How many chips are worth the room they take.
 *
 * Three is about what fits beside a rider's name without pushing their
 * figures onto another line. The collapse only starts above four, so the
 * badge never reads "+1" -- hiding a single shift behind a chip the same
 * width saves nothing and costs a hover.
 */
const MAX_VISIBLE = 3

function ShiftBadge({ shift, activities }) {
  return (
    <span
      className="badge"
      style={{
        backgroundColor: activityColor(shift.activity, activities),
        color: 'rgba(0, 0, 0, 0.75)',
      }}>
      {wallClockTime(shift.startsAt)}-{wallClockTime(shift.endsAt)}
    </span>
  )
}

/**
 * The hours a rider is rostered for, next to their name on the board.
 *
 * The same roster the timeline view draws behind its rows, from the same RTK
 * Query cache: one request for the page however many task lists are open, and
 * one that is invalidated when a shift is actually edited -- which the pair of
 * module-level promises this used to keep never was.
 *
 * A fragmented day is the normal case for a rider on short runs, and eight
 * chips wrapped over three lines pushed the distance, weight and volume --
 * the figures a dispatcher is actually scanning down the column for -- out of
 * the sightline. So the row keeps its height and the rest goes behind a
 * counter, with every shift, labelled, under the pointer.
 */
export default ({ username }) => {
  const { t } = useTranslation()
  const { shiftsByUsername, activities } = useDayShifts()

  const myShifts = sortByStart(shiftsByUsername.get(username) ?? [])

  if (myShifts.length === 0) {
    return null
  }

  const collapsed = myShifts.length > MAX_VISIBLE + 1
  const visible = collapsed ? myShifts.slice(0, MAX_VISIBLE) : myShifts

  return (
    <span className="shift-indicator">
      {visible.map(shift => (
        <Tooltip
          key={shift['@id']}
          title={activityLabel(shift.activity, activities, t)}>
          <span className="ml-1">
            <ShiftBadge shift={shift} activities={activities} />
          </span>
        </Tooltip>
      ))}

      {collapsed && (
        <Popover
          placement="bottomRight"
          content={
            <div className="shift-indicator__all">
              {/* All of them, not just the hidden ones: reading the day in
                  two places, half on the row and half in the popover, is
                  harder than reading it once in order. */}
              {myShifts.map(shift => (
                <div key={shift['@id']} className="shift-indicator__all__row">
                  <ShiftBadge shift={shift} activities={activities} />
                  <span className="ml-2">
                    {activityLabel(shift.activity, activities, t)}
                  </span>
                </div>
              ))}
            </div>
          }>
          <span className="badge ml-1 shift-indicator__more">
            +{myShifts.length - MAX_VISIBLE}
          </span>
        </Popover>
      )}
    </span>
  )
}
