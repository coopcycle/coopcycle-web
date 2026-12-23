import React, { useEffect, useState, useMemo } from 'react'
import {useDispatch, useSelector} from 'react-redux'
import _ from 'lodash'
import {useTranslation} from 'react-i18next'
import { Item, Menu, Submenu, Separator, useContextMenu } from 'react-contexify'
import { Checkbox } from 'antd';
import { useDebounce } from "@uidotdev/usehooks";

import {
  cancelTasks,
  completeTasks,
  createTaskList,
  addTaskListItems,
  openMoveToDayModal,
  moveToBottom,
  moveToTop,
  openAddTaskToGroupModal,
  openCreateDeliveryModal,
  openCreateGroupModal,
  openCreateTourModal,
  openReportIncidentModal,
  openSendToWarehouseModal,
  openSendToSubcontractorModal,
  openGiveBackToContractorModal,
  openTaskRescheduleModal,
  openTaskTaskList,
  removeTasksFromGroup,
  restoreTasks,
  setCurrentTask,
  setTaskToShow,
  startTasks,
  toggleTasksGroupPanelExpanded,
  toggleTourPanelExpanded,
  unassignTasks,
  addTagToTasks,
  removeTagFromTasks,
} from '../../redux/actions'
import {selectCouriersWithExclude, selectExpandedTasksGroupsPanelsIds, selectExpandedTourPanelsIds, selectLinkedTasksIds, selectSelectedTasks, selectTaskListsLoading, selectTaskToShow, selectAllTags, selectIsSubcontractingEnabled} from '../../redux/selectors'
import { isDoneBySubcontractor, isForContractor } from '../../utils/subcontract'
import {selectUnassignedTasks} from '../../../coopcycle-frontend-js/logistics/redux'

import 'react-contexify/dist/ReactContexify.css'
import { selectAllTasks, selectSelectedDate, selectTaskIdToTourIdMap, taskListSelectors } from '../../../../shared/src/logistics/redux/selectors'
import { isValidTasksMultiSelect, usePrevious, withOrderTasks } from '../../redux/utils'
import Avatar from '../../../components/Avatar'

export const ASSIGN_MULTI = 'ASSIGN_MULTI'
export const ASSIGN_WITH_LINKED_TASKS_MULTI = 'ASSIGN_WITH_LINKED_TASKS_MULTI'
export const UNASSIGN_SINGLE = 'UNASSIGN_SINGLE'
export const UNASSIGN_MULTI = 'UNASSIGN_MULTI'
export const CANCEL_MULTI = 'CANCEL_MULTI'
export const MOVE_TO_TOP = 'MOVE_TO_TOP'
export const MOVE_TO_BOTTOM = 'MOVE_TO_BOTTOM'
export const MOVE_TO_ANOTHER_DAY_MULTI = 'MOVE_TO_ANOTHER_DAY_MULTI'
export const START_TASKS_MULTI = 'START_TASKS_MULTI'
export const CREATE_GROUP = 'CREATE_GROUP'
export const ADD_TO_GROUP = 'ADD_TO_GROUP'
export const REMOVE_FROM_GROUP = 'REMOVE_FROM_GROUP'
export const RESTORE = 'RESTORE'
export const RESCHEDULE = 'RESCHEDULE'
export const CREATE_DELIVERY = 'CREATE_DELIVERY'
export const SEND_TO_WAREHOUSE = 'SEND_TO_WAREHOUSE'
export const SEND_TO_SUBCONTRACTOR = 'SEND_TO_SUBCONTRACTOR'
export const GIVE_BACK_TO_CONTRACTOR = 'GIVE_BACK_TO_CONTRACTOR'
export const RETRY_FAILED_DELIVERY = 'RETRY_FAILED_DELIVERY'
export const CREATE_TOUR = 'CREATE_TOUR'
export const REPORT_INCIDENT = 'REPORT_INCIDENT'
export const TAG_MULTI = 'TAG_MULTI'
export const COMPLETE_TASKS_MULTI = 'COMPLETE_TASKS_MULTI'

