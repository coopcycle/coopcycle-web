import React, { useCallback, useMemo, useRef } from 'react'
import { useDispatch, useSelector } from 'react-redux'
import { useTranslation } from 'react-i18next'
import { Button, Empty, Segmented, Space, Tooltip } from 'antd'
import {
  LockOutlined,
  UnlockOutlined,
  ZoomInOutlined,
  ZoomOutOutlined,
} from '@ant-design/icons'
import { useContextMenu } from 'react-contexify'
import clsx from 'clsx'
import moment from 'moment'

import { selectSelectedDate } from '../../../coopcycle-frontend-js/logistics/redux'
import {
  selectHiddenCouriersSetting,
  selectLinkedTaskGroups,
  selectTaskLists,
  selectTaskListsLoading,
  selectTimelineFullDay,
  selectTimelineLocked,
  selectTimelineZoom,
  selectTimezone,
} from '../../redux/selectors'
import { selectTask, setGeneralSettings } from '../../redux/actions'
import { commitTimelineDrag } from '../../redux/commitTimelineDrag'

import {
  GUTTER_WIDTH,
  RULER_HEIGHT,
  ZOOM_STEPS,
  hourRangeFor,
  makeGeometry,
} from './geometry'
import HourRuler from './HourRuler'
import LinkedTasks from './LinkedTasks'
import NowCursor from './NowCursor'
import TimelineRow from './TimelineRow'
import { dayStartOf, shiftSpan, taskSpan } from './time'
import { Dispatch, RowItem, Task, TaskList } from './types'
import { useDragGhost } from './useDragGhost'
import { useTimelineLayout } from './useTimelineLayout'
import { useDayShifts } from '../useDayShifts'
import { DragResult, useTimelineDrag } from './useTimelineDrag'
import { selectAllTasks } from '../../../coopcycle-frontend-js/logistics/redux'
import { selectVisibleTaskIds } from '../../redux/selectors'

/**
 * The board as a day: riders down the side, the clock across the top.
 *
 * Reads the same store the map view does -- no fetching of its own beyond the
 * roster -- so live updates, filters and selection all carry across between
 * the two views without anything extra.
 */
