import _ from 'lodash'
import moment from 'moment'
import { toast } from 'react-toastify'
import i18next from 'i18next'
import { subcontractingErrorMessage } from '../utils/subcontract'

import { taskComparator, isInDateRange, withoutItemsIRIs } from './utils'
import {
  selectSelectedDate,
  createTaskListRequest,
  createTaskListSuccess,
  createTaskListFailure
} from '../../coopcycle-frontend-js/logistics/redux'
import {
  isTaskListRequestSuperseded,
  selectExpandedTaskListPanelsIds,
  selectNav,
  selectNextWorkingDay,
  selectCouriers,
  selectPendingTaskListRequests,
  selectSelectedTasks,
  selectTaskLists,
  selectTimezone,
} from './selectors';
import { createAction } from '@reduxjs/toolkit'
import { selectTaskById, selectTaskListByUsername, selectItemAssignedTo, selectTourById } from '../../../shared/src/logistics/redux/selectors'
import { createClient } from '../utils/client'

export const UPDATE_TASK = 'UPDATE_TASK'
export const OPEN_ADD_USER = 'OPEN_ADD_USER'
export const CLOSE_ADD_USER = 'CLOSE_ADD_USER'
export const MODIFY_TASK_LIST_REQUEST = 'MODIFY_TASK_LIST_REQUEST'
export const MODIFY_TASK_LIST_REQUEST_SUCCESS = 'MODIFY_TASK_LIST_REQUEST_SUCCESS'
export const MODIFY_TASK_LIST_REQUEST_FAILURE = 'MODIFY_TASK_LIST_REQUEST_FAILURE'
export const MODIFY_TASK_LIST_REQUEST_DISCARDED = 'MODIFY_TASK_LIST_REQUEST_DISCARDED'
export const TASK_LISTS_UPDATED = 'TASK_LISTS_UPDATED'
export const TOGGLE_POLYLINE = 'TOGGLE_POLYLINE'
export const TOGGLE_TASK = 'TOGGLE_TASK'
export const SELECT_TASK = 'SELECT_TASK'
export const SELECT_TASKS = 'SELECT_TASKS'
export const CLEAR_SELECTED_TASKS = 'CLEAR_SELECTED_TASKS'
export const SET_TASK_LIST_GROUP_MODE = 'SET_TASK_LIST_GROUP_MODE'
export const REMOVE_TASK = 'REMOVE_TASK'

export const SET_GEOLOCATION = 'SET_GEOLOCATION'
export const SCAN_POSITIONS = 'SCAN_POSITIONS'
export const OPEN_NEW_TASK_MODAL = 'OPEN_NEW_TASK_MODAL'
export const CLOSE_NEW_TASK_MODAL = 'CLOSE_NEW_TASK_MODAL'
export const SET_CURRENT_TASK = 'SET_CURRENT_TASK'
export const CREATE_TASK_REQUEST = 'CREATE_TASK_REQUEST'
export const CREATE_TASK_SUCCESS = 'CREATE_TASK_SUCCESS'
export const CREATE_TASK_FAILURE = 'CREATE_TASK_FAILURE'
export const COMPLETE_TASK_FAILURE = 'COMPLETE_TASK_FAILURE'
export const CANCEL_TASK_FAILURE = 'CANCEL_TASK_FAILURE'
export const RESTORE_TASK_FAILURE = 'RESTORE_TASK_FAILURE'

export const OPEN_FILTERS_MODAL = 'OPEN_FILTERS_MODAL'
export const CLOSE_FILTERS_MODAL = 'CLOSE_FILTERS_MODAL'
export const SET_FILTER_VALUE = 'SET_FILTER_VALUE'
export const setMapFilterValue = createAction('SET_MAP_FILTER_VALUE')
export const RESET_FILTERS = 'RESET_FILTERS'

export const OPEN_SETTINGS = 'OPEN_SETTINGS'
export const CLOSE_SETTINGS = 'CLOSE_SETTINGS'

export const LOAD_TASK_EVENTS_REQUEST = 'LOAD_TASK_EVENTS_REQUEST'
export const LOAD_TASK_EVENTS_SUCCESS = 'LOAD_TASK_EVENTS_SUCCESS'
export const LOAD_TASK_EVENTS_FAILURE = 'LOAD_TASK_EVENTS_FAILURE'

export const OPEN_EXPORT_MODAL = 'OPEN_EXPORT_MODAL'
export const CLOSE_EXPORT_MODAL = 'CLOSE_EXPORT_MODAL'

export const startOptimRequest = createAction('START_OPTIM_REQUEST')
export const setOptimResult = createAction('SET_OPTIM_RESULT')

export const RIGHT_PANEL_MORE_THAN_HALF = 'RIGHT_PANEL_MORE_THAN_HALF'
export const RIGHT_PANEL_LESS_THAN_HALF = 'RIGHT_PANEL_LESS_THAN_HALF'

export const OPEN_RECURRENCE_RULE_MODAL = 'OPEN_RECURRENCE_RULE_MODAL'
export const CLOSE_RECURRENCE_RULE_MODAL = 'CLOSE_RECURRENCE_RULE_MODAL'
export const SET_CURRENT_RECURRENCE_RULE = 'SET_CURRENT_RECURRENCE_RULE'
export const UPDATE_RECURRENCE_RULE_REQUEST = 'UPDATE_RECURRENCE_RULE_REQUEST'
export const UPDATE_RECURRENCE_RULE_SUCCESS = 'UPDATE_RECURRENCE_RULE_SUCCESS'
export const DELETE_RECURRENCE_RULE_SUCCESS = 'DELETE_RECURRENCE_RULE_SUCCESS'
export const UPDATE_RECURRENCE_RULE_ERROR = 'UPDATE_RECURRENCE_RULE_ERROR'
export const SHOW_RECURRENCE_RULES = 'SHOW_RECURRENCE_RULES'

export const DELETE_GROUP_SUCCESS = 'DELETE_GROUP_SUCCESS'
export const EDIT_GROUP_SUCCESS = 'EDIT_GROUP_SUCCESS'

export const OPEN_CREATE_GROUP_MODAL = 'OPEN_CREATE_GROUP_MODAL'
export const CLOSE_CREATE_GROUP_MODAL = 'CLOSE_CREATE_GROUP_MODAL'

export const OPEN_REPORT_INCIDENT_MODAL = 'OPEN_REPORT_INCIDENT_MODAL'
export const CLOSE_REPORT_INCIDENT_MODAL = 'CLOSE_REPORT_INCIDENT_MODAL'

export const OPEN_ADD_TASK_TO_GROUP_MODAL = 'OPEN_ADD_TASK_TO_GROUP_MODAL'
export const CLOSE_ADD_TASK_TO_GROUP_MODAL = 'CLOSE_ADD_TASK_TO_GROUP_MODAL'
export const ADD_TASK_TO_GROUP_REQUEST = 'ADD_TASK_TO_GROUP_REQUEST'
export const ADD_TASKS_TO_GROUP_SUCCESS = 'ADD_TASKS_TO_GROUP_SUCCESS'

export const REMOVE_TASK_FROM_GROUP_REQUEST = 'REMOVE_TASK_FROM_GROUP_REQUEST'
export const REMOVE_TASKS_FROM_GROUP_SUCCESS = 'REMOVE_TASKS_FROM_GROUP_SUCCESS'

export const CREATE_GROUP_REQUEST = 'CREATE_GROUP_REQUEST'
export const CREATE_GROUP_SUCCESS = 'CREATE_GROUP_SUCCESS'

export const OPEN_CREATE_DELIVERY_MODAL = 'OPEN_CREATE_DELIVERY_MODAL'
export const CLOSE_CREATE_DELIVERY_MODAL = 'CLOSE_CREATE_DELIVERY_MODAL'

export const OPEN_SEND_TO_WAREHOUSE_MODAL = 'OPEN_SEND_TO_WAREHOUSE_MODAL'
export const CLOSE_SEND_TO_WAREHOUSE_MODAL = 'CLOSE_SEND_TO_WAREHOUSE_MODAL'

export const OPEN_SEND_TO_SUBCONTRACTOR_MODAL = 'OPEN_SEND_TO_SUBCONTRACTOR_MODAL'
export const CLOSE_SEND_TO_SUBCONTRACTOR_MODAL = 'CLOSE_SEND_TO_SUBCONTRACTOR_MODAL'
export const OPEN_GIVE_BACK_TO_CONTRACTOR_MODAL = 'OPEN_GIVE_BACK_TO_CONTRACTOR_MODAL'
export const CLOSE_GIVE_BACK_TO_CONTRACTOR_MODAL = 'CLOSE_GIVE_BACK_TO_CONTRACTOR_MODAL'

export const OPEN_TASK_RESCHEDULE_MODAL = 'OPEN_TASK_RESCHEDULE_MODAL'
export const CLOSE_TASK_RESCHEDULE_MODAL = 'CLOSE_TASK_RESCHEDULE_MODAL'

export const OPEN_MOVE_TO_DAY_MODAL = 'OPEN_MOVE_TO_DAY_MODAL'
export const CLOSE_MOVE_TO_DAY_MODAL = 'CLOSE_MOVE_TO_DAY_MODAL'

export const CREATE_TOUR_REQUEST = 'CREATE_TOUR_REQUEST'
export const CREATE_TOUR_REQUEST_SUCCESS = 'CREATE_TOUR_REQUEST_SUCCESS'
export const MODIFY_TOUR_REQUEST = 'MODIFY_TOUR_REQUEST'
export const MODIFY_TOUR_REQUEST_SUCCESS = 'MODIFY_TOUR_REQUEST_SUCCESS'
export const MODIFY_TOUR_REQUEST_ERROR = 'MODIFY_TOUR_REQUEST_ERROR'
export const TOGGLE_TOUR_LOADING = 'TOGGLE_TOUR_LOADING'
export const UPDATE_TOUR = 'UPDATE_TOUR'
export const DELETE_TOUR_SUCCESS = 'DELETE_TOUR_SUCCESS'

export const INSERT_IN_UNASSIGNED_TOURS = 'INSERT_IN_UNASSIGNED_TOURS'

export const SET_TOURS_ENABLED = 'SET_TOURS_ENABLED'