const BulkTagsEditor = ({ tags, selectedTasks }) => {

  const dispatch = useDispatch()

  const tasksByTag = useMemo(() => {
    let result = selectedTasks.reduce((acc, task) => {
      task.tags.forEach(t => {
        acc = {
          ...acc,
          [t.slug]: (acc[t.slug] ?? []).concat([task['@id']])
        }
      })
      return acc
    }, {})

    tags.forEach((t) => {
      if (!result[t.slug]) {
        result = {
          ...result,
          [t.slug]: [],
        }
      }
    })

    return result

  }, [selectedTasks])

  const [checkedList, setCheckedList] = useState(tasksByTag)
  const checkedListDebounced = useDebounce(checkedList, 300);

  useEffect(() => {
    Object.keys(checkedListDebounced).map((tag) => {
      const tasks = checkedListDebounced[tag];
      // Skip "indeterminate" checkboxes
      if (tasks.length === selectedTasks.length || tasks.length === 0) {
        if (tasks.length === selectedTasks.length) {
          dispatch(addTagToTasks(tag, selectedTasks));
        } else {
          dispatch(removeTagFromTasks(tag, selectedTasks));
        }
      }
    })
  }, [checkedListDebounced])

  return (
    <>
      {tags.map((tag, index) => (
      <Item closeOnClick={false} key={`tags-${index}`}>
        <Checkbox
          checked={checkedList[tag.slug].length > 0}
          indeterminate={checkedList[tag.slug].length > 0 && checkedList[tag.slug].length < selectedTasks.length}
          onChange={(e) => {
            if (e.target.checked) {
              setCheckedList({
                ...checkedList,
                [tag.slug]: selectedTasks.map((t) => t['@id']),
              })
            } else {
              setCheckedList({
                ...checkedList,
                [tag.slug]: []
              })
            }
          }}>
            <span>
            <i className="fa fa-circle mr-1" style={{ color: tag.color }}></i>
            <span>{tag.name}</span>
          </span>
        </Checkbox>
      </Item>
      ))}
    </>
  )
}

const useAssignAction = function() {
  const dispatch = useDispatch()
  const date = useSelector(selectSelectedDate)
  const taskLists = useSelector(taskListSelectors.selectAll)

  return async function (username, tasksToAssign) {
    let tasksList = taskLists.find(tl => tl.username === username)

    if (!tasksList) {
      tasksList= await dispatch(createTaskList(date, username))
    }

    return dispatch(addTaskListItems(tasksList.username, tasksToAssign))
  }
}

function _unassign(tasksToUnassign, unassignTasks) {
  const tasksByUsername = _.groupBy(tasksToUnassign, task => task.assignedTo) // legacy : work with tasks selected from several riders, but we limited this case with isValidTasksMultiSelect
  _.forEach(tasksByUsername, (tasks, username) => unassignTasks(username, tasks))
}

