import React, { useMemo } from 'react'
import { useDispatch, useSelector } from 'react-redux'
import { useTranslation } from 'react-i18next'
import moment from 'moment'
import clsx from 'clsx'

import Avatar from '../../../components/Avatar'
import { Shift, ShiftActivity } from '../../../api/types'
import { netHours } from '../../../admin/shift-planning/utils/date'
import {
  selectTaskListWeight,
} from '../../../../shared/src/logistics/redux/selectors'
import { selectTourIdToColorMap } from '../../redux/selectors'
import { selectTasksWithColor } from '../../../coopcycle-frontend-js/logistics/redux'
import { setCurrentTask, toggleTask } from '../../redux/actions'
import { formatTaskNumber } from '../../../utils/taskUtils'
import { addressAsText } from '../../utils'

import DragGhost from './DragGhost'
import { Geometry, GUTTER_WIDTH, rowHeight } from './geometry'
import { Lane, packLanes } from './layout'
import RowSummary from './RowSummary'
import ShiftBackground from './ShiftBackground'
import TaskBlock from './TaskBlock'
import TourBreadcrumb from './TourBreadcrumb'
import { Dispatch, DispatchState, RowItem, Task } from './types'
import { DragPreview } from './useDragGhost'
import { RowTask, RowTour, useRowItems } from './useRowItems'
import { DragMode, DragSubject } from './useTimelineDrag'

type Props = {
  username: string | null
  label: string
  geometry: Geometry
  dayStart: moment.Moment
  shifts: Shift[]
  activities: ShiftActivity[]
  draggable: boolean
  onPointerDown: (e: React.PointerEvent, mode: DragMode, subject: DragSubject) => void
  onContextMenu: (item: RowItem, e: React.MouseEvent) => void
  didDrag: React.MutableRefObject<boolean>
  /** The gesture in flight anywhere on the timeline, or null */
  preview: DragPreview | null
}

type Entry =
  | { kind: 'task'; item: RowTask }
  | { kind: 'tour'; item: RowTour }

/** How a drag names an entry: tours carry a prefix, tasks are their own IRI. */
const entryId = (entry: Entry) => entry.kind === 'tour'
  ? `tour:${entry.item.tour['@id']}`
  : entry.item.task['@id']

const MOVEABLE_STATUSES = [ 'TODO', 'DOING' ]

// Declared in a JavaScript module, so it arrives here with no signature.
const taskListWeight = selectTaskListWeight as unknown as
  (state: DispatchState, props: { username: string }) => number