export const setUnassignedTasksLoading = createAction('SET_UNASSIGNEDTASKS_LOADING')
export const appendToUnassignedTasks = createAction('APPEND_TO_UNASSIGNED_TASKS')
export const insertInUnassignedTasks = createAction('INSERT_IN_UNASSIGNED_TASKS')
export const appendToUnassignedTours = createAction('APPEND_TO_UNASSIGNED_TOURS')
export const insertInUnassignedTours = createAction('INSERT_IN_UNASSIGNED_TOURS')

export const startTaskFailure = createAction('START_TASK_FAILURE')

export const loadOrganizationsSuccess = createAction('LOAD_ORGANIZATIONS_SUCCESS')
export const loadVehiclesSuccess = createAction('LOAD_VEHICLES_SUCCESS')
export const loadTrailersSuccess = createAction('LOAD_TRAILERS_SUCCESS')
export const loadWarehousesSuccess = createAction('LOAD_WAREHOUSES_SUCCESS')

export const toggleTourPanelExpanded = createAction('TOGGLE_TOUR_PANEL_EXPANDED')
export const toggleTaskListPanelExpanded = createAction('TASKLIST_PANEL_EXPANDED')
export const toggleTasksGroupPanelExpanded = createAction('TASKS_GROUP_PANEL_EXPANDED')
export const setTaskToShow = createAction('SET_TASK_TO_SHOW')

export const openTaskTaskList = function(task) {
  return function(dispatch, getState) {
    if (task.isAssigned) {
      const taskList = selectTaskListByUsername(getState(), {username: task.assignedTo})
      const expandedTaskListPanelsIds = selectExpandedTaskListPanelsIds(getState())
      // safeguard for TaskList not undefined because of https://github.com/coopcycle/coopcycle-web/issues/4348
      if (taskList && !expandedTaskListPanelsIds.includes(taskList['@id'])) {
        dispatch(toggleTaskListPanelExpanded(taskList['@id']))
      }
    }
  }
}

/**
 * This action assign a task after another when you linked the two markers on the map
 * @param {string} username - Username of the rider to which we assign
 * @param {Object} task - Task we want to assign after the "after" task
 * @param {Object} task - Task pointed on the map
 */
export function assignAfter(username, task, after) {

  return function(dispatch, getState) {

    let state = getState()
    let taskLists = selectTaskLists(state)

    const taskList = _.find(taskLists, taskList => taskList.username === username)
    const taskIndex = _.findIndex(
      taskList.items,
      t => taskComparator(selectTaskById(getState(), t), after['@id'])
    )

    if (-1 !== taskIndex) {
      dispatch(addTaskListItems(username, [ task ], taskIndex + 1))
    }
  }
}

/**
 * Unassign tasks or tours
 * @param {string} username - Username of the rider
 * @param {Array.Object} items - Items (tasks or tours) to be unassigned
 */
export function unassignTasks(username, items) {

  if (!Array.isArray(items)) {
    items = [ items ]
  }

  return async function(dispatch, getState) {

    if (items.length === 0) {
      return
    }

    // The updated list, or nothing if the request failed and was rolled back
    return dispatch(removeTaskListItems(username, items))
  }
}

export function _updateTask(task) {
  return {type: UPDATE_TASK, task}
}

export function openAddUserModal() {
  return {type: OPEN_ADD_USER}
}

export function closeAddUserModal() {
  return {type: CLOSE_ADD_USER}
}

/**
 * Expand a list of task list items (tasks *and* tours IRIs) into the list of
 * task IRIs it actually contains.
 * @param {Object} state - Redux state
 * @param {Array.string} items - Items IRIs (tasks and tours)
 * @returns {Array.string} Task IRIs
 */
function taskListItemsToTaskIds(state, items) {
  return (items || []).reduce((acc, item) => {
    if (item.startsWith('/api/tours')) {
      const tour = selectTourById(state, item)
      if (tour) {
        acc.push(...tour.items)
      }
    } else {
      acc.push(item)
    }
    return acc
  }, [])
}

/**
 * The task list is updated optimistically, i.e. before the API confirms the change.
 * We need to reflect the assignment on the tasks themselves as well, otherwise
 * `task.isAssigned` & `task.assignedTo` stay stale until the WebSocket event arrives,
 * and the tasks may be filtered out of the dashboard in the meantime.
 * @param {Object} state - Redux state
 * @param {Array.string} items - New items IRIs (tasks and tours)
 * @param {Array.string} previousItems - Previous items IRIs (tasks and tours)
 */
function assignmentChangeSet(state, items, previousItems) {
  const assignedTaskIds = taskListItemsToTaskIds(state, items)
  const unassignedTaskIds = taskListItemsToTaskIds(state, previousItems)
    .filter(taskId => !assignedTaskIds.includes(taskId))

  return { assignedTaskIds, unassignedTaskIds }
}

/**
 * Monotonic id, incremented for every task list modification we initiate. It lets us
 * tell whether an API response (or a WebSocket event) still describes the most recent
 * state we asked for, or whether it has been superseded in the meantime.
 */
let lastTaskListRequestId = 0

export const nextTaskListRequestId = () => ++lastTaskListRequestId

/**
 * @param {string} username - Username of the rider to which we assign
 * @param {Array.string} items - Items to be assigned, list of tasks and tours URIs to be assigned
 * @param {Array.string} previousItems - Items to be assigned, list of tasks and tours URIs to be assigned
 * @param {Object} options
 * @param {Array.string} options.assignedTaskIds - Task IRIs now assigned to username
 * @param {Array.string} options.unassignedTaskIds - Task IRIs no longer assigned to username
 * @param {number} options.requestId - Id of this modification, @see nextTaskListRequestId
 * @param {boolean} options.isApiRequest - Whether an API call is going to follow
 */
export function modifyTaskListRequest(username, items, previousItems, options = {}) {
  const { assignedTaskIds = [], unassignedTaskIds = [], requestId = null, isApiRequest = false } = options

  return {
    type: MODIFY_TASK_LIST_REQUEST,
    username, items, previousItems,
    assignedTaskIds, unassignedTaskIds, requestId, isApiRequest,
  }
}

export function modifyTaskListRequestSuccess(taskList, requestId = null) {
  return { type: MODIFY_TASK_LIST_REQUEST_SUCCESS, taskList, username: taskList?.username, requestId }
}

/**
 * The PUT failed: roll back the optimistic update, so that the dispatcher does not
 * keep working on (and later persist) a task list the API never accepted.
 * @param {string} username - Username of the rider
 * @param {Array.string} items - Items IRIs to restore
 * @param {Object} options
 * @param {Array.string} options.assignedTaskIds - Task IRIs to mark as assigned to username again
 * @param {Array.string} options.unassignedTaskIds - Task IRIs to mark as unassigned again
 * @param {number} options.requestId - Id of the modification that failed
 */
export function modifyTaskListRequestFailure(username, items, options = {}) {
  const { assignedTaskIds = [], unassignedTaskIds = [], requestId = null } = options

  return { type: MODIFY_TASK_LIST_REQUEST_FAILURE, username, items, assignedTaskIds, unassignedTaskIds, requestId }
}

/**
 * A newer modification of the same task list was initiated while this one was in
 * flight: its outcome is obsolete, we only stop tracking it. Applying it would
 * overwrite the more recent state the dispatcher is looking at.
 * @param {string} username - Username of the rider
 * @param {number} requestId - Id of the discarded modification
 */
export function modifyTaskListRequestDiscarded(username, requestId) {
  return { type: MODIFY_TASK_LIST_REQUEST_DISCARDED, username, requestId }
}

export const setTaskListsLoading = createAction('SET_TASKLISTS_LOADING')
export const setPlannedShiftsSyncing = createAction('SET_PLANNED_SHIFTS_SYNCING')
export const setLoadingTaskIds = createAction('SET_LOADING_TASK_IDS')
export const setTaskListVehicleRequest = createAction('SET_TASK_LIST_VEHICLE_REQUEST')
export const setTaskListTrailerRequest = createAction('SET_TASK_LIST_TRAILER_REQUEST')

export function setFilterValue(key, value) {
  return { type: SET_FILTER_VALUE, key, value }
}

export function resetFilters() {
  return { type: RESET_FILTERS }
}

/**
 * The bookkeeping every task list modification shares: show the change
 * straight away, undo it if the API refuses, and drop the outcome of a
 * request that a newer modification has already superseded.
 *
 * @param {string} username - Username of the rider
 * @param {Array.string} optimisticItems - what the board should show meanwhile
 * @param {Array.Object} relatedChanges - Optimistic changes made to *other* task lists
 *   as part of the same operation (typically tasks taken away from another rider).
 *   They are undone as well if this request fails. @see removePreviouslyAssignedTasks
 * @param {Function} perform - async (taskList) => the task list as the API now has it
 */
function modifyTaskList(username, optimisticItems, relatedChanges, perform) {

  return async function(dispatch, getState) {

    const state = getState()
    const taskList = selectTaskListByUsername(state, {username: username})
    const previousItems = taskList.items

    const { assignedTaskIds, unassignedTaskIds } = assignmentChangeSet(state, optimisticItems, previousItems)
    const requestId = nextTaskListRequestId()

    dispatch(modifyTaskListRequest(username, optimisticItems, previousItems, {
      assignedTaskIds,
      unassignedTaskIds,
      requestId,
      isApiRequest: true,
    }))

    let updated

    try {
      updated = await perform(taskList)
    } catch (error) {
      // eslint-disable-next-line no-console
      console.error(error)

      if (isTaskListRequestSuperseded(getState(), username, requestId)) {
        // Rolling back to `previousItems` would also undo the modification that
        // superseded this one, and that one may very well succeed.
        dispatch(modifyTaskListRequestDiscarded(username, requestId))
        toast.error(i18next.t('ADMIN_DASHBOARD_MODIFY_TASK_LIST_ERROR'))

        return
      }

      // Roll back the optimistic update, otherwise the dispatcher keeps seeing an
      // assignment the API refused, and the next drag'n'drop would build on (and
      // thus persist) that bogus task list.
      dispatch(modifyTaskListRequestFailure(username, previousItems, {
        assignedTaskIds: unassignedTaskIds,
        unassignedTaskIds: assignedTaskIds,
        requestId,
      }))
      // Then give back to the other riders the tasks we took away from them, otherwise
      // those tasks would be left unassigned although nothing was ever persisted.
      dispatch(restoreTaskLists(relatedChanges))
      toast.error(i18next.t('ADMIN_DASHBOARD_MODIFY_TASK_LIST_ERROR'))

      return
    }

    if (isTaskListRequestSuperseded(getState(), username, requestId)) {
      // Responses may come back out of order; this one describes a state older than
      // what the dispatcher is currently looking at, applying it would revert their
      // latest drag'n'drop.
      // eslint-disable-next-line no-console
      console.debug(`Discarding outdated task list response for ${username}`)
      dispatch(modifyTaskListRequestDiscarded(username, requestId))

      return updated
    }

    dispatch(modifyTaskListRequestSuccess(updated, requestId))

    return updated
  }
}

