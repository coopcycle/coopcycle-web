import { useMemo } from 'react'
import { useSelector } from 'react-redux'
import moment from 'moment'

import {
  selectAllTours,
  selectTaskIdToTourIdMap,
  selectTaskListByUsername,
  selectUnassignedTasks,
  selectUnassignedTours,
} from '../../../../shared/src/logistics/redux/selectors'
import { selectAllTasks } from '../../../coopcycle-frontend-js/logistics/redux'
import { selectVisibleTaskIds } from '../../redux/selectors'
import { Span, taskSpan, unionSpan } from './time'
import { DispatchState, Task, TaskList, Tour } from './types'

export type { Task, Tour }

export type RowTour = {
  tour: Tour
  span: Span
  stops: Array<{ task: Task; minute: number }>
}

export type RowTask = {
  task: Task
  span: Span
}

export type RowItems = {
  tours: RowTour[]
  tasks: RowTask[]
  taskList: TaskList | null
}

const isTourIri = (iri: string) => iri.startsWith('/api/tours')

// Declared in a JavaScript module, so it arrives here with no signature.
const taskListByUsername = selectTaskListByUsername as unknown as
  (state: DispatchState, props: { username: string }) => TaskList | undefined

/**
 * A tour's line and its stops.
 *
 * The line runs from the earliest window its stops may open to the latest they
 * may close; each stop sits where its own window opens, which is the first
 * moment the rider could be there.
 */
function buildTour(
  tour: Tour,
  byId: Map<string, Task>,
  visible: Set<string>,
  dayStart: moment.Moment,
): RowTour | null {

  const stops = (tour.items ?? [])
    .map((iri: string) => byId.get(iri))
    .filter((task: Task | undefined): task is Task => !!task && visible.has(task['@id']))
    .map((task: Task) => ({ task, span: taskSpan(task, dayStart) }))
    .filter((stop: { span: Span | null }): stop is { task: Task; span: Span } =>
      stop.span !== null)

  const span = unionSpan(stops.map((stop: { span: Span }) => stop.span))

  if (!span) {
    return null
  }

  return {
    tour,
    span,
    stops: stops.map((stop: { task: Task; span: Span }) => ({
      task: stop.task,
      minute: stop.span.start,
    })),
  }
}

/**
 * What a row shows: its tours, and its tasks that are not in one.
 *
 * A task inside a tour is a stop on that tour's line, never a block of its own
 * -- drawing it twice would both overstate the load and inflate the row for no
 * reason.
 *
 * `username` null is the unassigned row.
 */
export function useRowItems(username: string | null, dayStart: moment.Moment): RowItems {

  const allTasks = useSelector(selectAllTasks)
  const allTours = useSelector(selectAllTours)
  const visibleTaskIds = useSelector(selectVisibleTaskIds)
  const taskIdToTourIdMap = useSelector(selectTaskIdToTourIdMap)
  const unassignedTasks = useSelector(selectUnassignedTasks)
  const unassignedTours = useSelector(selectUnassignedTours)
  const taskList = useSelector((state: DispatchState) =>
    username === null ? null : taskListByUsername(state, { username })) ?? null

  return useMemo(() => {

    const visible = new Set<string>(visibleTaskIds)
    const byId = new Map<string, Task>(allTasks.map((task: Task) => [ task['@id'], task ]))
    const tourByIri = new Map<string, Tour>(allTours.map((tour: Tour) => [ tour['@id'], tour ]))

    const tours: RowTour[] = []
    const tasks: RowTask[] = []

    const pushTask = (task?: Task) => {
      if (!task || !visible.has(task['@id'])) {
        return
      }

      const span = taskSpan(task, dayStart)

      if (span) {
        tasks.push({ task, span })
      }
    }

    const pushTour = (tour?: Tour) => {
      const built = tour ? buildTour(tour, byId, visible, dayStart) : null

      if (built) {
        tours.push(built)
      }
    }

    if (username === null) {
      unassignedTours.forEach((tour: Tour) => pushTour(tour))
      unassignedTasks
        .filter((task: Task) => !taskIdToTourIdMap.has(task['@id']))
        .forEach((task: Task) => pushTask(task))
    } else {
      (taskList?.items ?? []).forEach((iri: string) => {
        if (isTourIri(iri)) {
          pushTour(tourByIri.get(iri))
        } else {
          pushTask(byId.get(iri))
        }
      })
    }

    return { tours, tasks, taskList }
  }, [
    username, taskList, allTasks, allTours, visibleTaskIds,
    taskIdToTourIdMap, unassignedTasks, unassignedTours, dayStart,
  ])
}