export default function TimelineRow({
  username, label, geometry, dayStart, shifts, activities,
  draggable, onPointerDown, onContextMenu, didDrag, preview,
}: Props) {

  const dispatch = useDispatch() as Dispatch
  const { t } = useTranslation()

  const { tours, tasks, taskList } = useRowItems(username, dayStart)
  const tourColors = useSelector(selectTourIdToColorMap)
  const taskColors = useSelector(selectTasksWithColor)
  const selectedTasks = useSelector(
    (state: DispatchState) => state.selectedTasks as string[])
  const weight = useSelector((state: DispatchState) =>
    username === null ? 0 : taskListWeight(state, { username }))

  const entries: Entry[] = useMemo(() => [
    ...tours.map(item => ({ kind: 'tour' as const, item })),
    ...tasks.map(item => ({ kind: 'task' as const, item })),
  ], [ tours, tasks ])

  const lanes: Lane<Entry>[] = useMemo(
    () => packLanes(entries, e => e.item.span.start, e => e.item.span.end),
    [ entries ],
  )

  const laneCount = lanes.reduce((max, l) => Math.max(max, l.lane + 1), 0)
  const height = rowHeight(laneCount)

  // The ghosts land on this row, packed among themselves so that an order
  // arriving together does not stack on one line. They start from the lane
  // their subject sits in while the gesture stays on its own row, and from
  // the first one when it arrives from another -- the target row knows
  // nothing about how the row it left was stacked.
  const arriving = useMemo(
    () => preview ? preview.ghosts.filter(ghost => ghost.username === username) : [],
    [ preview, username ],
  )

  const ghostLanes = useMemo(
    () => packLanes(arriving, ghost => ghost.start, ghost => ghost.end),
    [ arriving ],
  )

  const subjectLane = preview
    ? lanes.find(entry => entryId(entry.item) === preview.subjectId)?.lane
    : undefined

  // Break deducted: what the rider is actually there for.
  const rosteredHours = shifts.length > 0
    ? shifts.reduce((sum, shift) =>
      sum + netHours(shift.startsAt, shift.endsAt, shift.breakMinutes), 0)
    : null

  const taskLabel = (task: Task) =>
    `${formatTaskNumber(task)} ${addressAsText(task.address)}`.trim()

  const clickTask = (task: Task) => (e: React.MouseEvent) => {
    if (didDrag.current) {
      return
    }
    dispatch(toggleTask(task, e.ctrlKey || e.metaKey))
  }

  const openTask = (task: Task) => (e: React.MouseEvent) => {
    e.stopPropagation()
    dispatch(setCurrentTask(task))
  }

  return (
    <div
      className={ clsx('dashboard__timeline__row', {
        'dashboard__timeline__row--unassigned': username === null,
      }) }
      data-username={ username ?? '' }
      style={{ height }}>

      <div className="dashboard__timeline__row__gutter" style={{ width: GUTTER_WIDTH }}>
        <span className="dashboard__timeline__row__name">
          { username !== null && <Avatar username={ username } size="20" /> }
          <span className="ml-1 text-truncate">{ label }</span>
        </span>
        { username !== null && (
          <RowSummary
            duration={ taskList?.duration }
            distance={ taskList?.distance }
            weight={ weight }
            rosteredHours={ rosteredHours }
          />
        ) }
      </div>

      <div
        className="dashboard__timeline__row__body"
        style={{ width: geometry.contentWidth, height }}>

        <ShiftBackground
          shifts={ shifts }
          activities={ activities }
          geometry={ geometry }
          dayStart={ dayStart }
          t={ t }
        />

        { ghostLanes.map(({ item: ghost, lane: ghostLane }) => (
          <DragGhost
            key={ ghost.id }
            ghost={ ghost }
            lane={ (subjectLane ?? 0) + ghostLane }
            geometry={ geometry }
          />
        )) }

        { lanes.map(({ item: entry, lane }) => entry.kind === 'tour' ? (
          <TourBreadcrumb
            key={ entry.item.tour['@id'] }
            tour={ entry.item.tour }
            span={ entry.item.span }
            lane={ lane }
            geometry={ geometry }
            color={ tourColors.get(entry.item.tour['@id']) }
            draggable={ draggable }
            dragging={ preview?.moving.has(entryId(entry)) ?? false }
            username={ username }
            stops={ entry.item.stops.map(stop => ({
              id: stop.task['@id'],
              minute: stop.minute,
              status: stop.task.status,
              type: stop.task.type,
              label: taskLabel(stop.task),
            })) }
            onPointerDown={ onPointerDown }
            onClick={ e => {
              if (!didDrag.current) {
                e.stopPropagation()
              }
            } }
            onContextMenu={ e => onContextMenu(entry.item.tour, e) }
          />
        ) : (
          <TaskBlock
            key={ entry.item.task['@id'] }
            task={ entry.item.task }
            span={ entry.item.span }
            lane={ lane }
            geometry={ geometry }
            color={ (taskColors as Record<string, string>)[entry.item.task['@id']] }
            selected={ selectedTasks.includes(entry.item.task['@id']) }
            loading={ false }
            dragging={ preview?.moving.has(entryId(entry)) ?? false }
            draggable={ draggable && MOVEABLE_STATUSES.includes(entry.item.task.status) }
            username={ username }
            label={ taskLabel(entry.item.task) }
            onPointerDown={ onPointerDown }
            onClick={ clickTask(entry.item.task) }
            onDoubleClick={ openTask(entry.item.task) }
            onContextMenu={ e => onContextMenu(entry.item.task, e) }
          />
        )) }
      </div>
    </div>
  )
}