function jsonLdHeaders(jwt) {
  return {
    'Authorization': `Bearer ${jwt}`,
    'Accept': 'application/ld+json',
    'Content-Type': 'application/ld+json'
  }
}

/**
 * Put items on a rider's list, naming them.
 *
 * Says nothing about the items it does not name, so a board that has drifted
 * cannot unassign work it never knew about.
 * An item held by another rider is moved by the API in the same transaction.
 *
 * @param {string} username - Username of the rider to which we assign
 * @param {Array.Objects} items - Tasks and tours to put on the list
 * @param {?number} position - Where to insert them; appended when null
 * @param {Array.Object} relatedChanges - @see modifyTaskList
 * @see https://github.com/coopcycle/coopcycle-web/issues/5372
 */
export function addTaskListItems(username, items, position = null, relatedChanges = []) {

  return async function(dispatch, getState) {

    const taskList = selectTaskListByUsername(getState(), {username: username})
    const newItems = items.map((item) => item['@id'] || item)

    // Mirror what the API does — take the named items out of wherever they
    // were, then splice them in — so the board shows what the server will
    // end up with rather than something close to it.
    const optimisticItems = taskList.items.filter(iri => !newItems.includes(iri))
    const at = position === null
      ? optimisticItems.length
      : Math.max(0, Math.min(position, optimisticItems.length))
    optimisticItems.splice(at, 0, ...newItems)

    return dispatch(modifyTaskList(username, optimisticItems, relatedChanges, async (list) => {
      const { jwt } = getState()

      const response = await createClient(dispatch).request({
        method: 'post',
        url: `${list['@id']}/items`,
        data: { items: newItems, position },
        headers: jsonLdHeaders(jwt),
      })

      return response.data
    }))
  }
}

/**
 * Take items off a rider's list, naming them.
 *
 * Naming them is what makes a stale board harmless: a client that has not
 * heard of a task can no longer unassign it by staying silent about it.
 *
 * One request for the whole batch, not one per item. Removing an item
 * renumbers the ones that remain, so a clear-the-list that fanned out into
 * twenty concurrent requests had them all rewriting the same rows and
 * deadlocking against each other.
 *
 * @param {string} username - Username of the rider
 * @param {Array.Objects} items - Tasks and tours to take off the list
 * @see https://github.com/coopcycle/coopcycle-web/issues/5372
 */
export function removeTaskListItems(username, items) {

  return async function(dispatch, getState) {

    const taskList = selectTaskListByUsername(getState(), {username: username})
    const removedItems = items.map((item) => item['@id'] || item)
    const optimisticItems = taskList.items.filter(iri => !removedItems.includes(iri))

    return dispatch(modifyTaskList(username, optimisticItems, [], async (list) => {
      const { jwt } = getState()

      const response = await createClient(dispatch).request({
        method: 'post',
        url: `${list['@id']}/items/remove`,
        data: { items: removedItems },
        headers: jsonLdHeaders(jwt),
      })

      return response.data
    }))
  }
}

/**
 * Put a rider's list in a given order, without changing what is on it.
 *
 * `If-Match` carries the version the order was computed against, so an order
 * built against a list somebody else has since changed is refused rather than
 * applied to the wrong items. On 409 the board is brought up to date and the
 * dispatcher is told; retrying automatically would reapply an order that no
 * longer describes the list.
 *
 * @param {string} username - Username of the rider
 * @param {Array.Objects} orderedItems - Every item on the list, in the wanted order
 * @see https://github.com/coopcycle/coopcycle-web/issues/5372
 */
export function setTaskListOrder(username, orderedItems) {

  return async function(dispatch, getState) {

    const wantedItems = orderedItems.map((item) => item['@id'] || item)

    return dispatch(modifyTaskList(username, wantedItems, [], async (list) => {
      const { jwt } = getState()
      const httpClient = createClient(dispatch)
      const headers = jsonLdHeaders(jwt)

      const read = async () => (await httpClient.request({
        method: 'get',
        url: list['@id'],
        headers,
      })).data

      // A list the board has been holding since before versions were served
      // has none to send, and the API requires one.
      const version = list.version ?? (await read()).version

      try {
        const response = await httpClient.request({
          method: 'put',
          url: `${list['@id']}/order`,
          data: { items: wantedItems },
          headers: { ...headers, 'If-Match': `"${version}"` },
        })

        return response.data
      } catch (error) {
        if (error.response && error.response.status === 409) {
          // Somebody else changed the list while we were ordering it. Show
          // what it actually is now — returning it means the board ends up
          // truthful rather than rolled back to an equally outdated view.
          // eslint-disable-next-line no-console
          console.debug(`Task list of ${username} changed under us, refetching`)
          toast.warn(i18next.t('ADMIN_DASHBOARD_MODIFY_TASK_LIST_ERROR'))

          return await read()
        }

        throw error
      }
    }))
  }
}

/**
 * Make a rider's list match an order computed elsewhere — route optimization,
 * or undoing it.
 *
 * Neither is a pure reorder: the optimizer leaves behind the tasks it could
 * not fit, and undoing it has to put them back. So the difference is settled
 * first, by naming it through the items endpoints, and only then is the order
 * written. That keeps every step something a drifted board cannot turn into a
 * silent unassignment.
 *
 * It does mean the change is no longer one request: if the ordering fails
 * after the membership part succeeded, the list holds the right items in the
 * old order, which is visible and retryable rather than silently wrong.
 *
 * @param {string} username - Username of the rider
 * @param {Array.Objects} orderedItems - The list as it should end up
 */
export function reorderTaskList(username, orderedItems) {

  return async function(dispatch, getState) {

    const taskList = selectTaskListByUsername(getState(), {username: username})
    const wantedItems = orderedItems.map((item) => item['@id'] || item)
    const currentItems = taskList.items

    const removed = currentItems.filter(iri => !wantedItems.includes(iri))
    const added = wantedItems.filter(iri => !currentItems.includes(iri))

    if (removed.length > 0) {
      await dispatch(removeTaskListItems(username, removed))
    }

    if (added.length > 0) {
      await dispatch(addTaskListItems(username, added))
    }

    return dispatch(setTaskListOrder(username, wantedItems))
  }
}

/**
 * @param {TaskList} TaskList -
 * @param {string} vehicleId - Vehicle's IRI
 */
export function setTaskListVehicle(username, vehicleId) {
  return async function(dispatch, getState) {

    const tasksList = selectTaskListByUsername(getState(), {username: username})

    const url = window.Routing.generate('_api_/task_lists/{id}{._format}_patch', {
      id: tasksList.id,
    })

    dispatch(setTaskListsLoading(true))
    dispatch(setTaskListVehicleRequest({username, vehicleId}))

    const { jwt } = getState()
    const httpClient = createClient(dispatch)

    let response

    try {
      response = await httpClient.request({
        method: 'PATCH',
        url,
        data: {'vehicle': vehicleId},
        headers: {
          'Authorization': `Bearer ${jwt}`,
          'Accept': 'application/ld+json',
          'Content-Type': 'application/ld+json'
        }
      })
    } catch (error) {
      // eslint-disable-next-line no-console
      console.error(error)
    }

    dispatch(setTaskListsLoading(false))
    return response.data
  }

}

/**
 * @param {TaskList} TaskList -
 * @param {string} trailerId - Trailers's IRI
 */
export function setTaskListTrailer(username, trailerId) {
  return async function(dispatch, getState) {

    const tasksList = selectTaskListByUsername(getState(), {username: username})

    const url = window.Routing.generate('_api_/task_lists/{id}{._format}_patch', {
      id: tasksList.id,
    })

    dispatch(setTaskListsLoading(true))
    dispatch(setTaskListTrailerRequest({username, trailerId}))

    const { jwt } = getState()
    const httpClient = createClient(dispatch)

    let response

    try {
      response = await httpClient.request({
        method: 'PATCH',
        url,
        data: {'trailer': trailerId},
        headers: {
          'Authorization': `Bearer ${jwt}`,
          'Accept': 'application/ld+json',
          'Content-Type': 'application/ld+json'
        }
      })
    } catch (error) {
      // eslint-disable-next-line no-console
      console.error(error)
    }

    dispatch(setTaskListsLoading(false))
    return response.data
  }

}

export function togglePolyline(username) {
  return { type: TOGGLE_POLYLINE, username }
}
export const toggleTourPolyline = createAction('TOGGLE_TOUR_POLYLINE')

/**
 * A `v2:task_list:updated` event was received. These events are emitted for every
 * change, ours included, and are delivered asynchronously: applying them blindly makes
 * the task list revert to an older state under the dispatcher's eyes.
 * @param {Object} taskList - TaskList as sent by the API
 */
export function taskListsUpdated(taskList) {

  return function(dispatch, getState) {

    const username = taskList.username

    if (selectPendingTaskListRequests(getState(), username) > 0) {
      // We are modifying this task list ourselves; the response of our own request is
      // more recent than this event, and will be applied when it comes back.
      // eslint-disable-next-line no-console
      console.debug(`Discarding task list event for ${username}, a modification is in flight`)
      return
    }

    const currentTaskList = selectTaskListByUsername(getState(), {username})

    if (currentTaskList && currentTaskList.updatedAt && taskList.updatedAt
      && moment(taskList.updatedAt).isBefore(currentTaskList.updatedAt)) {
      // eslint-disable-next-line no-console
      console.debug(`Discarding outdated task list event for ${username}`)
      return
    }

    dispatch({ type: TASK_LISTS_UPDATED, taskList })
  }
}

export function toggleTask(task, multiple = false) {
  /*
    Toggle the given task in the `selectedTasks` list.

    Check the `TOGGLE_TASK` reducer for the exact behavior. Pass the `multiple` flag if you want to keep the already selected tasks in the list.
  */
  return { type: TOGGLE_TASK, taskId: task['@id'], multiple }
}

export function selectTask(task) {
  return { type: SELECT_TASK, taskId: task['@id'] }
}

export function selectTasksByIds(taskIds) {
  /*
    Set selectedTasks to the given `taskIds`.
  */
  return { type: SELECT_TASKS, taskIds }
}

