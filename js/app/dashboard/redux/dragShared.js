import _ from 'lodash'
import { toast } from 'react-toastify'
import i18next from 'i18next'

import { selectAllTasks } from '../../coopcycle-frontend-js/logistics/redux'
import { selectTaskIdToTourIdMap } from '../../../shared/src/logistics/redux/selectors'
import { selectSelectedTasks } from './selectors'
import { isValidTasksMultiSelect, withOrderTasks } from './utils'

/**
 * The rules a drag has to obey, shared by the two views of the board.
 *
 * The list view (@hello-pangea/dnd, see handleDrag.js) and the timeline view
 * (pointer events, see components/timeline) move the same tasks around for the
 * same reasons, and have to agree on what a drag means: which tasks come along,
 * and which selections are refused. Keeping those rules in one place is what
 * stops the two views from drifting apart.
 *
 * These are plain functions of the state rather than thunks, so that a caller
 * holding a mocked `dispatch` -- which every test of the drag handlers does --
 * still gets a real answer out of them.
 *
 * What is deliberately *not* here is anything shaped like a drop target:
 * @hello-pangea/dnd's droppable ids and indices mean nothing on a time axis,
 * where position is derived from the clock instead.
 */

/**
 * Whether starting this drag should drop the current selection.
 *
 * Dragging something that is not part of the selection moves what the
 * dispatcher grabbed, not what they happened to have highlighted a minute ago.
 *
 * @param {Object} state
 * @param {string} primaryId - IRI (or `tour:`/`group:` id) of the dragged item
 * @see https://github.com/hello-pangea/dnd/blob/main/docs/patterns/multi-drag.md#dragging
 */
export function shouldClearSelection(state, primaryId) {
  return !selectSelectedTasks(state)
    .map(task => task['@id'])
    .includes(primaryId)
}

/**
 * The tasks a drag actually moves, or null when the drag must not happen.
 *
 * A multiple selection moves as a whole; dragging a single task moves just it.
 * `expandToOrder` also brings along the rest of the order the task belongs to --
 * a pickup and its dropoff are not much use apart, and nothing server-side
 * stops a dropoff being moved ahead of its own pickup.
 *
 * Warns the dispatcher and returns null on a selection that cannot move as one.
 *
 * @param {Object} state
 * @param {string} primaryId - IRI (or `tour:`/`group:` id) of the dragged item
 * @param {?Array.Object} tasks - Overrides the selection (e.g. a whole group)
 * @param {boolean} expandToOrder - Bring in the other tasks of the same order
 * @returns {?Array.Object} The tasks to move, or null to abandon the drag
 */
export function resolveDragTasks(state, primaryId, { tasks = null, expandToOrder = false } = {}) {

  const allTasks = selectAllTasks(state)
  const isTourDrag = primaryId.startsWith('tour')
  const selected = selectSelectedTasks(state)

  // FIXME : if a tour or a group is selected, selectSelectedTasks yields
  // [ undefined ] so we test > 1 not > 0
  let selectedTasks = tasks ?? (
    selected.length > 1 ? selected : [ _.find(allTasks, t => t['@id'] === primaryId) ]
  )

  if (selectedTasks.length === 0) {
    // Can happen, for example dropping an empty tour
    return null
  }

  const taskIdToTourIdMap = selectTaskIdToTourIdMap(state)

  if (!isTourDrag && !isValidTasksMultiSelect(selectedTasks, taskIdToTourIdMap)) {
    toast.warn(i18next.t('ADMIN_DASHBOARD_INVALID_TASKS_SELECTION'), { autoclose: 15000 })

    return null
  }

  if (expandToOrder && !isTourDrag && !primaryId.startsWith('group')) {
    selectedTasks = withOrderTasks(selectedTasks, allTasks, taskIdToTourIdMap)
  }

  return selectedTasks
}