export function getAvailableActionsForTasks(selectedTasks, unassignedTasks, linkedTasksIds, selectedTasksBelongsToTour, isSubcontractingEnabled = false) {
  const tasksToUnassign =
  _.filter(selectedTasks, selectedTask =>
    !_.find(unassignedTasks, unassignedTask => unassignedTask['@id'] === selectedTask['@id']))

  const containsOnlyUnassignedTasks = !_.find(selectedTasks, t => t.isAssigned)
  const containsOnlyCancelledTasks = _.every(selectedTasks, t => t.status === 'CANCELLED')

  const containsOnlyGroupedTasks = selectedTasks.every(task => Object.prototype.hasOwnProperty.call(task, 'group') && task.group)
  const containsOnlyLinkedTasks = selectedTasks.every(task => linkedTasksIds.includes(task['@id']))

  const selectedTasksByType = _.countBy(selectedTasks, t => t.type)
  const containsOnePickupAndAtLeastOneDropoff = selectedTasksByType.PICKUP === 1 && selectedTasksByType.DROPOFF > 0
  const containsExactlyOnePickupAndOneDropoff = selectedTasksByType.PICKUP === 1 && selectedTasksByType.DROPOFF === 1 && selectedTasks.length === 2

  if (selectedTasksBelongsToTour) {
    return []
  }

  // A subcontractor accepted them: they are done by its couriers, not ours.
  // They can still be cancelled until it picks the delivery up: the backend
  // cancels at the subcontractor's first, and explains a refusal.
  if (selectedTasks.some(isDoneBySubcontractor)) {
    const canBeStopped = selectedTasks.every(t =>
      t.subcontract?.state === 'accepted' && ['TODO', 'DOING'].includes(t.status))

    // In a chain, we do it for a contractor: it is given back, which stops the subcontractor too
    if (selectedTasks.some(isForContractor)) {
      return isSubcontractingEnabled && canBeStopped && selectedTasks.length === 1 ? [GIVE_BACK_TO_CONTRACTOR] : []
    }

    // Failed there: it is done again with a new delivery
    if (isSubcontractingEnabled && selectedTasks.length === 1 && selectedTasks[0].subcontract?.state === 'failed') {
      return [RETRY_FAILED_DELIVERY]
    }

    return canBeStopped ? [CANCEL_MULTI] : []
  }

  const actions = []

  let selectedTask

  if (selectedTasks.length > 0) {

    const isMultiple = selectedTasks.length > 1

    if (isMultiple) {

      actions.push(START_TASKS_MULTI)
      actions.push(COMPLETE_TASKS_MULTI)

      if (tasksToUnassign.length > 0) {
        actions.push(UNASSIGN_MULTI)
      }

      if (containsOnlyUnassignedTasks) {
        actions.push(ASSIGN_MULTI)
        actions.push(ASSIGN_WITH_LINKED_TASKS_MULTI)
        actions.push(CANCEL_MULTI)
        actions.push(CREATE_GROUP)
        actions.push(CREATE_TOUR)
        actions.push(TAG_MULTI)
      }

      if (containsOnlyGroupedTasks) {
        actions.push(REMOVE_FROM_GROUP)
      }

      if (containsOnePickupAndAtLeastOneDropoff) {
        if (!containsOnlyLinkedTasks) {
          actions.push(CREATE_DELIVERY)
        }
      }

      // The backend resolves each selected task to the (pickup, dropoff) pair it
      // belongs to and deduplicates the pairs, so any set of linked tasks can be
      // relayed — whole pairs, or just one side of several deliveries.
      if (containsOnlyLinkedTasks || containsExactlyOnePickupAndOneDropoff) {
        actions.push(SEND_TO_WAREHOUSE)
      }

    } else {

      selectedTask = selectedTasks[0]

      const isAssigned = !_.find(unassignedTasks, unassignedTask => unassignedTask['@id'] === selectedTask['@id'])

      if (isAssigned) {
        actions.push(UNASSIGN_SINGLE)
        actions.push(MOVE_TO_TOP)
        actions.push(MOVE_TO_BOTTOM)
      } else {
        actions.push(ASSIGN_MULTI)
        actions.push(ASSIGN_WITH_LINKED_TASKS_MULTI)
        actions.push(CREATE_GROUP)
        actions.push(CREATE_TOUR)

        const taskWithGroup = Object.prototype.hasOwnProperty.call(selectedTask, 'group') && selectedTask.group

        if (taskWithGroup) {
          actions.push(REMOVE_FROM_GROUP)
        }
      }

      actions.push(CANCEL_MULTI)
      actions.push(START_TASKS_MULTI)
      actions.push(COMPLETE_TASKS_MULTI)
      actions.push(RESCHEDULE)
      actions.push(REPORT_INCIDENT)

      // A single pickup or dropoff is enough to relay through a warehouse: the backend
      // resolves the linked task. We only offer it when the task actually has a linked
      // partner (i.e. belongs to a delivery/linked pair).
      if ((selectedTask.type === 'PICKUP' || selectedTask.type === 'DROPOFF')
        && linkedTasksIds.includes(selectedTask['@id'])) {
        actions.push(SEND_TO_WAREHOUSE)
      }

    }

    if (containsOnlyUnassignedTasks) {
      actions.push(MOVE_TO_ANOTHER_DAY_MULTI)
      if (!containsOnlyGroupedTasks) {
        actions.push(ADD_TO_GROUP)
      }
    }

    if (containsOnlyCancelledTasks) {
      actions.push(RESTORE)
    }

    // The backend sends the whole delivery: it refuses tasks of several deliveries
    const canBeSubcontracted = selectedTasks.every(t =>
      !t.isAssigned && t.status === 'TODO' && !t.subcontract && linkedTasksIds.includes(t['@id']))
    if (isSubcontractingEnabled && canBeSubcontracted) {
      actions.push(SEND_TO_SUBCONTRACTOR)
    }
  }

  // Tasks we do for a contractor are given back, not cancelled: the contractor
  // must know. The backend gives the whole delivery back, until pickup.
  if (selectedTasks.some(isForContractor)) {
    const cancelActions = [CANCEL_MULTI]
    const filtered = actions.filter(action => !cancelActions.includes(action))

    const canBeGivenBack = selectedTasks.length === 1
      && !['DONE', 'FAILED', 'CANCELLED'].includes(selectedTasks[0].status)
    if (isSubcontractingEnabled && canBeGivenBack) {
      filtered.push(GIVE_BACK_TO_CONTRACTOR)
    }

    return filtered
  }

  return actions
}