export function clearSelectedTasks() {
  return { type: CLEAR_SELECTED_TASKS }
}

export function setTaskListGroupMode(mode) {
  return { type: SET_TASK_LIST_GROUP_MODE, mode }
}

/**
 * Open a rider's list for a day, so that items can be put on it.
 *
 * The API answers with the existing list when there already is one, which is
 * what makes it safe to call whenever a courier is put on the board.
 *
 * @param {Object} date - moment object for the day
 * @param {string} username - Username of the rider
 */
export function createTaskList(date, username) {

  return async function(dispatch, getState) {

    const state = getState()
    const courier = selectCouriers(state).find(c => c.username === username)

    if (!courier) {
      const error = new Error(`No courier named ${username}`)
      // eslint-disable-next-line no-console
      console.error(error)
      dispatch(createTaskListFailure(error))

      return
    }

    dispatch(createTaskListRequest())

    const { jwt } = state

    let response

    try {
      response = await createClient(dispatch).request({
        method: 'post',
        url: '/api/task_lists',
        data: {
          courier: `/api/users/${courier.id}`,
          date: date.format('YYYY-MM-DD'),
        },
        headers: jsonLdHeaders(jwt),
      })
    } catch (error) {
      // eslint-disable-next-line no-console
      console.error(error)
      dispatch(createTaskListFailure(error))

      return
    }

    dispatch(createTaskListSuccess(response.data))

    return response.data
  }
}

/**
 * Action to move task to top or bottom of tasklist
 * @param {Task} task
 * @param {string} direction - Either 'top' or 'bottom'
 */
function moveTo(task, direction) {

  return function(dispatch, getState) {

    const taskLists = selectTaskLists(getState())
    const taskList = _.find(taskLists, taskList => taskList.username === task.assignedTo)

    if (taskList) {
      // Naming an item already on the list moves it, so this is the same
      // request as an assignment, with the position the only difference.
      dispatch(addTaskListItems(taskList.username, [ task ], direction === 'top' ? 0 : null))
    }
  }
}

export function moveToTop(task) {

  return function(dispatch) {

    dispatch(moveTo(task, 'top'))
  }
}

export function moveToBottom(task) {

  return function(dispatch) {

    dispatch(moveTo(task, 'bottom'))
  }
}

export function setGeolocation(username, coords, timestamp) {
  return { type: SET_GEOLOCATION, username, coords, timestamp }
}

export function scanPositions() {
  return { type: SCAN_POSITIONS }
}

export function openNewTaskModal() {
  return { type: OPEN_NEW_TASK_MODAL }
}

function _closeNewTaskModal() {
  return { type: CLOSE_NEW_TASK_MODAL }
}

export function closeNewTaskModal() {
  return (dispatch) => {
    dispatch(_closeNewTaskModal())
    dispatch(setCurrentTask(null))
  }
}

function _setCurrentTask(task) {
  return { type: SET_CURRENT_TASK, task }
}

export function setCurrentTask(task) {
  return (dispatch, getState) => {
    const state = getState()
    const date = selectSelectedDate(state)
    const nav = selectNav(state)

    let routeParams = {
      date: date.format('YYYY-MM-DD')
    }

    // Add nav parameter if it's off
    if (nav === 'off') {
      routeParams.nav = 'off'
    }

    // Add task parameter if a task is selected
    if (task) {
      routeParams.task = task['@id']
    }

    dispatch(_setCurrentTask(task))

    window.history.replaceState(
      {},
      document.title,
      window.Routing.generate('admin_dashboard_fullscreen', routeParams)
    )
  }
}

export function createTaskRequest() {
  return { type: CREATE_TASK_REQUEST }
}

export function createTaskSuccess(task) {
  return { type: CREATE_TASK_SUCCESS, task }
}

export function createTaskFailure(error) {
  return { type: CREATE_TASK_FAILURE, error }
}

export function restoreTaskFailure(error) {
  return { type: RESTORE_TASK_FAILURE, error }
}

export function completeTaskFailure(error) {
  return { type: COMPLETE_TASK_FAILURE, error }
}

export function cancelTaskFailure(error) {
  return { type: CANCEL_TASK_FAILURE, error }
}

export function openFiltersModal() {
  return { type: OPEN_FILTERS_MODAL }
}

export function closeFiltersModal() {
  return { type: CLOSE_FILTERS_MODAL }
}

export function openSettings() {
  return { type: OPEN_SETTINGS }
}

export function closeSettings() {
  return { type: CLOSE_SETTINGS }
}

export const setGeneralSettings = createAction('SET_FROM_SETTING_MODAL')

export function loadTaskEventsRequest() {
  return { type: LOAD_TASK_EVENTS_REQUEST }
}

export function loadTaskEventsSuccess(task, events) {
  return { type: LOAD_TASK_EVENTS_SUCCESS, task, events }
}

export function loadTaskEventsFailure(error) {
  return { type: LOAD_TASK_EVENTS_FAILURE, error }
}

export function showRecurrenceRules(isChecked) {
  return { type: SHOW_RECURRENCE_RULES, isChecked }
}

export function removeTask(task) {
  return { type: REMOVE_TASK, task }
}

/**
 * Whether `incoming` describes an older state of the task than what we already
 * hold, and should therefore be ignored.
 *
 * Live updates each carry the state as of their own event, and they are
 * delivered by a pool of workers — so two updates to the same task can arrive in
 * the order they were published, or not. Applying an older one would silently
 * undo a newer one: a `task:assigned` landing after a `task:done` puts the task
 * back to "to do" on the board with nothing to show for it.
 *
 * Equal timestamps apply: `updatedAt` has second granularity, so two genuinely
 * different events can share one, and skipping those would lose updates.
 */
function isOutdated(incoming, current) {
  if (!current || !incoming?.updatedAt || !current.updatedAt) {
    return false
  }

  return moment(incoming.updatedAt).isBefore(current.updatedAt)
}

export function updateTask(task) {
  return function(dispatch, getState) {
    const state = getState()

    if (isOutdated(task, selectTaskById(state, task['@id']))) {
      // eslint-disable-next-line no-console
      console.debug(`Discarding outdated update for task ${task['@id']}`)
      return
    }

    let date = selectSelectedDate(state)
    const timezone = selectTimezone(state)

    if (isInDateRange(task, date, timezone)) {
      dispatch(_updateTask(task))
    } else {
      dispatch(removeTask(task))
    }
  }
}

export function updateTour(tour) {
  return {type: UPDATE_TOUR, tour}
}

export const tasksReloaded = createAction('TASKS_RELOADED')

/**
 * Loads the tasks & tours of the day shown again, as when the board opens.
 * For the jobs that save a lot of them at once, e.g. a delivery import: they
 * send a single event rather than a live update per task and per tour.
 */
export function reloadTasksAndTours() {
  return async function(dispatch, getState) {
    const { jwt } = getState()
    const date = selectSelectedDate(getState()).format('YYYY-MM-DD')
    const httpClient = createClient(dispatch)

    try {
      const tasks = await httpClient.paginatedRequest({
        method: 'GET',
        url: `${ window.Routing.generate('_api_/tasks{._format}_get_collection') }?date=${date}&pagination=true&itemsPerPage=100`,
        headers: jsonLdHeaders(jwt),
      })
      dispatch(tasksReloaded(tasks))

      const toursResponse = await httpClient.request({
        method: 'GET',
        url: `${ window.Routing.generate('_api_/tours{._format}_get_collection') }?date=${date}`,
        headers: jsonLdHeaders(jwt),
      })
      toursResponse.data['hydra:member'].forEach(tour => dispatch(updateTour(tour)))
    } catch (error) {
      // eslint-disable-next-line no-console
      console.error('Could not reload the tasks and tours', error)
    }
  }
}

export function createTask(task) {

  return function(dispatch, getState) {

    const { jwt } = getState()

    dispatch(createTaskRequest())

    const data = {
      ...task,
      doneAfter: task.after,
      doneBefore: task.before,
      tags: _.map(task.tags, tag => tag.slug)
    }

    const url = Object.prototype.hasOwnProperty.call(task, '@id') ? task['@id'] : '/api/tasks'
    const method = Object.prototype.hasOwnProperty.call(task, '@id') ? 'put' : 'post'

    const payload = _.omit(data, [
      '@context',
      '@id',
      '@type',
      'events',
      'isAssigned',
      'id',
      'status',
      'updatedAt',
      'images',
    ])

    createClient(dispatch).request({
      method,
      url,
      data: payload,
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json'
      }
    })
      .then(response => {
        dispatch(createTaskSuccess())
        dispatch(updateTask(response.data))
        dispatch(closeNewTaskModal())
      })
      .catch(error => dispatch(createTaskFailure(error)))
  }
}

export function startTask(task) {

  return function(dispatch, getState) {

    const { jwt } = getState()

    dispatch(createTaskRequest())

    const url = task['@id'] + '/start'

    createClient(dispatch).request({
      method: 'put',
      url,
      data: {},
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json'
      }
    })
      .then(response => {
        dispatch(createTaskSuccess())
        dispatch(updateTask(response.data))
        dispatch(closeNewTaskModal())
      })
      .catch(error => dispatch(completeTaskFailure(error)))
  }
}

export function completeTask(task, notes = '', success = true) {

  return function(dispatch, getState) {

    const { jwt } = getState()

    dispatch(createTaskRequest())

    const url = task['@id'] + (success ? '/done' : '/failed')

    createClient(dispatch).request({
      method: 'put',
      url,
      data: { notes },
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json'
      }
    })
      .then(response => {
        dispatch(createTaskSuccess())
        dispatch(updateTask(response.data))
        dispatch(closeNewTaskModal())
      })
      .catch(error => dispatch(completeTaskFailure(error)))
  }
}

export function cancelTask(task) {

  return function(dispatch, getState) {

    const { jwt } = getState()

    dispatch(createTaskRequest())

    const url = `${task['@id']}/cancel`

    createClient(dispatch).request({
      method: 'put',
      url,
      data: {},
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json'
      }
    })
      .then(response => {
        dispatch(createTaskSuccess())
        dispatch(updateTask(response.data))
        dispatch(closeNewTaskModal())
      })
      .catch(error => dispatch(cancelTaskFailure(error)))
  }
}

