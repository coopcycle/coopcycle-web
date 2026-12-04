import { useMemo } from 'react'
import { useSelector } from 'react-redux'
import moment from 'moment'

import {
  useGetShiftActivitiesQuery,
  useGetShiftsQuery,
} from '../../api/slice'
import { Shift } from '../../api/types'
import { selectSelectedDate } from '../../coopcycle-frontend-js/logistics/redux'
import { selectIsShiftPlanningEnabled } from '../redux/selectors'

/**
 * The day's rostered hours, by rider.
 *
 * Through RTK Query, which the dispatch store already mounts, rather than the
 * hand-rolled module-level cache ShiftIndicator used to carry: the query is
 * deduplicated across every component that asks for it, which is all that cache
 * ever achieved, and it is invalidated when a shift actually changes.
 */
export function useDayShifts() {

  const enabled = useSelector(selectIsShiftPlanningEnabled)
  const date = useSelector(selectSelectedDate)
  const day = moment(date).format('YYYY-MM-DD')

  const { data: shiftsData } = useGetShiftsQuery(
    { after: day, before: day },
    { skip: !enabled },
  )
  const { data: activities } = useGetShiftActivitiesQuery(undefined, { skip: !enabled })

  const shifts: Shift[] = useMemo(
    () => shiftsData?.['hydra:member'] ?? [],
    [ shiftsData ],
  )

  const byUsername = useMemo(() => {
    const map = new Map<string, Shift[]>()

    shifts.forEach(shift => {
      shift.assignments.forEach(assignment => {
        const username = assignment.user?.username

        if (!username) {
          return
        }

        map.set(username, [ ...(map.get(username) ?? []), shift ])
      })
    })

    return map
  }, [ shifts ])

  return {
    enabled,
    shifts,
    shiftsByUsername: byUsername,
    activities: activities ?? [],
  }
}