const DynamicMenu = () => {

  const { t } = useTranslation()


  const allTags = useSelector(selectAllTags)

  const allTasks = useSelector(selectAllTasks)
  const selectedTasks = useSelector(selectSelectedTasks)
  const unassignedTasks = useSelector(selectUnassignedTasks)

  const linkedTasksIds = useSelector(selectLinkedTasksIds)
  const taskIdToTourIdMap = useSelector(selectTaskIdToTourIdMap)
  const selectedTasksBelongsToTour = selectedTasks.some(t => taskIdToTourIdMap.has(t['@id']))
  const isValidMultiselect = isValidTasksMultiSelect(selectedTasks, taskIdToTourIdMap)
  const couriers = useSelector(selectCouriersWithExclude)
  const tasksListsLoading = useSelector(selectTaskListsLoading)

  // selectors to handle the showing of selected tasks
  const previouslySelectedTasks = usePrevious(selectedTasks || [])
  const expandedTourPanelsIds = useSelector(selectExpandedTourPanelsIds)
  const expandedGroupPanelsIds = useSelector(selectExpandedTasksGroupsPanelsIds)
  const taskToShow = useSelector(selectTaskToShow)

  let selectedOrders =  withOrderTasks(selectedTasks, allTasks, taskIdToTourIdMap)

  const assign = useAssignAction()
  const assignSelectedOrders = (username) => assign(username, selectedOrders)
  const assignSelectedTasks = (username) => assign(username, selectedTasks)

  const isSubcontractingEnabled = useSelector(selectIsSubcontractingEnabled)
  const actions = getAvailableActionsForTasks(selectedTasks, unassignedTasks, linkedTasksIds, selectedTasksBelongsToTour, isSubcontractingEnabled)

  const { hideAll } = useContextMenu({
    id: 'task-contextmenu',
  })

  const dispatch = useDispatch()

  useEffect(() => {
    const newSelectedTasks = _.differenceBy(selectedTasks, previouslySelectedTasks, '@id')

    if (newSelectedTasks.length > 0) {
      const taskToShow = newSelectedTasks[0]

      newSelectedTasks.forEach(task => {
        // if task is in a closed tour, open the tour
        if (taskIdToTourIdMap.has(task['@id']) && !expandedTourPanelsIds.includes(taskIdToTourIdMap.get(task['@id']))) {
          dispatch(toggleTourPanelExpanded(taskIdToTourIdMap.get(task['@id'])))
        }

        if (task.group && !task.isAssigned && !expandedGroupPanelsIds.includes(task.group['@id'])) {
          dispatch(toggleTasksGroupPanelExpanded(task.group['@id']))
        }

        if (task.isAssigned) {
          dispatch(openTaskTaskList(task))
        }
      })

      dispatch(setTaskToShow(taskToShow))

    }
  }, [selectedTasks])

  useEffect(() => {
    if(taskToShow) {
      requestAnimationFrame(() => {
        // detects if the 'task to show' is visible to the user
        // it is quite fragile as it depends on the layout
        const htmlEl = document.querySelector(`.dashboard__aside [data-task-id="${taskToShow['@id']}"]`)
        const rect = htmlEl.getBoundingClientRect()

        const parentPanel = $(htmlEl).closest('.dashboard__panel')[0]
        const parentRect = parentPanel.getBoundingClientRect()

        if (!(rect.top >= parentRect.top - 20 && rect.bottom <= parentRect.bottom + 20)) {
          htmlEl.scrollIntoView()
        }
    })
    }
  }, [taskToShow])

  const tasksToUnassign =
  _.filter(selectedTasks, selectedTask =>
    !_.find(unassignedTasks, unassignedTask => unassignedTask['@id'] === selectedTask['@id']))

  const selectedTask = selectedTasks.length > 0 ? selectedTasks[0] : undefined
  const noActionAvailable = selectedTasks.length > 0 && actions.length === 0
  const doneBySubcontractor = selectedTasks.find(isDoneBySubcontractor)
  const allSelectedTasksDone = selectedTasks.length > 0 && selectedTasks.every(t => t.status === 'DONE')

  return (
    <Menu id="task-contextmenu">
      { isValidMultiselect ?
      <>
        <Item
          hidden={ !(actions.includes(UNASSIGN_SINGLE) && selectedTask) }
          onClick={ () => _unassign([ selectedTask ], (username, tasks) => dispatch(unassignTasks(username, tasks))) }
        >
          { selectedTask && t('ADMIN_DASHBOARD_UNASSIGN_TASK', { id: selectedTask.id }) }
        </Item>
        <Item
          hidden={ !(actions.includes(MOVE_TO_TOP) && selectedTask) }
          onClick={ () => dispatch(moveToTop(selectedTask)) }
        >
          { t('ADMIN_DASHBOARD_MOVE_TO_TOP') }
        </Item>
        <Item
          hidden={ !(actions.includes(MOVE_TO_BOTTOM) && selectedTask) }
          onClick={ () => dispatch(moveToBottom(selectedTask)) }
        >
          { t('ADMIN_DASHBOARD_MOVE_TO_BOTTOM') }
        </Item>
        <Item
          hidden={ !actions.includes(UNASSIGN_MULTI) }
          onClick={ () => _unassign(tasksToUnassign, (username, tasks) => dispatch(unassignTasks(username, tasks))) }
        >
          { t('ADMIN_DASHBOARD_UNASSIGN_TASKS_MULTI', { count: tasksToUnassign.length }) }

      </Item>
      <Submenu label={t('ADMIN_DASHBOARD_ASSIGN_TASKS', { count: selectedTasks.length })} hidden={ !actions.includes(ASSIGN_MULTI)}>
        { tasksListsLoading
          ? (<div className="text-center"><span className="loader loader--dark"></span>&nbsp;{t('ADMIN_DASHBOARD_WAIT_FOR_PREVIOUS_ASSIGN')}</div>)
          : couriers.map((c) =>
            <Item key={c.username} onClick={() => {
                // hide manually menu and submenu
                // https://github.com/fkhadra/react-contexify/issues/172
                hideAll()
                assignSelectedTasks(c.username)
            }}>
              <Avatar username={c.username} />  {c.username}
            </Item>
        )}
      </Submenu>
      <Submenu label={t('ADMIN_DASHBOARD_ASSIGN_DELIVERIES_ORDERS', { count: selectedTasks.length })} hidden={ !actions.includes(ASSIGN_WITH_LINKED_TASKS_MULTI)}>
      { tasksListsLoading
        ? (<div className="text-center"><span className="loader loader--dark"></span>&nbsp;{t('ADMIN_DASHBOARD_WAIT_FOR_PREVIOUS_ASSIGN')}</div>)
        : couriers.map((c) =>
          <Item key={c.username} onClick={() => {
            // hide manually menu and submenu
            // https://github.com/fkhadra/react-contexify/issues/172
            hideAll()
            assignSelectedOrders(c.username)
        }}>
            <Avatar username={c.username} />  {c.username}
          </Item>
      )}
      </Submenu>
      <Submenu label={t('ADMIN_DASHBOARD_TAG_TASKS', { count: selectedTasks.length })} hidden={ !actions.includes(TAG_MULTI)}>
        <BulkTagsEditor tags={allTags} selectedTasks={selectedTasks} />
      </Submenu>
      { !noActionAvailable && <Separator /> }
      <Item
        hidden={ !actions.includes(CANCEL_MULTI) }
        onClick={ () => dispatch(cancelTasks(selectedTasks)) }
      >
        { t('ADMIN_DASHBOARD_CANCEL_TASKS_MULTI', { count: selectedTasks.length }) }
      </Item>
      <Item
        hidden={!actions.includes(START_TASKS_MULTI)}
        onClick={() => dispatch(startTasks(selectedTasks))}
      >
        {t('ADMIN_DASHBOARD_START_TASKS_MULTI', {count: selectedTasks.length})}
      </Item>
      <Item
        hidden={!actions.includes(COMPLETE_TASKS_MULTI)}
        disabled={allSelectedTasksDone}
        onClick={() => dispatch(completeTasks(selectedTasks))}
      >
        {t('ADMIN_DASHBOARD_COMPLETE_TASKS_MULTI', {count: selectedTasks.length})}
      </Item>
      { !noActionAvailable && <Separator /> }
      <Item
        hidden={ !actions.includes(CREATE_GROUP) }
        onClick={ () => dispatch(openCreateGroupModal()) }
      >
        { t('ADMIN_DASHBOARD_CREATE_GROUP') }
      </Item>
      <Item
        hidden={ !actions.includes(ADD_TO_GROUP) }
        onClick={ () => dispatch(openAddTaskToGroupModal(selectedTasks)) }
      >
        { t('ADMIN_DASHBOARD_ADD_TO_GROUP') }
      </Item>
      <Item
        hidden={ !actions.includes(REMOVE_FROM_GROUP) }
        onClick={ () => dispatch(removeTasksFromGroup(selectedTasks)) }
      >
        { t('ADMIN_DASHBOARD_REMOVE_FROM_GROUP') }
      </Item>
      <Item
        hidden={ !actions.includes(CREATE_DELIVERY) }
        onClick={ () => dispatch(openCreateDeliveryModal()) }
      >
        { t('ADMIN_DASHBOARD_CREATE_DELIVERY') }
      </Item>
      <Item
        hidden={ !actions.includes(SEND_TO_WAREHOUSE) }
        onClick={ () => dispatch(openSendToWarehouseModal()) }
      >
        { t('ADMIN_DASHBOARD_SEND_TO_WAREHOUSE') }
      </Item>
      <Item
        hidden={ !actions.includes(SEND_TO_SUBCONTRACTOR) }
        onClick={ () => dispatch(openSendToSubcontractorModal()) }
      >
        { t('ADMIN_DASHBOARD_SEND_TO_SUBCONTRACTOR') }
      </Item>
      <Item
        hidden={ !actions.includes(GIVE_BACK_TO_CONTRACTOR) }
        onClick={ () => dispatch(openGiveBackToContractorModal()) }
      >
        { t('ADMIN_DASHBOARD_GIVE_BACK_TO_CONTRACTOR') }
      </Item>
      <Item
        hidden={ !(actions.includes(RETRY_FAILED_DELIVERY) && selectedTask) }
        onClick={ () => window.open(window.Routing.generate('admin_subcontracting_retry', { id: selectedTask.id }), '_blank') }
      >
        { t('ADMIN_DASHBOARD_RETRY_FAILED_DELIVERY') }
      </Item>
      <Item
        hidden={ !actions.includes(CREATE_TOUR) }
        onClick={ () => dispatch(openCreateTourModal()) }
      >
        { t('ADMIN_DASHBOARD_CREATE_TOUR') }
      </Item>
      <Item
        hidden={ !actions.includes(MOVE_TO_ANOTHER_DAY_MULTI) }
        onClick={ () => dispatch(openMoveToDayModal()) }
      >
        { t('ADMIN_DASHBOARD_MOVE_TO_ANOTHER_DAY_MULTI', { count: selectedTasks.length }) }
      </Item>
      <Item
        hidden={ !actions.includes(RESCHEDULE) }
        onClick={ () => {
          dispatch(setCurrentTask(selectedTasks[0]))
          dispatch(openTaskRescheduleModal())
        }}
        >
        { t('ADMIN_DASHBOARD_RESCHEDULE') }
      </Item>
      <Item
            hidden={ !actions.includes(REPORT_INCIDENT) }
            onClick={ () => dispatch(openReportIncidentModal()) }
          >
            {t("ADMIN_DASHBOARD_REPORT_INCIDENT")}
      </Item>
      <Item
        hidden={ !actions.includes(RESTORE) }
        onClick={ () => dispatch(restoreTasks(selectedTasks)) }
      >
        { t('ADMIN_DASHBOARD_RESTORE') }
      </Item>
      { (noActionAvailable || doneBySubcontractor) && (
        <Item disabled>
          { doneBySubcontractor
            ? t('ADMIN_DASHBOARD_DONE_BY_SUBCONTRACTOR', { name: doneBySubcontractor.subcontract.subcontractor })
            : t('ADMIN_DASHBOARD_NO_ACTION_AVAILABLE') }
        </Item>
      )}
      { selectedTasks.length === 0 && (
        <Item disabled>
          { t('ADMIN_DASHBOARD_NO_SELECTED_TASKS') }
        </Item>
      )}
      </> : <Item disabled={true}>{t('ADMIN_DASHBOARD_INVALID_TASKS_SELECTION')}</Item> }
    </Menu>
  )
}

export default DynamicMenu