export function cancelTasks(tasks) {

  return async function(dispatch, getState) {

    const { jwt } = getState()

    dispatch(createTaskRequest())

    try {
      // A single request, so that the tasks of the same delivery are cancelled together,
      // and the tasks that can't be cancelled don't prevent the others to be
      const response = await createClient(dispatch).request({
        method: 'put',
        url: '/api/tasks/cancel',
        data: { tasks: tasks.map(t => t['@id']) },
        headers: {
          'Authorization': `Bearer ${jwt}`,
          'Accept': 'application/ld+json',
          'Content-Type': 'application/ld+json'
        }
      })

      dispatch(createTaskSuccess())
      response.data.success.forEach(task => dispatch(updateTask(task)))

      const failed = Object.values(response.data.failed)
      if (failed.length > 0) {
        toast.warn(i18next.t('ADMIN_DASHBOARD_CANCEL_TASKS_FAILED', {
          count: failed.length,
          errors: _.uniq(failed).join(', '),
          // Rendered as text by React, which already escapes it
          interpolation: { escapeValue: false },
        }))
      }
    } catch (error) {
      dispatch(cancelTaskFailure(error))
    }
  }
}

export function startTasks(tasks) {

  return function(dispatch, getState) {

    const { jwt } = getState()

    dispatch(createTaskRequest())

    const httpClient = createClient(dispatch)

    const requests = tasks.map(task => {

      return httpClient.request({
        method: 'put',
        url: `${task['@id']}/start`,
        data: {},
        headers: {
          'Authorization': `Bearer ${jwt}`,
          'Accept': 'application/ld+json',
          'Content-Type': 'application/ld+json'
        }
      })
    })

    Promise.all(requests)
      .then(values => {
        dispatch(createTaskSuccess())
        values.forEach(response => dispatch(updateTask(response.data)))
      })
      .catch(error => dispatch(startTaskFailure(error)))
  }
}

export function completeTasks(tasks) {

  return async function(dispatch, getState) {

    const { jwt } = getState()
    const taskIds = tasks.map(t => t['@id'])

    dispatch(setLoadingTaskIds(taskIds))
    dispatch(setTaskListsLoading(true))

    try {
      const response = await createClient(dispatch).request({
        method: 'put',
        url: '/api/tasks/done',
        data: { tasks: taskIds },
        headers: {
          'Authorization': `Bearer ${jwt}`,
          'Accept': 'application/ld+json',
          'Content-Type': 'application/ld+json'
        }
      })

      response.data.success.forEach(task => dispatch(updateTask(task)))
    } catch (error) {
      dispatch(startTaskFailure(error))
    } finally {
      dispatch(setLoadingTaskIds([]))
      dispatch(setTaskListsLoading(false))
    }
  }
}

export function duplicateTask(task) {

  return function(dispatch, getState) {

    const { jwt } = getState()

    dispatch(createTaskRequest())

    const url = `${task['@id']}/duplicate`

    createClient(dispatch).request({
      method: 'post',
      url,
      data: {},
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json'
      }
    })
      .then(response => {
        dispatch(createTaskSuccess(response.data))
        dispatch(updateTask(response.data))
        dispatch(closeNewTaskModal())
      })
      .catch(error => dispatch(cancelTaskFailure(error)))
  }
}

export function restoreTasks(tasks) {

  return function(dispatch, getState) {

    const { jwt } = getState()

    dispatch(createTaskRequest())

    const httpClient = createClient(dispatch)

    const requests = tasks.map(task => {

      return httpClient.request({
        method: 'put',
        url: `${task['@id']}/restore`,
        data: {},
        headers: {
          'Authorization': `Bearer ${jwt}`,
          'Accept': 'application/ld+json',
          'Content-Type': 'application/ld+json'
        }
      })
    })

    Promise.all(requests)
      .then(values => {
        dispatch(createTaskSuccess())
        values.forEach(response => dispatch(updateTask(response.data)))
      })
      .catch(error => dispatch(restoreTaskFailure(error)))
  }
}

export function restoreTask(task) {

  return function(dispatch, getState) {

    const { jwt } = getState()

    dispatch(createTaskRequest())

    const url = `${task['@id']}/restore`

    createClient(dispatch).request({
      method: 'put',
      url,
      data: {},
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json'
      }
    })
      .then(response => {
        dispatch(createTaskSuccess())
        dispatch(updateTask(response.data))
        dispatch(closeNewTaskModal())
      })
      .catch(error => dispatch(restoreTaskFailure(error)))
  }
}

export function rescheduleTask(task, after, before) {

  return function(dispatch, getState) {

    const { jwt } = getState()

    dispatch(createTaskRequest())

    createClient(dispatch).request({
      method: 'put',
      url: `${task['@id']}/reschedule`,
      data: { before, after },
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json'
      }
    })
      .then(response => {
        dispatch(createTaskSuccess())
        dispatch(updateTask(response.data))
        dispatch(closeTaskRescheduleModal())
        dispatch(closeNewTaskModal())
      })
      .catch(error => dispatch(completeTaskFailure(error)))
  }
}

/**
 * Move tasks in time, without touching anything else about them.
 *
 * Deliberately NOT `rescheduleTask` above: that one hits `/tasks/{id}/reschedule`,
 * whose handler unassigns the task, puts it back to TODO and marks it as
 * rescheduled -- "give up on today and try again" semantics. Nudging a block
 * along the timeline must leave the rider, the status and the history alone, so
 * it goes through the plain `PUT /api/tasks/{id}`, where `after` and `before`
 * are both in the `task_edit` group.
 *
 * Only the two keys are sent, and only the two keys are patched into the store
 * -- in both directions. The task reducer merges what it is handed
 * (taskAdapter.upsertOne), so a retime cannot clobber an assignment that landed
 * while it was in flight, and neither can rolling one back. A full pre-drag
 * snapshot would.
 *
 * @param {Array.Object} changes - `{ task, after, before }`, ISO 8601 with offset
 * @returns {Promise.boolean} Whether everything was persisted
 */
export function retimeTasks(changes) {

  return async function(dispatch, getState) {

    if (changes.length === 0) {
      return true
    }

    const { jwt } = getState()

    const previous = changes.map(({ task }) => ({
      '@id': task['@id'],
      after: task.after,
      before: task.before,
    }))

    changes.forEach(({ task, after, before }) =>
      dispatch(_updateTask({ '@id': task['@id'], after, before }))
    )

    const results = await Promise.allSettled(
      changes.map(({ task, after, before }) =>
        createClient(dispatch).request({
          method: 'put',
          url: task['@id'],
          data: { after, before },
          headers: jsonLdHeaders(jwt),
        })
      )
    )

    // Roll back only what actually failed; a task the API did move keeps its
    // new window, and the response is the authority on the rest of it.
    results.forEach((result, i) => {
      if (result.status === 'fulfilled') {
        dispatch(updateTask(result.value.data))
      } else {
        // eslint-disable-next-line no-console
        console.error(result.reason)
        dispatch(_updateTask(previous[i]))
      }
    })

    const failed = results.filter(result => result.status === 'rejected')

    if (failed.length > 0) {
      toast.error(i18next.t('ADMIN_DASHBOARD_TIMELINE_RETIME_FAILED'))
    }

    return failed.length === 0
  }
}

export function loadTaskEvents(task) {

  return function(dispatch, getState) {

    const { jwt } = getState()

    dispatch(loadTaskEventsRequest())

    const url = `${task['@id']}/events`

    createClient(dispatch).request({
      method: 'get',
      url,
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json'
      }
    })
      .then(response => {
        dispatch(loadTaskEventsSuccess(task, response.data['hydra:member']))
      })
      .catch(error => dispatch(loadTaskEventsFailure(error)))
  }
}

/**
 * Optimize a TaskList
 * @param {TaskList} taskList
 */
export function optimizeTaskList(taskList) {

  return function(dispatch, getState) {

    const { jwt } = getState()

    const url = `${taskList['@id']}/optimize`

    dispatch(startOptimRequest())

    createClient(dispatch).request({
      method: 'get',
      url,
      data: {},
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json'
      }
    })
      .then(response => {
        dispatch(reorderTaskList(taskList.username, response.data.solution.items))
        dispatch(setOptimResult({previous: taskList, unassignedCount: response.data.unassignedCount}))
      })
      // eslint-disable-next-line no-console
      .catch(error => console.log(error))
  }
}

export function moveTasksToNextDay(tasks) {

  return function(dispatch, getState) {

    if (tasks.length === 0) {
      return
    }

    const { jwt } = getState()

    dispatch(createTaskRequest())

    const httpClient = createClient(dispatch)

    const requests = tasks.map(task => {

      return httpClient.request({
        method: 'put',
        url: task['@id'],
        data: {
          after: moment(task.after).add(1, 'day').format(),
          before: moment(task.before).add(1, 'day').format(),
        },
        headers: {
          'Authorization': `Bearer ${jwt}`,
          'Accept': 'application/ld+json',
          'Content-Type': 'application/ld+json'
        }
      })
    })

    Promise.all(requests)
      .then(values => {
        dispatch(createTaskSuccess())
        values.forEach(response => dispatch(updateTask(response.data)))
      })
      .catch(error => dispatch(cancelTaskFailure(error)))
  }
}

export function moveTasksToNextWorkingDay(tasks) {

  return function(dispatch, getState) {

    if (tasks.length === 0) {
      return
    }

    const nextWorkingDay = selectNextWorkingDay(getState())

    const { jwt } = getState()

    dispatch(createTaskRequest())

    const httpClient = createClient(dispatch)

    const nextWorkingDayProps = {
      date:  moment(nextWorkingDay).get('date'),
      month: moment(nextWorkingDay).get('month'),
      year:  moment(nextWorkingDay).get('year'),
    }

    const requests = tasks.map(task => {

      return httpClient.request({
        method: 'put',
        url: task['@id'],
        data: {
          after: moment(task.after).set(nextWorkingDayProps).format(),
          before: moment(task.before).set(nextWorkingDayProps).format(),
        },
        headers: {
          'Authorization': `Bearer ${jwt}`,
          'Accept': 'application/ld+json',
          'Content-Type': 'application/ld+json'
        }
      })
    })

    Promise.all(requests)
      .then(values => {
        dispatch(createTaskSuccess())
        values.forEach(response => dispatch(updateTask(response.data)))
      })
      .catch(error => dispatch(cancelTaskFailure(error)))
  }
}

