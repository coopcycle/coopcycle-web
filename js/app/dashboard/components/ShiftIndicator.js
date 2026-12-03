import React from 'react'
import { Tooltip } from 'antd'
import { useTranslation } from 'react-i18next'

import { activityColor } from '../../admin/shift-planning/utils/shiftTypeColor'
import { activityLabel } from '../../admin/shift-planning/utils/activityLabel'
import { sortByStart, wallClockTime } from '../../admin/shift-planning/utils/date'
import { useDayShifts } from './useDayShifts'

/**
 * The hours a rider is rostered for, next to their name on the board.
 *
 * The same roster the timeline view draws behind its rows, from the same RTK
 * Query cache: one request for the page however many task lists are open, and
 * one that is invalidated when a shift is actually edited -- which the pair of
 * module-level promises this used to keep never was.
 */
export default ({ username }) => {
  const { t } = useTranslation()
  const { shiftsByUsername, activities } = useDayShifts()

  const myShifts = sortByStart(shiftsByUsername.get(username) ?? [])

  if (myShifts.length === 0) {
    return null
  }

  return (
    <span className="shift-indicator">
      {myShifts.map(shift => (
        <Tooltip
          key={shift['@id']}
          title={activityLabel(shift.activity, activities, t)}>
          <span
            className="badge ml-1"
            style={{
              backgroundColor: activityColor(shift.activity, activities),
              color: 'rgba(0, 0, 0, 0.75)',
            }}>
            {wallClockTime(shift.startsAt)}-{wallClockTime(shift.endsAt)}
          </span>
        </Tooltip>
      ))}
    </span>
  )
}
