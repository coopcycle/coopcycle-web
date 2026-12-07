import { useMemo } from 'react'
import { useSelector } from 'react-redux'
import moment from 'moment'

import {
  selectAllTours,
  selectTaskIdToTourIdMap,
  selectUnassignedTasks,
  selectUnassignedTours,
} from '../../../../shared/src/logistics/redux/selectors'
import { selectAllTasks } from '../../../coopcycle-frontend-js/logistics/redux'
import { selectTaskLists, selectVisibleTaskIds } from '../../redux/selectors'
import { rowHeight } from './geometry'
import { Lane, packLanes } from './layout'
import { Span, taskSpan, unionSpan } from './time'
import { Task, TaskList, Tour } from './types'

export type RowTour = {
  tour: Tour
  span: Span
  stops: Array<{ task: Task; minute: number }>
}

export type RowTask = {
  task: Task
  span: Span
}

export type Entry =
  | { kind: 'task'; item: RowTask }
  | { kind: 'tour'; item: RowTour }

export type RowLayout = {
  /** null is the unassigned row */
  username: string | null
  taskList: TaskList | null
  lanes: Lane<Entry>[]
  height: number
  /** Distance from the top of the first row to the top of this one */
  top: number
}

/** Where a task's mark is drawn: a block, or a dot on a tour's line. */
export type Placement = {
  rowIndex: number
  lane: number
  span: Span
  /** PICKUP or DROPOFF, to order a delivery whose halves share a window */
  type: string
}

export type TimelineLayout = {
  rows: RowLayout[]
  /** Task IRI -> where its mark is, for anything drawn across the whole chart */
  placement: Map<string, Placement>
  height: number
}

const isTourIri = (iri: string) => iri.startsWith('/api/tours')

/**
 * Where every mark on the chart goes, worked out for the whole day at once.
 *
 * Per-row rather than per-component because a line joining a pickup to its
 * dropoff has to be drawn over the rows, not inside one: the two halves of a
 * delivery can sit in different lanes, or on different couriers entirely.
 * Doing it here also means the day's selectors run once instead of once per
 * courier.
 *
 * A task inside a tour is a dot on that tour's line, never a block of its own
 * -- drawing it twice would both overstate the load and inflate the row for no
 * reason -- but it still gets a placement, so a delivery that runs through a
 * tour can be joined up like any other.
 */
export function useTimelineLayout(
  usernames: Array<string | null>,
  dayStart: moment.Moment,
): TimelineLayout {

  const allTasks = useSelector(selectAllTasks)
  const allTours = useSelector(selectAllTours)
  const visibleTaskIds = useSelector(selectVisibleTaskIds)
  const taskIdToTourIdMap = useSelector(selectTaskIdToTourIdMap)
  const unassignedTasks = useSelector(selectUnassignedTasks)
  const unassignedTours = useSelector(selectUnassignedTours)
  const taskLists = useSelector(selectTaskLists)

  return useMemo(() => {

    const visible = new Set<string>(visibleTaskIds)
    const byId = new Map<string, Task>(
      (allTasks as Task[]).map(task => [ task['@id'], task ]))
    const tourByIri = new Map<string, Tour>(
      (allTours as Tour[]).map(tour => [ tour['@id'], tour ]))
    const listByUsername = new Map<string, TaskList>(
      (taskLists as TaskList[]).map(list => [ list.username, list ]))

    /**
     * A tour's line and its stops: from the earliest window its stops may open
     * to the latest they may close, each stop where its own window opens,
     * which is the first moment the rider could be there.
     */
    const buildTour = (tour?: Tour): RowTour | null => {
      if (!tour) {
        return null
      }

      const stops = (tour.items ?? [])
        .map(iri => byId.get(iri))
        .filter((task): task is Task => !!task && visible.has(task['@id']))
        .map(task => ({ task, span: taskSpan(task, dayStart) }))
        .filter((stop): stop is { task: Task; span: Span } => stop.span !== null)

      const span = unionSpan(stops.map(stop => stop.span))

      if (!span) {
        return null
      }

      return {
        tour,
        span,
        stops: stops.map(stop => ({ task: stop.task, minute: stop.span.start })),
      }
    }

    const rows: RowLayout[] = []
    const placement = new Map<string, Placement>()
    let top = 0

    usernames.forEach((username, rowIndex) => {

      const entries: Entry[] = []

      const pushTask = (task?: Task) => {
        if (!task || !visible.has(task['@id'])) {
          return
        }

        const span = taskSpan(task, dayStart)

        if (span) {
          entries.push({ kind: 'task', item: { task, span } })
        }
      }

      const pushTour = (tour?: Tour) => {
        const built = buildTour(tour)

        if (built) {
          entries.push({ kind: 'tour', item: built })
        }
      }

      if (username === null) {
        (unassignedTours as Tour[]).forEach(tour => pushTour(tour));
        (unassignedTasks as Task[])
          .filter(task => !taskIdToTourIdMap.has(task['@id']))
          .forEach(task => pushTask(task))
      } else {
        const taskList = listByUsername.get(username)

        ;(taskList?.items ?? []).forEach(iri => {
          if (isTourIri(iri)) {
            pushTour(tourByIri.get(iri))
          } else {
            pushTask(byId.get(iri))
          }
        })
      }

      const lanes = packLanes(
        entries,
        entry => entry.item.span.start,
        entry => entry.item.span.end,
      )

      const laneCount = lanes.reduce((max, lane) => Math.max(max, lane.lane + 1), 0)
      const height = rowHeight(laneCount)

      lanes.forEach(({ item: entry, lane }) => {
        if (entry.kind === 'task') {
          placement.set(entry.item.task['@id'], {
            rowIndex,
            lane,
            span: entry.item.span,
            type: entry.item.task.type,
          })
        } else {
          entry.item.stops.forEach(stop => {
            placement.set(stop.task['@id'], {
              rowIndex,
              lane,
              // A stop is a point on the line, not a stretch of it
              span: { start: stop.minute, end: stop.minute },
              type: stop.task.type,
            })
          })
        }
      })

      rows.push({
        username,
        taskList: username === null ? null : listByUsername.get(username) ?? null,
        lanes,
        height,
        top,
      })

      top += height
    })

    return { rows, placement, height: top }
  }, [
    usernames, allTasks, allTours, visibleTaskIds, taskIdToTourIdMap,
    unassignedTasks, unassignedTours, taskLists, dayStart,
  ])
}