export function moveTasksToDay(tasks, day) {

  return function(dispatch, getState) {

    if (tasks.length === 0) {
      return
    }

    const { jwt } = getState()

    dispatch(createTaskRequest())

    const httpClient = createClient(dispatch)

    const dayProps = {
      date:  moment(day).get('date'),
      month: moment(day).get('month'),
      year:  moment(day).get('year'),
    }

    const requests = tasks.map(task => {

      return httpClient.request({
        method: 'put',
        url: task['@id'],
        data: {
          after: moment(task.after).set(dayProps).format(),
          before: moment(task.before).set(dayProps).format(),
        },
        headers: {
          'Authorization': `Bearer ${jwt}`,
          'Accept': 'application/ld+json',
          'Content-Type': 'application/ld+json'
        }
      })
    })

    Promise.all(requests)
      .then(values => {
        dispatch(createTaskSuccess())
        values.forEach(response => dispatch(updateTask(response.data)))
        dispatch(closeMoveToDayModal())
      })
      .catch(error => dispatch(cancelTaskFailure(error)))
  }
}

export function moveTourToDay(tour, day) {

  return async function(dispatch, getState) {

    const { jwt } = getState()

    dispatch(toggleTourLoading(tour['@id']))

    const headers = {
      'Authorization': `Bearer ${jwt}`,
      'Accept': 'application/ld+json',
      'Content-Type': 'application/ld+json'
    }

    // Moving a tour carries its whole task list over with it, so this request
    // drops every task it does not mention — the same hazard `modifyTour`
    // carries, and the reason that one sends a precondition. Say which version
    // the payload was built from, so a board that has drifted is refused
    // instead of quietly winning.
    if (tour.version !== undefined && tour.version !== null) {
      headers['If-Match'] = `"${tour.version}"`
    }

    try {
      await createClient(dispatch).request({
        method: 'put',
        url: tour['@id'],
        data: {
          name: tour.name,
          date: moment(day).format('YYYY-MM-DD'),
          tasks: tour.items,
        },
        headers
      })
    } catch (error) {
      dispatch(toggleTourLoading(tour['@id']))

      if (error.response && error.response.status === 409) {
        // Somebody changed the tour while the modal was open, so the task
        // list we were about to carry to another day is not the one it holds.
        // Nothing has moved — put the truth back and let the dispatcher
        // decide again, rather than replaying a payload that would drop
        // exactly the work the other write just added.
        // eslint-disable-next-line no-console
        console.debug(`Tour ${tour['@id']} changed under us, not moving it`)

        try {
          const fresh = await createClient(dispatch).request({
            method: 'get',
            url: tour['@id'],
            headers: {
              'Authorization': `Bearer ${jwt}`,
              'Accept': 'application/ld+json'
            }
          })
          dispatch(updateTour(fresh.data))
        } catch (refetchError) {
          // The usual reason the refetch 404s is that the write we lost to
          // was a delete. Leaving the tour on the board would strand it:
          // every later write to it conflicts, and the refetch that would
          // clear it can never succeed.
          if (refetchError.response && refetchError.response.status === 404) {
            dispatch(deleteTourSuccess(tour['@id']))
            dispatch(closeMoveToDayModal())

            return
          }

          // eslint-disable-next-line no-console
          console.error(refetchError)
        }

        toast.error(i18next.t('ADMIN_DASHBOARD_MOVE_TOUR_CONFLICT'))

        return
      }

      // eslint-disable-next-line no-console
      console.error(error)

      return
    }

    // The tour now belongs to another day, so it leaves the current view.
    dispatch(deleteTourSuccess(tour['@id']))
    dispatch(toggleTourLoading(tour['@id']))
    dispatch(closeMoveToDayModal())
  }
}

export function updateRightPanelSize(size) {
  return { type: size > 40 ? RIGHT_PANEL_MORE_THAN_HALF : RIGHT_PANEL_LESS_THAN_HALF }
}

export function openNewRecurrenceRuleModal() {
  return { type: OPEN_RECURRENCE_RULE_MODAL }
}

export function closeRecurrenceRuleModal() {
  return { type: CLOSE_RECURRENCE_RULE_MODAL }
}

export function setCurrentRecurrenceRule(recurrenceRule) {
  return { type: SET_CURRENT_RECURRENCE_RULE, recurrenceRule }
}

export function updateRecurrenceRuleRequest() {
  return { type: UPDATE_RECURRENCE_RULE_REQUEST }
}

export function updateRecurrenceRuleSuccess(recurrenceRule) {
  return { type: UPDATE_RECURRENCE_RULE_SUCCESS, recurrenceRule }
}

export function updateRecurrenceRuleError(message) {
  return { type: UPDATE_RECURRENCE_RULE_ERROR, message }
}

export function deleteRecurrenceRuleSuccess(recurrenceRule) {
  return { type: DELETE_RECURRENCE_RULE_SUCCESS, recurrenceRule }
}

export function saveRecurrenceRule(recurrenceRule) {

  return function(dispatch, getState) {

    const { jwt } = getState()

    const url = Object.prototype.hasOwnProperty.call(recurrenceRule, '@id') ? recurrenceRule['@id'] : '/api/recurrence_rules'
    const method = Object.prototype.hasOwnProperty.call(recurrenceRule, '@id') ? 'put' : 'post'

    const payload = _.pick(recurrenceRule, [
      'store',
      'rule',
      'template',
      'name',
    ])

    dispatch(updateRecurrenceRuleRequest())

    createClient(dispatch).request({
      method,
      url,
      data: payload,
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json'
      }
    })
      .then(response => {
        dispatch(updateRecurrenceRuleSuccess(response.data))
        dispatch(closeRecurrenceRuleModal())
      })
      .catch(error => {
        if (error.response &&
          Object.prototype.hasOwnProperty.call(error.response.data, '@type') &&
          error.response.data['@type'] === 'ConstraintViolationList') {
          dispatch(updateRecurrenceRuleError(`${error.response.data['hydra:description']}`))
        } else {
          dispatch(updateRecurrenceRuleError('An error occurred'))
        }
      })
  }
}

export function createTasksFromRecurrenceRule(recurrenceRule) {

  return function(dispatch, getState) {

    const { jwt } = getState()
    const date = selectSelectedDate(getState())

    createClient(dispatch).request({
      method: 'post',
      url: `${recurrenceRule['@id']}/between`,
      data: {
        after: moment(date).startOf('day').format(),
        before: moment(date).endOf('day').format(),
      },
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json'
      }
    })
      .then(() => dispatch(closeRecurrenceRuleModal()))
      // eslint-disable-next-line no-console
      .catch(error => console.log(error))
  }
}

export function deleteRecurrenceRule(recurrenceRule) {

  return function(dispatch, getState) {

    const { jwt } = getState()

    dispatch(updateRecurrenceRuleRequest())

    const resourceId = recurrenceRule['@id']

    createClient(dispatch).request({
      method: 'delete',
      url: resourceId,
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json'
      }
    })
      .then(() => {
        dispatch(deleteRecurrenceRuleSuccess(resourceId))
        dispatch(closeRecurrenceRuleModal())
      })
      // eslint-disable-next-line no-console
      .catch(error => console.log(error))
  }
}

export function deleteGroupSuccess(group, cancelTasks = false) {
  return { type: DELETE_GROUP_SUCCESS, group, cancelTasks }
}

export function deleteGroup(group, cancelTasks = false) {

  return function(dispatch, getState) {

    const { jwt } = getState()

    const resourceId = group['@id']

    createClient(dispatch).request({
      method: 'delete',
      url: cancelTasks ? `${resourceId}?cancel_tasks=1` : resourceId,
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json'
      }
    })
      .then(() => dispatch(deleteGroupSuccess(resourceId, cancelTasks)))
      // eslint-disable-next-line no-console
      .catch(error => console.log(error))
  }
}

export function editGroupSuccess(group) {
  return { type: EDIT_GROUP_SUCCESS, group }
}

export function editGroup(group) {

  return function(dispatch, getState) {

    const { jwt } = getState()

    const resourceId = group['@id']

    return createClient(dispatch).request({
      method: 'put',
      url: resourceId,
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json'
      },
      data: {
        name: group.name
      }
    })
      .then((res) => {
        dispatch(editGroupSuccess())
        return res.data
      })
      .catch(error => {
        // eslint-disable-next-line no-console
        console.log(error)
        return null
      })
  }
}

export function openExportModal() {
  return { type: OPEN_EXPORT_MODAL }
}

export function closeExportModal() {
  return { type: CLOSE_EXPORT_MODAL }
}

export function exportTasks(start, end) {

  return function(dispatch) {

    dispatch(closeExportModal())

    document.getElementById('task_export_start').value = start
    document.getElementById('task_export_end').value = end
    document.querySelector('form[name="task_export"]').submit()
  }
}

export function createGroupRequest() {
  return { type: CREATE_GROUP_REQUEST }
}

export function createGroupSuccess(taskGroup) {
  return { type: CREATE_GROUP_SUCCESS, taskGroup }
}

export function openCreateGroupModal() {
  return { type: OPEN_CREATE_GROUP_MODAL }
}

export function closeCreateGroupModal() {
  return { type: CLOSE_CREATE_GROUP_MODAL }
}

export function openReportIncidentModal() {
  return { type: OPEN_REPORT_INCIDENT_MODAL }
}

export function closeReportIncidentModal() {
  return { type: CLOSE_REPORT_INCIDENT_MODAL }
}

export function createGroup(name) {

  return function(dispatch, getState) {

    const selectedTasks = selectSelectedTasks(getState())
    const { jwt } = getState()

    dispatch(createGroupRequest())

    createClient(dispatch).request({
      method: 'post',
      url: '/api/task_groups',
      data: {
        name,
        tasks: _.map(selectedTasks, t => t['@id'])
      },
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json'
      }
    })
      .then((response) => {
        dispatch(createGroupSuccess(response.data))
        dispatch(closeCreateGroupModal())
      })
      // eslint-disable-next-line no-console
      .catch(error => console.log(error))
  }
}

export function addTaskToGroupRequest() {
  return { type: ADD_TASK_TO_GROUP_REQUEST }
}

export function addTasksToGroupSuccess(tasks, taskGroup) {
  return { type: ADD_TASKS_TO_GROUP_SUCCESS, tasks, taskGroup }
}

export function openAddTaskToGroupModal() {
  return { type: OPEN_ADD_TASK_TO_GROUP_MODAL }
}

export function closeAddTaskToGroupModal() {
  return { type: CLOSE_ADD_TASK_TO_GROUP_MODAL }
}

