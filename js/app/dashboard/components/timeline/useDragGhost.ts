import { useMemo } from 'react'
import { useSelector } from 'react-redux'
import moment from 'moment'

import { selectAllTours } from '../../../../shared/src/logistics/redux/selectors'
import { selectAllTasks, selectTasksWithColor } from '../../../coopcycle-frontend-js/logistics/redux'
import { addressAsText } from '../../utils'
import { formatTaskNumber } from '../../../utils/taskUtils'
import { selectTourIdToColorMap } from '../../redux/selectors'
import { Span, taskSpan } from './time'
import { Task, Tour } from './types'
import { DragState } from './useTimelineDrag'

export type Ghost = {
  kind: 'task' | 'tour'
  label: string
  color?: string
  /** Live, in minutes from the start of the day shown */
  start: number
  end: number
  /** Stop times, already moved with the gesture. Tours only. */
  stops: number[]
  /** The row the ghost is over now, and the one it came from */
  username: string | null
  originUsername: string | null
  subjectId: string
}

/**
 * What to draw while a gesture is in flight.
 *
 * The block being dragged is not itself moved: it stays where the store says
 * it is, dimmed, and this describes a second translucent copy at the position
 * the pointer is proposing. Showing both is what makes a resize readable --
 * an edge that has travelled 20 minutes means nothing without the edge it
 * travelled from.
 */
export function useDragGhost(drag: DragState | null, dayStart: moment.Moment): Ghost | null {

  const allTasks = useSelector(selectAllTasks)
  const allTours = useSelector(selectAllTours)
  const taskColors = useSelector(selectTasksWithColor)
  const tourColors = useSelector(selectTourIdToColorMap)

  // Rebuilt when the board changes, not on every pointer move: a gesture over
  // a tour would otherwise scan the whole day's tasks once per stop per frame.
  const taskById = useMemo(
    () => new Map((allTasks as Task[]).map(task => [ task['@id'], task ])),
    [ allTasks ],
  )

  return useMemo(() => {
    // Nothing until the pointer has actually travelled a snap step. A plain
    // click opens and closes a gesture too, and a block that blinks every time
    // it is selected reads as a glitch.
    if (!drag || !drag.moved) {
      return null
    }

    const { subject } = drag
    const delta = drag.start - subject.start

    const base = {
      start: drag.start,
      end: drag.end,
      username: drag.username,
      originUsername: subject.username,
      subjectId: subject.id,
    }

    if (subject.id.startsWith('tour:')) {
      const iri = subject.id.slice('tour:'.length)
      const tour = (allTours as Tour[]).find(candidate => candidate['@id'] === iri)

      if (!tour) {
        return null
      }

      const stops = (tour.items ?? [])
        .map(item => taskById.get(item))
        .map(task => task ? taskSpan(task, dayStart) : null)
        .filter((span): span is Span => span !== null)
        .map(span => span.start + delta)

      return {
        ...base,
        kind: 'tour' as const,
        label: tour.name,
        color: tourColors.get(iri) as string | undefined,
        stops,
      }
    }

    const task = taskById.get(subject.id)

    if (!task) {
      return null
    }

    return {
      ...base,
      kind: 'task' as const,
      label: `${formatTaskNumber(task)} ${addressAsText(task.address)}`.trim(),
      color: (taskColors as Record<string, string>)[subject.id],
      stops: [],
    }
  }, [ drag, allTours, taskById, taskColors, tourColors, dayStart ])
}