export default function TimelineView() {

  const dispatch = useDispatch() as Dispatch
  const { t } = useTranslation()

  const date = useSelector(selectSelectedDate)
  const timezone = useSelector(selectTimezone)
  const taskLists = useSelector(selectTaskLists)
  const hiddenCouriers = useSelector(selectHiddenCouriersSetting)
  const taskListsLoading = useSelector(selectTaskListsLoading)
  const zoom = useSelector(selectTimelineZoom)
  const fullDay = useSelector(selectTimelineFullDay)
  const locked = useSelector(selectTimelineLocked)
  const allTasks = useSelector(selectAllTasks)
  const visibleTaskIds = useSelector(selectVisibleTaskIds)

  const { shiftsByUsername, activities } = useDayShifts()

  const { show: showTaskMenu } = useContextMenu({ id: 'task-contextmenu' })

  const scrollRef = useRef<HTMLDivElement>(null)
  // Where minute 0 of the shown range sits on screen. Scrolled far enough to
  // the right this is off the left of the window, or negative -- which is
  // correct for turning a clientX into a minute, and useless for hit-testing.
  const bodyLeftRef = useRef(0)
  // An x that is always inside the rows: just past the sticky gutter, which
  // stays pinned to the left edge of the scroll container however far the day
  // is scrolled. Used only to find which row the pointer is over.
  const rowProbeXRef = useRef(0)

  const dayStart = useMemo(
    () => dayStartOf(date, timezone),
    [ date, timezone ],
  )

  const couriers = useMemo(
    () => (taskLists as TaskList[])
      .filter(taskList => !hiddenCouriers.includes(taskList.username)),
    [ taskLists, hiddenCouriers ],
  )

  // The unassigned row first, then a row per courier. Memoised because the
  // whole day's layout is keyed on it.
  const usernames = useMemo(
    () => [ null, ...couriers.map(taskList => taskList.username) ] as Array<string | null>,
    [ couriers ],
  )

  const layout = useTimelineLayout(usernames, dayStart)
  const linkedGroups = useSelector(selectLinkedTaskGroups) as string[][]
  const selectedTasks = useSelector(
    (state: Record<string, unknown>) => state.selectedTasks as string[])

  // The hours worth showing: the day's work and the day's roster, with an hour
  // of air either side. Recomputed only when the data, the date or the zoom
  // change -- never mid-drag, which would move every block under the pointer.
  const geometry = useMemo(() => {
    const visible = new Set<string>(visibleTaskIds)

    const spans = [
      ...(allTasks as Task[])
        .filter(task => visible.has(task['@id']))
        .map(task => taskSpan(task, dayStart))
        .filter((span): span is { start: number; end: number } => span !== null),
      ...Array.from(shiftsByUsername.values()).flat()
        .map(shift => shiftSpan(shift, dayStart)),
    ]

    return makeGeometry(hourRangeFor(spans, fullDay), zoom)
  }, [ allTasks, visibleTaskIds, shiftsByUsername, dayStart, fullDay, zoom ])

  const startMinuteOf = useCallback((iri: string) => {
    const task = (allTasks as Task[]).find(t => t['@id'] === iri)
    const span = task ? taskSpan(task, dayStart) : null

    return span ? span.start : null
  }, [ allTasks, dayStart ])

  const rowAt = useCallback((clientY: number) => {
    const element = document.elementFromPoint(
      rowProbeXRef.current,
      clientY,
    )?.closest('.dashboard__timeline__row') as HTMLElement | null

    if (!element) {
      return undefined
    }

    return element.dataset.username || null
  }, [])

  const bodyLeft = useCallback(() => bodyLeftRef.current, [])

  const onCommit = useCallback((result: DragResult) => {
    dispatch(commitTimelineDrag(result, startMinuteOf))
  }, [ dispatch, startMinuteOf ])

  // A modification already in flight is rolled back or superseded on its own
  // terms; starting another on top of it is a good way to lose one of them.
  const { drag, didDrag, handlers } = useTimelineDrag({
    geometry,
    rowAt,
    bodyLeft,
    onCommit,
    // Locked is the dispatcher's own choice; loading is the board's. Either
    // one means this gesture must not start.
    disabled: locked || taskListsLoading,
  })

  const onPointerDown = useCallback((
    e: React.PointerEvent,
    mode: Parameters<typeof handlers.start>[1],
    subject: Parameters<typeof handlers.start>[2],
  ) => {
    const rect = scrollRef.current?.getBoundingClientRect()

    if (rect) {
      bodyLeftRef.current = rect.left + GUTTER_WIDTH - (scrollRef.current?.scrollLeft ?? 0)
      rowProbeXRef.current = rect.left + GUTTER_WIDTH + 1
    }

    handlers.start(e, mode, subject)
  }, [ handlers ])

  const preview = useDragGhost(drag, dayStart)

  const onContextMenu = useCallback((item: RowItem, e: React.MouseEvent) => {
    e.preventDefault()

    if (item['@type'] === 'Tour' || String(item['@id']).startsWith('/api/tours')) {
      return
    }

    dispatch(selectTask(item))
    showTaskMenu({ event: e, props: item })
  }, [ dispatch, showTaskMenu ])

  // setGeneralSettings is declared in a JavaScript module with createAction and
  // no payload type, so TypeScript reads its payload as void.
  const setSettings = setGeneralSettings as unknown as
    (payload: Record<string, unknown>) => unknown

  const updateSettings = (payload: Record<string, unknown>) =>
    dispatch(setSettings(payload))

  const setZoom = (next: number) => updateSettings({ timelineZoom: next })

  const zoomIndex = Math.max(0, ZOOM_STEPS.indexOf(zoom))

  return (
    <div className={ clsx('dashboard__timeline', {
      'dashboard__timeline--dragging': drag !== null,
      'dashboard__timeline--locked': locked,
    }) }>

      <div className="dashboard__timeline__toolbar">
        <Space>
          <Segmented
            size="small"
            value={ fullDay ? 'day' : 'auto' }
            onChange={ value => updateSettings({ timelineFullDay: value === 'day' }) }
            options={ [
              { label: t('ADMIN_DASHBOARD_TIMELINE_RANGE_AUTO'), value: 'auto' },
              { label: t('ADMIN_DASHBOARD_TIMELINE_RANGE_FULL_DAY'), value: 'day' },
            ] }
          />
          { /* Left, not the default top: these two sit hard against the right
               edge of the window, where a tooltip opening outwards widens the
               page and brings up a horizontal scrollbar. */ }
          { /* Reading the board means clicking about on it, and on a chart
               where everything is draggable a click that slips by three
               pixels is an edit. The lock puts the day beyond reach so it can
               be read without that risk. */ }
          <Tooltip
            title={ locked
              ? t('ADMIN_DASHBOARD_TIMELINE_UNLOCK')
              : t('ADMIN_DASHBOARD_TIMELINE_LOCK') }
            placement="left">
            <Button
              size="small"
              type={ locked ? 'primary' : 'default' }
              aria-pressed={ locked }
              icon={ locked ? <LockOutlined /> : <UnlockOutlined /> }
              onClick={ () => updateSettings({ timelineLocked: !locked }) }
            />
          </Tooltip>

          <Space.Compact>
            <Tooltip
              title={ t('ADMIN_DASHBOARD_TIMELINE_ZOOM_OUT') }
              placement="left">
              <Button
                size="small"
                icon={ <ZoomOutOutlined /> }
                disabled={ zoomIndex === 0 }
                onClick={ () => setZoom(ZOOM_STEPS[zoomIndex - 1]) }
              />
            </Tooltip>
            <Tooltip
              title={ t('ADMIN_DASHBOARD_TIMELINE_ZOOM_IN') }
              placement="left">
              <Button
                size="small"
                icon={ <ZoomInOutlined /> }
                disabled={ zoomIndex === ZOOM_STEPS.length - 1 }
                onClick={ () => setZoom(ZOOM_STEPS[zoomIndex + 1]) }
              />
            </Tooltip>
          </Space.Compact>
        </Space>
      </div>

      <div
        className="dashboard__timeline__scroll"
        ref={ scrollRef }
        onPointerMove={ handlers.move }
        onPointerUp={ handlers.end }
        onPointerCancel={ handlers.cancel }>

        <div
          className="dashboard__timeline__grid"
          style={ {
            width: GUTTER_WIDTH + geometry.contentWidth,
            // The hour gridlines are painted in CSS, so the scale has to reach
            // the stylesheet; zoom changes it on every row at once.
            '--timeline-px-per-hour': `${geometry.pxPerHour}px`,
          } as React.CSSProperties }>

          <div className="dashboard__timeline__header" style={{ height: RULER_HEIGHT }}>
            <div
              className="dashboard__timeline__header__gutter"
              style={{ width: GUTTER_WIDTH }}>
              { moment(date).format('ll') }
            </div>
            <HourRuler geometry={ geometry } />
          </div>

          <div className="dashboard__timeline__rows">
            { layout.rows.map(row => (
              <TimelineRow
                key={ row.username ?? '__unassigned__' }
                row={ row }
                label={ row.username ?? t('ADMIN_DASHBOARD_TIMELINE_UNASSIGNED') }
                geometry={ geometry }
                dayStart={ dayStart }
                shifts={ row.username === null
                  ? []
                  : shiftsByUsername.get(row.username) ?? [] }
                activities={ activities }
                draggable={ !locked && !taskListsLoading }
                onPointerDown={ onPointerDown }
                onContextMenu={ onContextMenu }
                didDrag={ didDrag }
                preview={ preview }
              />
            )) }
          </div>

          <LinkedTasks
            geometry={ geometry }
            layout={ layout }
            groups={ linkedGroups }
            selected={ selectedTasks }
          />

          { couriers.length === 0 && (
            <Empty
              className="my-4"
              description={ t('ADMIN_DASHBOARD_TIMELINE_NO_COURIERS') }
            />
          ) }

          <NowCursor geometry={ geometry } dayStart={ dayStart } />
        </div>

        { drag?.moved && (
          <div className="dashboard__timeline__drag-hint">
            { drag.username !== drag.subject.username
              // The hours are pinned for the length of a cross-row drag, so
              // repeating them would be telling the dispatcher nothing. Who
              // the task is about to belong to is the news.
              ? (drag.username ?? t('ADMIN_DASHBOARD_TIMELINE_UNASSIGNED'))
              : (
                <>
                  { moment(dayStart).add(drag.start, 'minutes').format('LT') }
                  { ' – ' }
                  { moment(dayStart).add(drag.end, 'minutes').format('LT') }
                </>
              ) }
          </div>
        ) }
      </div>
    </div>
  )
}