export function addTasksToGroup(tasks, taskGroup) {

  return function(dispatch, getState) {

    const { jwt } = getState()

    dispatch(addTaskToGroupRequest())

    createClient(dispatch).request({
      method: 'post',
      url: `${taskGroup['@id']}/tasks`,
      data: {
        tasks: tasks.map((task) => task['@id'])
      },
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json'
      }
    })
      .then(() => {
        dispatch(closeAddTaskToGroupModal())
        dispatch(addTasksToGroupSuccess(tasks, taskGroup))
        dispatch(clearSelectedTasks())
      })
      // eslint-disable-next-line no-console
      .catch(error => console.log(error))
  }
}

export function removeTasksFromGroupRequest() {
  return { type: REMOVE_TASK_FROM_GROUP_REQUEST }
}

export function removeTasksFromGroupSuccess(tasks) {
  return { type: REMOVE_TASKS_FROM_GROUP_SUCCESS, tasks }
}

export function removeTasksFromGroup(tasks) {

  return function(dispatch, getState) {

    const { jwt } = getState()

    dispatch(removeTasksFromGroupRequest())

    const requests = tasks.map((task) => {
      return createClient(dispatch).request({
        method: 'delete',
        url: `/api/tasks/${task.id}/group`,
        headers: {
          'Authorization': `Bearer ${jwt}`,
          'Accept': 'application/ld+json',
          'Content-Type': 'application/ld+json'
        }
      })
    })

    Promise.all(requests)
      .then(() => {
        dispatch(removeTasksFromGroupSuccess(tasks))
      })
      // eslint-disable-next-line no-console
      .catch(error => console.log(error))
  }
}

export function createDelivery(tasks, store) {

  return function(dispatch, getState) {

    const { jwt } = getState()

    createClient(dispatch).request({
      method: 'post',
      url: '/api/deliveries/from_tasks',
      data: {
        tasks: _.map(tasks, t => t['@id']),
        store: store['@id'],
      },
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json'
      }
    })
      // eslint-disable-next-line no-unused-vars
      .then((response) => {

        const pickup = _.find(tasks, t => t.type === 'PICKUP')
        const dropoffs = _.without(tasks, pickup)
        const dropoffsWithPrevious = _.map(dropoffs, t => {
          return {
            ...t,
            previous: pickup['@id'],
          }
        })

        dropoffsWithPrevious.forEach(t => dispatch(updateTask(t)))

        dispatch(closeCreateDeliveryModal())

      })
      .catch(error => {
        // eslint-disable-next-line no-console
        console.log(error)
        dispatch(closeCreateDeliveryModal())
      })
  }
}

export function openCreateDeliveryModal() {
  return { type: OPEN_CREATE_DELIVERY_MODAL }
}

export function closeCreateDeliveryModal() {
  return { type: CLOSE_CREATE_DELIVERY_MODAL }
}

export const openCreateTourModal = createAction("OPEN_CREATE_TOUR_MODAL")
export const closeCreateTourModal = createAction("CLOSE_CREATE_TOUR_MODAL")

export function openTaskRescheduleModal() {
  return { type: OPEN_TASK_RESCHEDULE_MODAL }
}

export function closeTaskRescheduleModal() {
  return { type: CLOSE_TASK_RESCHEDULE_MODAL }
}

export function openMoveToDayModal(tour = null) {
  return { type: OPEN_MOVE_TO_DAY_MODAL, tour }
}

export function closeMoveToDayModal() {
  return { type: CLOSE_MOVE_TO_DAY_MODAL }
}

export function openSendToWarehouseModal() {
  return { type: OPEN_SEND_TO_WAREHOUSE_MODAL }
}

export function closeSendToWarehouseModal() {
  return { type: CLOSE_SEND_TO_WAREHOUSE_MODAL }
}

export function openSendToSubcontractorModal() {
  return { type: OPEN_SEND_TO_SUBCONTRACTOR_MODAL }
}

export function closeSendToSubcontractorModal() {
  return { type: CLOSE_SEND_TO_SUBCONTRACTOR_MODAL }
}

// The backend sends the whole delivery of the selected tasks, and answers with
// its tasks, which now show the subcontractor. A refusal is explained in the
// dispatcher's language: it is thrown for the modal to show.
export function sendToSubcontractor(tasks, subcontractor) {
  return function(dispatch, getState) {
    const { jwt } = getState()

    return createClient(dispatch).request({
      method: 'post',
      url: `${subcontractor['@id']}/send`,
      data: {
        tasks: tasks.map(t => t['@id']),
      },
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json',
      }
    })
      .then((response) => {
        response.data.tasks.forEach(task => dispatch(updateTask(task)))
        dispatch(closeSendToSubcontractorModal())
      })
      .catch((error) => {
        throw new Error(subcontractingErrorMessage(error, i18next.t('ADMIN_DASHBOARD_SEND_TO_SUBCONTRACTOR_ERROR')))
      })
  }
}

export function openGiveBackToContractorModal() {
  return { type: OPEN_GIVE_BACK_TO_CONTRACTOR_MODAL }
}

export function closeGiveBackToContractorModal() {
  return { type: CLOSE_GIVE_BACK_TO_CONTRACTOR_MODAL }
}

// The backend cancels the whole delivery and tells the contractor why. The
// tasks are updated by the live events of their cancellation. A refusal
// (already picked up) is thrown for the modal to show.
export function giveBackToContractor(task, reason) {
  return function(dispatch, getState) {
    const { jwt } = getState()

    return createClient(dispatch).request({
      method: 'post',
      url: '/api/subcontracting/requests/release',
      data: {
        task: task['@id'],
        reason,
      },
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json',
      }
    })
      .then(() => {
        dispatch(closeGiveBackToContractorModal())
      })
      .catch((error) => {
        throw new Error(subcontractingErrorMessage(error, i18next.t('ADMIN_DASHBOARD_GIVE_BACK_TO_CONTRACTOR_ERROR')))
      })
  }
}

export function sendToWarehouse(tasks, warehouse) {
  return function(dispatch, getState) {
    const { jwt } = getState()

    // The backend resolves the linked pickup/dropoff pair from whatever tasks we send,
    // so a single selected task (a pickup or a dropoff) is enough.
    return createClient(dispatch).request({
      method: 'post',
      url: `${warehouse['@id']}/relay`,
      data: {
        tasks: tasks.map(t => t['@id']),
      },
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json',
      }
    })
      .then((response) => {
        // The response contains both the original tasks (whose previous-chain changed)
        // and the tasks created by the relay operation.
        response.data.tasks.forEach(task => dispatch(updateTask(task)))
        dispatch(closeSendToWarehouseModal())
      })
      .catch(() => {
        dispatch(closeSendToWarehouseModal())
      })
  }
}

export function createTourRequest() {
  return { type: CREATE_TOUR_REQUEST }
}

export function createTourRequestSuccess() {
  return { type: CREATE_TOUR_REQUEST_SUCCESS }
}

/**
 * @param {Object} tour - tour that will be modified
 * @param {Array.string} items - list of tasks IRIs
 */
export function modifyTourRequest(tour, items) {
  return { type: MODIFY_TOUR_REQUEST, tour, items }
}

export function modifyTourRequestSuccess(tour) {
  return { type: MODIFY_TOUR_REQUEST_SUCCESS, tour }
}

export function modifyTourRequestError(tour, tasks) {
  return { type: MODIFY_TOUR_REQUEST_ERROR, tour, tasks }
}


export function toggleTourLoading(tourId) {
  /*
    Block/unblock actions on tour while we are modifying it.
  */
  return { type: TOGGLE_TOUR_LOADING, tourId }
}

export function createTour(tasks, name, date) {
  return function(dispatch, getState) {

    const { jwt } = getState()

    dispatch(createTourRequest())


    createClient(dispatch).request({
      method: 'post',
      url: '/api/tours',
      data: {
        name,
        tasks: _.map(tasks, t => t['@id']),
        date: date.format('YYYY-MM-DD'),
      },
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json'
      }
    })
      .then((response) => {
        let tour = {...response.data}

        dispatch(updateTour(tour))
        dispatch(createTourRequestSuccess())
        dispatch(toggleTourPanelExpanded(tour['@id']))
        dispatch(closeCreateTourModal())
      })
      .catch(error => {
        // eslint-disable-next-line no-console
        console.log(error)
        dispatch(closeCreateTourModal())
      })
  }
}

export function updateTourInUI(tour, tasks) {
  return async function(dispatch) {
    dispatch(toggleTourLoading(tour['@id']))
    dispatch(modifyTourRequest(tour, tasks))
  }
}

/**
 * @param {Object} tour - tour that will be modified
 * @param {Array.string} tasks - list of tasks IRIs
 */
export function modifyTour(tour, tasks) {

  return async function(dispatch, getState) {

    const { jwt } = getState()

    tasks = _.map(tasks, t => t['@id'] || t)

    // What the board held before the optimistic update, so a rejected write
    // can be rolled back to something that was actually persisted. `tour` is
    // the attempted state — for a rename it already carries the new name —
    // so putting it back on failure would show an edit that never landed.
    const previousTour = selectTourById(getState(), tour['@id'])

    dispatch(updateTourInUI(tour, tasks))

    const headers = {
      'Authorization': `Bearer ${jwt}`,
      'Accept': 'application/ld+json',
      'Content-Type': 'application/ld+json'
    }

    // A tour is replaced wholesale, so this request drops every task it does
    // not mention. Tell the API which version we built it from, so that a
    // board that has drifted is refused instead of quietly winning.
    if (tour.version !== undefined && tour.version !== null) {
      headers['If-Match'] = `"${tour.version}"`
    }

    let response

    try {
      response = await createClient(dispatch).request({
        method: 'put',
        url: tour['@id'],
        data: {
          name: tour.name,
          tasks: tasks
        },
        headers
      })
    } catch (error) {
      dispatch(toggleTourLoading(tour['@id']))

      if (error.response && error.response.status === 409) {
        // Somebody else changed this tour while we were looking at it. Put
        // the truth back on the board rather than retrying: our payload was
        // computed against a tour that no longer exists, so replaying it
        // would drop exactly the work the other write just added.
        // eslint-disable-next-line no-console
        console.debug(`Tour ${tour['@id']} changed under us, refetching`)

        dispatch(modifyTourRequestError(previousTour || tour, tasks))

        try {
          const fresh = await createClient(dispatch).request({
            method: 'get',
            url: tour['@id'],
            headers: {
              'Authorization': `Bearer ${jwt}`,
              'Accept': 'application/ld+json'
            }
          })
          dispatch(updateTour(fresh.data))
        } catch (refetchError) {
          // The usual reason the refetch 404s is that the write we lost to
          // was a delete. Leaving the tour on the board would strand it:
          // every later write to it conflicts, and the refetch that would
          // clear it can never succeed.
          if (refetchError.response && refetchError.response.status === 404) {
            dispatch(deleteTourSuccess(tour['@id']))

            return
          }

          // Otherwise the rollback above stands: the board shows the last
          // state we know was real, which is behind the server. Say so rather
          // than letting the dispatcher keep working from it silently.
          // eslint-disable-next-line no-console
          console.error(refetchError)
          toast.error(i18next.t('ADMIN_DASHBOARD_MODIFY_TASK_LIST_ERROR'))

          return
        }

        return
      }

      // eslint-disable-next-line no-console
      console.error(error)
      dispatch(modifyTourRequestError(previousTour || tour, tasks))

      return
    }

    let _tour = response.data
    dispatch(modifyTourRequestSuccess(_tour))
    dispatch(toggleTourLoading(tour['@id']))

    return _tour
  }
}

