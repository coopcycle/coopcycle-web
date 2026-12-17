import React, { useEffect, useRef, useState } from 'react'
import { DragDropContext } from '@hello-pangea/dnd'
import Split from 'react-split'
import { useHotkey } from '@tanstack/react-hotkeys'
import { Alert, Flex } from 'antd'
import { LoadingOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'

import { ToastContainer } from 'react-toastify'

import {
  setToursEnabled,
  loadOrganizations,
  loadVehicles,
  loadTrailers,
  loadWarehouses,
  selectTasksByIds,
  setPlannedShiftsSyncing,
} from '../redux/actions'
import { UnassignedTasks } from './UnassignedTasks'
import { UnassignedTours } from './UnassignedTours'
import TaskLists from './TaskLists'
import TasksContextMenu from './context-menus/TasksContextMenu'
import { handleDragEnd, handleDragStart } from '../redux/handleDrag'
import { selectCouriers, selectSplitDirection, selectAreToursEnabled, selectVisibleTaskIds, selectIsShiftPlanningEnabled } from '../redux/selectors'
import { useDispatch, useSelector } from 'react-redux'
import VehicleSelectMenu from './context-menus/VehicleSelectMenu'
import {
  useGetRecurrenceRuleGenerationQuery,
  useRecurrenceRulesGenerateOrdersMutation,
  useSyncDispatchMutation,
} from '../../api/slice'
import { selectSelectedDate, createTaskListSuccess } from '../../../shared/src/logistics/redux'

const GENERATION_POLLING_INTERVAL = 3000

function _isRunning(generation) {
  return generation?.status === 'pending' || generation?.status === 'started'
}

const DashboardApp = ({ loadingAnim }) => {

  const dispatch = useDispatch()
  const { t } = useTranslation()

  const toursEnabled = useSelector(selectAreToursEnabled)
  const couriersList = useSelector(selectCouriers)
  const splitDirection = useSelector(selectSplitDirection)
  const date = useSelector(selectSelectedDate)
  const visibleTasksIds = useSelector(selectVisibleTaskIds)
  const isShiftPlanningEnabled = useSelector(selectIsShiftPlanningEnabled)

  useHotkey('Mod+A', () => {
    dispatch(selectTasksByIds(visibleTasksIds));
  })
  useHotkey('Escape', () => {
    dispatch(selectTasksByIds([]))
  })

  const [generation, setGeneration] = useState(null)

  const generationRequested = useRef(false)
  const plannedShiftsRequested = useRef(false)

  const [ syncDispatch ] = useSyncDispatchMutation()

  const [
    generateOrders,
    {
      isError: isGenerateOrdersRequestError,
      data: queuedGeneration,
    },
  ] = useRecurrenceRulesGenerateOrdersMutation()

  // The endpoint only reports that the date was queued - the orders are made on
  // a worker - so follow the run by its own URI, and stop asking once it is over.
  const { data: polledGeneration } = useGetRecurrenceRuleGenerationQuery(
    generation?.['@id'],
    {
      skip: !generation,
      pollingInterval: _isRunning(generation) ? GENERATION_POLLING_INTERVAL : 0,
    },
  )

  const isGeneratingOrders = _isRunning(generation)
  const isGenerateOrdersError =
    isGenerateOrdersRequestError || generation?.status === 'failed'

  const splitRef = useRef(),
    splitCollapseAction = () => {
      if (!toursEnabled) {
        dispatch(setToursEnabled(true))
        splitRef.current.split.setSizes([33.33, 33.33, 33.33])
      } else {
        dispatch(setToursEnabled(false))
        splitRef.current.split.collapse(1)
      }
    }

  const children = [
    <UnassignedTasks key="split_unassigned" />,
    <UnassignedTours
      key="split_unassigned_tours"
      splitCollapseAction={splitCollapseAction}
    />,
    <TaskLists key="split_task_lists" couriersList={couriersList} />,
  ]

  const sizes = toursEnabled ? [33.33, 33.33, 33.33] : [50, 0 , 50]

  useEffect(() => {
    dispatch(loadOrganizations())
    dispatch(loadVehicles())
    dispatch(loadTrailers())
    dispatch(loadWarehouses())

    loadingAnim.stop()
    loadingAnim.destroy()
    // fix : may already have been remvoed when running in react strict mode
    if (document.querySelector('.dashboard__loader')) {
      document.querySelector('.dashboard__loader').remove()
    }
  }, [])

  useEffect(() => {
    const latest = polledGeneration ?? queuedGeneration

    if (latest) {
      setGeneration(latest)
    }
  }, [polledGeneration, queuedGeneration])

  useEffect(() => {
    // A ref, not the mutation's own isUninitialized: StrictMode runs this effect
    // twice on mount, and both runs read the same render - so isUninitialized is
    // still true on the second one, and the date gets asked for twice.
    if (generationRequested.current) {
      return
    }

    if (date.isBefore(new Date(), 'day')) {
      return
    }

    generationRequested.current = true
    generateOrders(date)
  }, [date, generateOrders]);

  useEffect(() => {
    // Same as the recurrence rules: the couriers planned in the shift planning
    // get their (empty) task list for the day when the dispatch is opened.
    if (plannedShiftsRequested.current || !isShiftPlanningEnabled) {
      return
    }

    if (date.isBefore(new Date(), 'day')) {
      return
    }

    plannedShiftsRequested.current = true
    dispatch(setPlannedShiftsSyncing(true))

    syncDispatch({ date: date.format('YYYY-MM-DD') })
      .unwrap()
      .then(({ taskLists }) => {
        taskLists.forEach(taskList => dispatch(createTaskListSuccess(taskList)))
      })
      .catch(error => {
        // Not blocking: the dispatcher can still add the couriers by hand
        // eslint-disable-next-line no-console
        console.error('Could not create the task lists of the planned shifts', error)
      })
      .finally(() => dispatch(setPlannedShiftsSyncing(false)))
  }, [date, isShiftPlanningEnabled, syncDispatch, dispatch]);

  return (
    <div className="dashboard__aside-container">
      {isGeneratingOrders || isGenerateOrdersError ? (
        <Alert
          banner
          className="dashboard__generate-orders-status"
          type={isGenerateOrdersError ? 'error' : 'info'}
          showIcon={isGenerateOrdersError}
          message={
            isGenerateOrdersError ? (
              t('DASHBOARD_GENERATE_ORDERS_ERROR')
            ) : (
              <Flex align="center" gap="small">
                <LoadingOutlined spin /> {t('DASHBOARD_GENERATING_ORDERS')}
              </Flex>
            )
          }
        />
      ) : null}
      <DragDropContext
        // https://github.com/atlassian/@hello-pangea/dnd/blob/master/docs/patterns/multi-drag.md
        onDragStart={ (result) => dispatch(handleDragStart(result)) }
        onDragEnd={ (result) => dispatch(handleDragEnd(result)) }>
        <Split
          ref={ splitRef }
          sizes={ sizes }
          direction={ splitDirection }
          minSize={ splitDirection === 'vertical' ? 50 : 25 }
          style={{ display: 'flex', flexDirection: splitDirection === 'vertical' ? 'column' : 'row', width: '100%' }}
          // We need to use a "key" prop,
          // to force a re-render when the direction has changed
          key={ (splitDirection + (toursEnabled ? '-tours' : '')) }>
          { children }
        </Split>
      </DragDropContext>
      <TasksContextMenu />
      <VehicleSelectMenu />
      <ToastContainer />
    </div>
  )
}

export default DashboardApp
