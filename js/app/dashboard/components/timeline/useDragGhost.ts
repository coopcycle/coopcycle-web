import { useMemo } from 'react'
import { useSelector, useStore } from 'react-redux'
import moment from 'moment'

import { selectAllTours } from '../../../../shared/src/logistics/redux/selectors'
import { selectAllTasks, selectTasksWithColor } from '../../../coopcycle-frontend-js/logistics/redux'
import { addressAsText } from '../../utils'
import { dragTaskSet } from '../../redux/dragShared'
import { formatTaskNumber } from '../../../utils/taskUtils'
import { selectTourIdToColorMap } from '../../redux/selectors'
import { Span, taskSpan } from './time'
import { DispatchState, Task, Tour } from './types'
import { DragState } from './useTimelineDrag'

export type Ghost = {
  id: string
  kind: 'task' | 'tour'
  label: string
  color?: string
  /** Where it will land, in minutes from the start of the day shown */
  start: number
  end: number
  /** Stop times, already moved with the gesture. Tours only. */
  stops: number[]
  /** The row it will land on */
  username: string | null
}

export type DragPreview = {
  /** The item under the pointer, so a row can find the lane it came from */
  subjectId: string
  /** One per thing the gesture will change, where it will end up */
  ghosts: Ghost[]
  /** Ids of everything moving, so the originals can be shown as leaving */
  moving: Set<string>
}

/**
 * What the board will look like if the pointer is released now.
 *
 * Asks the same question the commit will (`dragTaskSet`, the rule the list
 * view drags by), so the preview cannot promise one thing and the release do
 * another. That is also why it takes the store rather than subscribing to it:
 * the answer is needed on every pointer move, and only while a gesture is
 * running.
 *
 * The blocks moving are left in place and faded by the caller; these are the
 * translucent copies that show where they are going. An edge that has
 * travelled twenty minutes means nothing without the edge it travelled from.
 */
export function useDragGhost(drag: DragState | null, dayStart: moment.Moment): DragPreview | null {

  const store = useStore()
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

    // A tour keeps its own shape: the round moves as one line of stops.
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
        subjectId: subject.id,
        ghosts: [ {
          id: subject.id,
          kind: 'tour' as const,
          label: tour.name,
          color: tourColors.get(iri) as string | undefined,
          start: drag.start,
          end: drag.end,
          stops,
          username: drag.username,
        } ],
        moving: new Set([ subject.id ]),
      }
    }

    const subjectTask = taskById.get(subject.id)

    if (!subjectTask) {
      return null
    }

    const ghostOf = (task: Task, start: number, end: number): Ghost => ({
      id: task['@id'],
      kind: 'task' as const,
      label: `${formatTaskNumber(task)} ${addressAsText(task.address)}`.trim(),
      color: (taskColors as Record<string, string>)[task['@id']],
      start,
      end,
      stops: [],
      username: drag.username,
    })

    // Dragging an edge changes one window and no other.
    if (drag.mode !== 'move') {
      return {
        subjectId: subject.id,
        ghosts: [ ghostOf(subjectTask, drag.start, drag.end) ],
        moving: new Set([ subject.id ]),
      }
    }

    // The dispatch store is a JavaScript module and types its state as nothing.
    const state = store.getState() as DispatchState
    const reassigned = drag.username !== subject.username

    const retimed = dragTaskSet(state, subject.id, { expandToOrder: false }).tasks
      ?? [ subjectTask ]

    // The rest of the order follows a change of courier, but not a change of
    // hours: it is coming along to the new rider, keeping its own times.
    const moving: Task[] = reassigned && !drag.fine
      ? dragTaskSet(state, subject.id, { expandToOrder: true }).tasks ?? retimed
      : retimed

    const retimedIds = new Set(retimed.map((task: Task) => task['@id']))

    const ghosts = moving
      .map(task => {
        const span = taskSpan(task, dayStart)

        if (!span) {
          return null
        }

        const shift = retimedIds.has(task['@id']) ? delta : 0

        return ghostOf(task, span.start + shift, span.end + shift)
      })
      .filter((ghost): ghost is Ghost => ghost !== null)

    return {
      subjectId: subject.id,
      ghosts,
      moving: new Set(moving.map((task: Task) => task['@id'])),
    }
  }, [ drag, allTours, taskById, taskColors, tourColors, dayStart, store ])
}