export function deleteTourSuccess(tour) {
  return { type: DELETE_TOUR_SUCCESS, tour }
}

export function deleteTour(tour) {

  return function(dispatch, getState) {

    const { jwt } = getState()

    let resourceId = tour['@id'];

    dispatch(toggleTourLoading(resourceId))

    createClient(dispatch).request({
      method: 'delete',
      url: resourceId,
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json'
      }
    })
      .then(() => {
        dispatch(deleteTourSuccess(resourceId))
        dispatch(toggleTourLoading(resourceId))
      })
      // eslint-disable-next-line no-console
      .catch(error => console.log(error))
  }
}

/**
 * @param {Object} tour - tour that will be modified
 * @param {Array.Object} tasks - list of tasks objects
 */
export function removeTasksFromTour(tour, tasks, modifyTourAction=modifyTour) {

  if (!Array.isArray(tasks)) {
    tasks = [ tasks ]
  }

  return function(dispatch) {
    let newTourItems = withoutItemsIRIs(tour.items, tasks.map(t => t['@id']))
    return dispatch(modifyTourAction(tour, newTourItems))
  }
}

export function setToursEnabled(enabled) {
  return {type: SET_TOURS_ENABLED, enabled}
}

export function onlyFilter(filter) {
  return function(dispatch) {
    ['showFinishedTasks', 'showCancelledTasks', 'showIncidentReportedTasks'].forEach(key => {
      dispatch(setFilterValue(key, key == filter))
    })

    dispatch(setFilterValue('onlyFilter', filter))
    dispatch(closeFiltersModal())

  }
}


export function loadOrganizations() {

  return async function(dispatch, getState) {

    const { jwt } = getState()
    const client = createClient(dispatch)

    const data = await client.paginatedRequest({
      method: 'GET',
      url: window.Routing.generate('_api_/organizations{._format}_get_collection'),
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json'
      }
    })
    dispatch(loadOrganizationsSuccess(data))
  }
}

export function loadVehicles() {
  return async function(dispatch, getState) {

    const { jwt } = getState()
    const client = createClient(dispatch)

    const data = await client.paginatedRequest({
      method: 'GET',
      url: window.Routing.generate('_api_/vehicles{._format}_get_collection'),
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json'
      }
    })
    dispatch(loadVehiclesSuccess(data))
  }
}

export function loadTrailers() {

  return async function(dispatch, getState) {

    const { jwt } = getState()
    const client = createClient(dispatch)

    const data = await client.paginatedRequest({
      method: 'GET',
      url: window.Routing.generate('_api_/trailers{._format}_get_collection'),
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json'
      }
    })
    dispatch(loadTrailersSuccess(data))
  }
}

export function loadWarehouses() {

  return async function(dispatch, getState) {

    const { jwt } = getState()
    const client = createClient(dispatch)

    const data = await client.paginatedRequest({
      method: 'GET',
      url: window.Routing.generate('_api_/warehouses{._format}_get_collection'),
      headers: {
        'Authorization': `Bearer ${jwt}`,
        'Accept': 'application/ld+json',
        'Content-Type': 'application/ld+json'
      }
    })
    dispatch(loadWarehousesSuccess(data))
  }
}

/**
 * Removes tasks from task list belonging to username
 * @param {Array.Object} items - Items (tasks) to be removed
 * @param {string} username - Username of the rider
 * @returns {?Object} What is needed to undo this change, @see restoreTaskLists
 */
export function removeTasksFromTaskList(items, username) {

  if (!Array.isArray(items)) {
    items = [ items ]
  }

  return function(dispatch, getState) {

    if (items.length === 0) {
      return null
    }

    const state = getState()
    const taskList = selectTaskListByUsername(state, {username: username}),
      toRemove = items.map(i => i['@id'])

    const newItems = withoutItemsIRIs(taskList.items, toRemove)
    const { assignedTaskIds, unassignedTaskIds } = assignmentChangeSet(state, newItems, taskList.items)
    const requestId = nextTaskListRequestId()

    // No API call here (the PUT on the *other* task list takes care of it), but this
    // still supersedes any modification of this task list that is currently in flight
    dispatch(modifyTaskListRequest(username, newItems, taskList.items, {
      assignedTaskIds,
      unassignedTaskIds,
      requestId,
    }))

    return {
      username,
      requestId,
      items: taskList.items,
      // the tasks we just removed were assigned to `username`
      taskIds: unassignedTaskIds,
    }
  }
}

/**
 * Undo the optimistic changes described by `snapshots`, typically because the API call
 * they were paving the way for has failed. A rider whose task list has been modified
 * again since is skipped: their current state is more recent than the snapshot.
 * @param {Array.Object} snapshots - As returned by removeTasksFromTaskList()
 */
export function restoreTaskLists(snapshots) {

  return function(dispatch, getState) {

    snapshots.filter(Boolean).forEach(snapshot => {

      const { username, requestId, items, taskIds } = snapshot

      if (isTaskListRequestSuperseded(getState(), username, requestId)) {
        // eslint-disable-next-line no-console
        console.debug(`Not restoring the task list of ${username}, it has been modified since`)
        return
      }

      const currentItems = selectTaskListByUsername(getState(), {username})?.items ?? []

      // restoring is just another local modification, hence a new request id
      dispatch(modifyTaskListRequest(username, items, currentItems, {
        assignedTaskIds: taskIds,
        requestId: nextTaskListRequestId(),
      }))
    })
  }
}

/**
 * Removes previously assigned tasks to others than username from the state
 * @param {string} username - Username of the rider
 * @param {Array.Object} items - Items (tasks) to be removed
 * @returns {Array.Object} What is needed to undo these changes, @see restoreTaskLists
 */
export function removePreviouslyAssignedTasks(username, items) {

  if (!Array.isArray(items)) {
    items = [ items ]
  }

  return function(dispatch, getState) {

    if (items.length === 0) {
      return []
    }

    const previouslyAssignedTo = items.reduce(
      (result, t) => {
        const previousAssignedTo = selectItemAssignedTo(getState(), t['@id']);
        if (previousAssignedTo && previousAssignedTo !== username) {
          result.push({ username: previousAssignedTo, task: t })
        }
        return result
      },
      []
    );

    const grouped = _.mapValues(
      _.groupBy(previouslyAssignedTo, (i) => i.username),
      (v) => v.map(u => u.task)
    );

    return _.map(grouped, (tasks, username) =>
      dispatch(removeTasksFromTaskList(tasks, username))
    ).filter(Boolean)
  }
}

export function addTagToTasks(slug, tasks) {

  return function (dispatch, getState) {

    const { jwt } = getState()

    dispatch(createTaskRequest())

    const httpClient = createClient(dispatch)

    const requests = tasks.reduce((reqs, task) => {

      const existingTags = task.tags.map(t => t.slug);
      const newTags = _.uniq(existingTags.concat([slug]));

      if (_.isEqual(newTags, existingTags)) {
        return reqs;
      }

      return [
        ...reqs,
        httpClient.request({
          method: 'put',
          url: task['@id'],
          data: {
            tags: newTags
          },
          headers: {
            'Authorization': `Bearer ${jwt}`,
            'Accept': 'application/ld+json',
            'Content-Type': 'application/ld+json'
          }
        })
      ]

    }, [])

    Promise.all(requests)
      .then(values => {
        dispatch(createTaskSuccess())
        values.forEach(response => dispatch(updateTask(response.data)))
      })
      .catch(error => dispatch(startTaskFailure(error)))
  }
}

export function removeTagFromTasks(slug, tasks) {

  return function (dispatch, getState) {

    const { jwt } = getState()

    dispatch(createTaskRequest())

    const httpClient = createClient(dispatch)

    const requests = tasks.reduce((reqs, task) => {

      const existingTags = task.tags.map(t => t.slug);
      const newTags = _.without(existingTags, slug);

      if (_.isEqual(newTags, existingTags)) {
        return reqs;
      }

      return [
        ...reqs,
        httpClient.request({
          method: 'put',
          url: task['@id'],
          data: {
            tags: newTags
          },
          headers: {
            'Authorization': `Bearer ${jwt}`,
            'Accept': 'application/ld+json',
            'Content-Type': 'application/ld+json'
          }
        })
      ]

    }, [])

    Promise.all(requests)
      .then(values => {
        dispatch(createTaskSuccess())
        values.forEach(response => dispatch(updateTask(response.data)))
      })
      .catch(error => dispatch(startTaskFailure(error)))
  }
}

/**
 * Dispatch board "precognition": carts moving through checkout, drawn as
 * halos where an order is about to land.
 *
 * `precogSynced` replaces the whole set -- used on load and on every Centrifugo
 * (re)connect, since a board that was disconnected has no way of knowing which
 * ghosts appeared or expired while it was away.
 */
export const precogUpdated = createAction('PRECOG_UPDATED')
/**
 * A cart that was paid for, held just long enough to mark the spot. The ghost
 * is already gone; this carries the position it had so the board can show
 * something happened there, rather than a halo silently vanishing.
 */
export const precogCompleted = createAction('PRECOG_COMPLETED')
export const precogCompletionEnded = createAction('PRECOG_COMPLETION_ENDED')
export const precogGone = createAction('PRECOG_GONE')
export const precogSynced = createAction('PRECOG_SYNCED')
export const precogExpired = createAction('PRECOG_EXPIRED')
