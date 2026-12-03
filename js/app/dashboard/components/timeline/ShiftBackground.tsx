import React from 'react'
import { Tooltip } from 'antd'
import moment from 'moment'

import { TFunction } from 'i18next'

import { Shift, ShiftActivity } from '../../../api/types'
import { activityColor } from '../../../admin/shift-planning/utils/shiftTypeColor'
import { activityLabel } from '../../../admin/shift-planning/utils/activityLabel'
import { Geometry, minuteToX, minutesToWidth } from './geometry'
import { shiftSpan } from './time'

type Props = {
  shifts: Shift[]
  activities: ShiftActivity[]
  geometry: Geometry
  dayStart: moment.Moment
  t: TFunction
}

/**
 * The hours a rider is rostered for, drawn behind their work.
 *
 * Faint and non-interactive: it is the backdrop that makes an over- or
 * under-filled day legible at a glance, not something to be clicked. Shifts are
 * edited in the shift planning screen, which owns them.
 */
export default function ShiftBackground({ shifts, activities, geometry, dayStart, t }: Props) {

  if (shifts.length === 0) {
    return null
  }

  return (
    <div className="dashboard__timeline__shifts" aria-hidden="true">
      { shifts.map(shift => {
        const span = shiftSpan(shift, dayStart)

        return (
          <Tooltip
            key={ shift['@id'] }
            title={ `${activityLabel(shift.activity, activities, t)} · ${
              moment(shift.startsAt).format('LT')} – ${moment(shift.endsAt).format('LT')}` }>
            <span
              className="dashboard__timeline__shift"
              style={{
                left: minuteToX(geometry, span.start),
                width: minutesToWidth(geometry, span.end - span.start),
                backgroundColor: activityColor(shift.activity, activities),
              }}
            />
          </Tooltip>
        )
      }) }
    </div>
  )
}
